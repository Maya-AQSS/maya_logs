import { LOGS_PERMISSIONS } from '../../permissions';
import type {
  DeploymentAction,
  DeploymentChangeMode,
  DeploymentEnvironmentName,
  DeploymentReleaseModule,
  DeploymentRequest,
  DeploymentRequestStatus,
  DeploymentService,
  DeploymentStep,
  DeploymentStepState,
  DeploymentTiming,
  DeploymentVersion,
} from '../../types/deployments';

/** Los pasos que se pintan, en el orden en que ocurren. El cambio y la etiqueta no son del servidor: salen de la versión. */
export type StepId = 'commit' | 'image' | 'registry' | 'dev' | 'tag' | 'prod';

const ALL_STEPS: StepId[] = ['commit', 'image', 'registry', 'dev', 'tag', 'prod'];
/** La plataforma no se construye ni lleva etiqueta: su versión se cambia en IaC. */
const PLATFORM_STEPS: StepId[] = ['image', 'registry', 'dev', 'prod'];

export function stepIds(kind: DeploymentService['kind']): StepId[] {
  return kind === 'platform' ? PLATFORM_STEPS : ALL_STEPS;
}

export const isInProgress = (state: DeploymentStepState | undefined): boolean =>
  state === 'running' || state === 'waiting';

/** El servidor ya solo admite https; aquí se comprueba otra vez antes de pintar un enlace. */
export function safeUrl(url: string | null | undefined): string | null {
  return url?.startsWith('https://') ? url : null;
}

/** `1.0.0` → `v1.0.0`; `0.0.0-main.17.g2153ae8` → `main.17`; lo demás, sin su digest. */
export function versionLabel(version: string | null | undefined): string {
  if (!version) return '-';
  const plain = version.split('@')[0] ?? version;
  if (/^\d+\.\d+\.\d+$/.test(plain)) return `v${plain}`;
  return /^0\.0\.0-(main\.\d+)\.g[0-9a-f]+$/.exec(plain)?.[1] ?? plain;
}

/** Fecha corta con hora: puede haber varias versiones el mismo día. */
export function shortDateTime(iso: string, locale: string): string {
  return new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' }).format(
    new Date(iso),
  );
}

/** «AutoriCEED (maya_authorization)» → nombre y repositorio. */
export function splitName(name: string): { name: string; repository: string | null } {
  const match = /^(.*?)\s*\(([^)]+)\)$/.exec(name);
  return match
    ? { name: match[1] ?? name, repository: match[2] ?? null }
    : { name, repository: null };
}

/** Avance de algo en marcha, de 0 a 95: nunca se da por acabado lo que no lo está. `null` si no se puede saber. */
export function progress(timing: DeploymentTiming, secondsSince = 0): number | null {
  if (timing.percent !== null) return timing.percent;
  if (timing.elapsed_seconds === null || !timing.expected_seconds) return null;
  return Math.min(
    95,
    Math.round((100 * (timing.elapsed_seconds + secondsSince)) / timing.expected_seconds),
  );
}

/** Los módulos de una versión de Odoo a los que les falta la etiqueta. */
export const missingModules = (version: DeploymentVersion): DeploymentReleaseModule[] =>
  (version.modules ?? [])
    .filter((module) => !module.published)
    .sort((a, b) => (a.name < b.name ? -1 : 1));

/** Lo que hay que etiquetar para publicarla, igual que lo calcula el servidor. Vacío si no falta nada; `null` si no se sabe. */
export function missingTags(version: DeploymentVersion): string | null {
  if (version.tag) return '';
  if (!version.modules) return version.next_version ? `v${version.next_version}` : null;
  return missingModules(version)
    .map((module) => `${module.name} v${module.version}`)
    .join(', ');
}

export function stepState(version: DeploymentVersion, id: StepId): DeploymentStepState {
  if (id === 'commit') return 'ok';
  if (id === 'tag') return missingTags(version) === '' ? 'ok' : 'none';
  return version.steps[id]?.state ?? 'none';
}

