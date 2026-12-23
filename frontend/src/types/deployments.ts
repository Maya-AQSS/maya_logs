/** Tipos del panel de despliegues (`/api/v1/deployments`). */

export type DeploymentStatus = 'ok' | 'running' | 'failed' | 'unknown';

export type DeploymentEnvironmentName = 'dev' | 'prod';

/** Por dónde va una versión en un paso. `past`: corrió en ese entorno y ahora corre otra. */
export type DeploymentStepState = 'ok' | 'running' | 'waiting' | 'failed' | 'past' | 'none';

export type DeploymentStepName = 'image' | 'registry' | DeploymentEnvironmentName;

/** Qué hace el servidor de un entorno con lo que se le pide desde aquí. En ensayo solo calcula qué cambiaría. */
export type DeploymentChangeMode = 'real' | 'rehearsal';

export type DeploymentKind = 'app' | 'odoo' | 'platform';

/** Última versión publicada de un servicio. Sin etiqueta: una imagen hecha desde `main`. */
export type DeploymentRelease = {
  version: string;
  tag: string | null;
  commit: string | null;
  released_at: string | null;
  image_status: DeploymentStatus;
  image_url: string | null;
  registry_status: DeploymentStatus;
};

export type DeploymentComponent = {
  name: string;
  version?: string | null;
  ready: number;
  desired: number;
};

/** Módulo de Odoo incluido en la imagen. */
export type DeploymentModule = {
  name: string;
  ref?: string | null;
  commit?: string | null;
};

/** Módulo de una versión de Odoo. Cada uno lleva su etiqueta en su repositorio. */
export type DeploymentReleaseModule = {
  name: string;
  version: string;
  commit?: string | null;
  /** Ya tiene su etiqueta, o es el que corre en producción. */
  published: boolean;
  /** Producción aún no lo tiene instalado. */
  new: boolean;
};

export type DeploymentEnvironment = {
  status: DeploymentStatus;
  /** El agente de ese entorno lleva demasiado sin informar: lo demás es lo último que se supo. */
  stale: boolean;
  /** Lo que corre no es la versión apuntada en IaC. */
  drift: boolean;
  running_version: string | null;
  expected_version: string | null;
  health: DeploymentStatus;
  deploy_status: DeploymentStatus;
  replicas_ready: number;
  replicas_desired: number;
  deployed_at: string | null;
  deployed_by: string | null;
  deploy_url: string | null;
  message: string | null;
  /** `null` si esta instancia no recibe los errores de ese entorno. */
  errors_since_deploy: number | null;
  components: DeploymentComponent[];
  modules: DeploymentModule[];
  /** Cómo cambiar la versión a mano, con {version}, {tag} y {commit}. Sin ellos, se cambia desde IaC. */
  commands: { deploy?: string | null; tag?: string | null } | null;
  /** `null` si ahora mismo no admite cambios desde aquí. */
  changes: DeploymentChangeMode | null;
  reported_at: string;
};

export type DeploymentService = {
  service: string;
  name: string;
  kind: DeploymentKind;
  /** Si los dos entornos corren la misma versión; `null` si falta alguno. */
  in_sync: boolean | null;
  /** Lo que está en marcha ahora. */
  activity: DeploymentHighlight | null;
  /** Lo último que falló y sigue sin arreglar. */
  failure: DeploymentHighlight | null;
  release: DeploymentRelease | null;
  environments: Record<DeploymentEnvironmentName, DeploymentEnvironment | null>;
};

/** Lo que ha tardado un paso o, si está en marcha, lo que lleva; y lo que se espera que tarde. */
export type DeploymentTiming = {
  elapsed_seconds: number | null;
  expected_seconds: number | null;
  /** Avance medido por el agente. Si falta, sale de los dos anteriores. */
  percent: number | null;
};

export type DeploymentHighlight = DeploymentTiming & {
  version: string;
  step: DeploymentStepName;
  state: DeploymentStepState;
};

export type DeploymentSubstep = {
  name: string;
  status: DeploymentStatus | 'waiting';
  seconds: number | null;
  expected_seconds: number | null;
};

export type DeploymentStep = DeploymentTiming & {
  state: DeploymentStepState;
  /** Es la versión que corre en ese entorno. */
  current: boolean;
  at: string | null;
  url: string | null;
  message: string | null;
  steps: DeploymentSubstep[];
};

/** Una versión con su recorrido. La etiqueta y la imagen de `main` de un mismo commit son la misma. */
export type DeploymentVersion = {
  version: string;
  aliases: string[];
  tag: string | null;
  /** La que le tocaría al etiquetarla. */
  next_version: string | null;
  /** Solo en Odoo; `null` si no se sabe qué lleva la imagen. */
  modules: DeploymentReleaseModule[] | null;
  commit: string | null;
  title: string | null;
  released_at: string | null;
  steps: {
    image: DeploymentStep;
    registry: DeploymentStep;
    /** `null` si nadie informa de ese entorno. */
    dev: DeploymentStep | null;
    prod: DeploymentStep | null;
  };
};

export type DeploymentEvent = {
  id: number;
  environment: DeploymentEnvironmentName;
  type: 'deployed' | 'failed' | 'recovered';
  from_version: string | null;
  to_version: string | null;
  url: string | null;
  message: string | null;
  occurred_at: string;
};

export type DeploymentAction = 'deploy' | 'rollback';

export type DeploymentRequestStatus = 'pending' | 'running' | 'done' | 'failed' | 'cancelled';

/** Un cambio de versión pedido desde el panel. */
export type DeploymentRequest = {
  id: number;
  service: string;
  environment: DeploymentEnvironmentName;
  action: DeploymentAction;
  version: string;
  /** La etiqueta que se le pone al subirla a producción (en Odoo, una por módulo); `null` si no le hace falta. */
  tag: string | null;
  from_version: string | null;
  rehearsal: boolean;
  status: DeploymentRequestStatus;
  requested_by: string | null;
  message: string | null;
  url: string | null;
  cancel_requested: boolean;
  created_at: string;
  finished_at: string | null;
  elapsed_seconds: number;
  /** Solo al pedir uno. */
  log?: string | null;
};
