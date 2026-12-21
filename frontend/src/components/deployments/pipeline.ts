import type {
  DeploymentEnvironment,
  DeploymentEnvironmentName,
  DeploymentService,
  DeploymentStatus,
} from '../../types/deployments';

export type PipelineStepId = 'tag' | 'image' | 'registry' | DeploymentEnvironmentName;

/** Aviso corto bajo el paso. La clave se traduce en `deployments.notes.*`. */
export type PipelineNote = 'noTag' | 'stale' | 'notDeployed' | 'pending' | 'drift' | 'otherVersion';

export type PipelineStep = {
  id: PipelineStepId;
  status: DeploymentStatus;
  value: string | null;
  note: PipelineNote | null;
  url: string | null;
};

/** El servidor ya solo admite https; aquí se comprueba otra vez antes de pintar un enlace. */
export function safeUrl(url: string | null | undefined): string | null {
  return url?.startsWith('https://') ? url : null;
}

/**
 * Los cinco pasos de una versión, en orden: etiqueta, imagen, registry, desarrollo y producción.
 *
 * Los tres primeros son de la última versión publicada; los dos últimos, de lo que corre en cada entorno, que
 * puede ser una versión anterior (nota `pending` u `otherVersion`).
 */
export function pipelineSteps(service: DeploymentService): PipelineStep[] {
  const { release } = service;

  return [
    {
      id: 'tag',
      status: release?.tag ? 'ok' : 'unknown',
      value: release?.tag ?? null,
      note: release?.tag ? null : 'noTag',
      url: null,
    },
    {
      id: 'image',
      status: release?.image_status ?? 'unknown',
      value: release?.version ?? null,
      note: null,
      url: safeUrl(release?.image_url),
    },
    {
      id: 'registry',
      status: release?.registry_status ?? 'unknown',
      value: null,
      note: null,
      url: null,
    },
    environmentStep('dev', service),
    environmentStep('prod', service),
  ];
}

function environmentStep(id: DeploymentEnvironmentName, service: DeploymentService): PipelineStep {
  const environment = service.environments[id];
  if (!environment) {
    return { id, status: 'unknown', value: null, note: 'notDeployed', url: null };
  }

  return {
    id,
    status: environment.status,
    value: environment.running_version,
    note: environmentNote(id, environment, service),
    url: safeUrl(environment.deploy_url),
  };
}

function environmentNote(
  id: DeploymentEnvironmentName,
  environment: DeploymentEnvironment,
  service: DeploymentService,
): PipelineNote | null {
  if (environment.stale) return 'stale';
  if (environment.drift) return 'drift';
  if (id === 'prod') return service.in_sync === false ? 'otherVersion' : null;
  return service.release && service.release.version !== environment.running_version
    ? 'pending'
    : null;
}

export type DeploymentsSummary = {
  failed: DeploymentService[];
  running: DeploymentService[];
  /** Entornos cuyo agente ha dejado de informar. */
  silent: DeploymentEnvironmentName[];
};

/** Qué necesita atención: lo que falla, lo que está en marcha y los agentes que no informan. */
export function summarize(services: DeploymentService[]): DeploymentsSummary {
  const withStatus = (status: DeploymentStatus) =>
    services.filter((service) => pipelineSteps(service).some((step) => step.status === status));

  return {
    failed: withStatus('failed'),
    running: withStatus('running'),
    silent: (['dev', 'prod'] as const).filter((name) =>
      services.some((service) => service.environments[name]?.stale),
    ),
  };
}