export function stepOf(version: DeploymentVersion, id: StepId): DeploymentStep | null {
  return id === 'commit' || id === 'tag' ? null : version.steps[id];
}

/** El paso que merece verse abierto: lo que está en marcha o, si no hay nada, lo que falló en la versión más nueva. */
export function focusStep(versions: DeploymentVersion[]): { version: string; step: StepId } | null {
  const find = (list: DeploymentVersion[], state: DeploymentStepState) => {
    for (const version of list) {
      const step = ALL_STEPS.find((id) => stepState(version, id) === state);
      if (step) return { version: version.version, step };
    }
    return null;
  };
  return (
    find(versions, 'running') ?? find(versions, 'waiting') ?? find(versions.slice(0, 1), 'failed')
  );
}

/** La versión que está de camino a un entorno. A producción solo va lo que ya se está desplegando en ella. */
export function incoming(
  versions: DeploymentVersion[],
  environment: DeploymentEnvironmentName,
): { version: DeploymentVersion; step: StepId } | null {
  const steps: StepId[] = environment === 'dev' ? ['image', 'registry', 'dev'] : ['prod'];
  for (const version of versions) {
    if (!isInProgress(version.steps[environment]?.state)) continue;
    const step =
      steps.find((id) => stepState(version, id) === 'running') ??
      steps.find((id) => stepState(version, id) === 'waiting');
    if (step) return { version, step };
  }
  return null;
}

export const currentIndex = (
  versions: DeploymentVersion[],
  environment: DeploymentEnvironmentName,
): number => versions.findIndex((version) => version.steps[environment]?.current);

/**
 * Si una versión se puede poner en un entorno: en desarrollo, cualquiera cuya imagen exista; en producción, la que
 * corre bien en desarrollo o una que ya estuvo en producción (D79).
 */
export function canDeploy(
  version: DeploymentVersion,
  environment: DeploymentEnvironmentName,
): boolean {
  const { image, dev, prod } = version.steps;
  const target = version.steps[environment];
  if (!target || target.current || isInProgress(target.state)) return false;
  if (environment === 'dev') return image.state === 'ok';
  return (dev?.current === true && dev.state === 'ok') || prod?.state === 'past';
}

/** La versión a la que se volvería: la primera más antigua que la actual que se puede poner. */
export function previousVersion(
  versions: DeploymentVersion[],
  environment: DeploymentEnvironmentName,
): DeploymentVersion | null {
  const index = currentIndex(versions, environment);
  if (index < 0) return null;
  return versions.slice(index + 1).find((version) => canDeploy(version, environment)) ?? null;
}

/** La que corre bien en desarrollo, si es más nueva que la de producción. */
export function promotable(versions: DeploymentVersion[]): DeploymentVersion | null {
  const dev = currentIndex(versions, 'dev');
  const prod = currentIndex(versions, 'prod');
  const version = versions[dev];
  return version && (prod < 0 || dev < prod) && canDeploy(version, 'prod') ? version : null;
}

export type Change = {
  environment: DeploymentEnvironmentName;
  version: DeploymentVersion;
  /** La etiqueta con la que llega a producción; `null` si aún no se sabe qué número le toca. En Odoo, una por módulo. */
  tag: string | null;
  /** Hay que crear la etiqueta antes. */
  needsTag: boolean;
  /** Es más antigua que la que corre. */
  goesBack: boolean;
  commands: string | null;
};

