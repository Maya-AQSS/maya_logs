/** Tipos del panel de despliegues (`/api/v1/deployments`). */

export type DeploymentStatus = 'ok' | 'running' | 'failed' | 'unknown';

export type DeploymentEnvironmentName = 'dev' | 'prod';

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
  reported_at: string;
};

export type DeploymentService = {
  service: string;
  name: string;
  kind: DeploymentKind;
  /** Si los dos entornos corren la misma versión; `null` si falta alguno. */
  in_sync: boolean | null;
  release: DeploymentRelease | null;
  environments: Record<DeploymentEnvironmentName, DeploymentEnvironment | null>;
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