/** Qué supone poner una versión en un entorno, y los comandos para hacerlo a mano. */
export function planChange(
  service: DeploymentService,
  versions: DeploymentVersion[],
  version: DeploymentVersion,
  environment: DeploymentEnvironmentName,
): Change {
  const templates = service.environments[environment]?.commands;
  const missing = missingTags(version);
  // Lo que ya estuvo en producción se publicó en su día, aunque hoy no conste su etiqueta.
  const needsTag = environment === 'prod' && version.steps.prod?.state !== 'past' && missing !== '';
  const index = currentIndex(versions, environment);
  const goesBack = index >= 0 && versions.indexOf(version) > index;

  return {
    environment,
    version,
    tag: version.tag ?? (needsTag ? missing : null),
    needsTag,
    goesBack,
    commands: commandsFor(service, version, needsTag, goesBack, templates),
  };
}

/** La etiqueta ya despliega por sí sola: los comandos son o los de ponerla o los de desplegar. */
function commandsFor(
  service: DeploymentService,
  version: DeploymentVersion,
  needsTag: boolean,
  goesBack: boolean,
  templates: { deploy?: string | null; tag?: string | null } | null | undefined,
): string | null {
  const template = (needsTag ? templates?.tag : templates?.deploy)?.trim();
  if (!template) return null;
  if (service.kind === 'odoo') {
    // Desplegar Odoo a mano es restaurar una copia: solo sirve para volver atrás.
    if (!needsTag) return goesBack ? template.replaceAll('{version}', version.version) : null;
    const modules = missingModules(version);
    return template
      .split('\n')
      .flatMap((line) =>
        line.includes('{modulo}') && modules.length > 0
          ? modules.map((module) =>
              line
                .replaceAll('{modulo}', module.name)
                .replaceAll('{tag}', `v${module.version}`)
                .replaceAll('{commit}', module.commit ?? ''),
            )
          : [line],
      )
      .join('\n');
  }
  const number = needsTag ? (version.next_version ?? 'X.Y.Z') : version.version;
  return template
    .replaceAll('{version}', number)
    .replaceAll('{tag}', version.tag ?? `v${number}`)
    .replaceAll('{commit}', version.commit ?? '');
}

/** Cómo se puede lanzar un cambio desde aquí. `null`: solo a mano. A producción, de verdad, hay que saber con qué etiqueta va. */
export function launchMode(
  service: DeploymentService,
  change: Change,
): DeploymentChangeMode | null {
  const mode = service.environments[change.environment]?.changes ?? null;
  return mode === 'real' && change.needsTag && change.tag === null ? null : mode;
}

export const actionOf = (change: Change): DeploymentAction =>
  change.goesBack ? 'rollback' : 'deploy';

export const permissionOf = (action: DeploymentAction): string =>
  action === 'rollback'
    ? LOGS_PERMISSIONS.deploymentsRollback
    : LOGS_PERMISSIONS.deploymentsPromote;

export const isOpenRequest = (request: DeploymentRequest | undefined): boolean =>
  request?.status === 'pending' || request?.status === 'running';

/** Cómo se nombra lo que se pidió: con su etiqueta si es una sola; Odoo, que lleva una por módulo, con su imagen. */
export const requestLabel = (request: DeploymentRequest): string =>
  request.tag?.startsWith('v') ? request.tag : versionLabel(request.version);

const REQUEST_MARKS: Record<DeploymentRequestStatus, DeploymentStepState> = {
  pending: 'waiting',
  running: 'running',
  done: 'ok',
  failed: 'failed',
  cancelled: 'none',
};

export const requestMark = (status: DeploymentRequestStatus): DeploymentStepState =>
  REQUEST_MARKS[status];

const REQUEST_VISIBLE_MS = 60 * 60 * 1000;

/** El último cambio pedido, mientras está en marcha y durante la hora siguiente. */
export function visibleRequest(
  requests: DeploymentRequest[],
  now = Date.now(),
): DeploymentRequest | null {
  const [latest] = requests;
  if (!latest) return null;
  const finished = latest.finished_at ? new Date(latest.finished_at).getTime() : now;
  return isOpenRequest(latest) || now - finished < REQUEST_VISIBLE_MS ? latest : null;
}
