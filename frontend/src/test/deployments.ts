import type {
  DeploymentEnvironment,
  DeploymentRelease,
  DeploymentRequest,
  DeploymentService,
  DeploymentStep,
  DeploymentVersion,
} from '../types/deployments';

/** Datos de ejemplo para los tests del panel de despliegues: todo bien y la misma versión. */
export function deploymentEnvironment(
  overrides: Partial<DeploymentEnvironment> = {},
): DeploymentEnvironment {
  return {
    status: 'ok',
    stale: false,
    drift: false,
    running_version: '1.0.0',
    expected_version: '1.0.0',
    health: 'ok',
    deploy_status: 'ok',
    replicas_ready: 2,
    replicas_desired: 2,
    deployed_at: '2026-11-17T12:36:22+00:00',
    deployed_by: null,
    deploy_url: null,
    message: null,
    errors_since_deploy: null,
    components: [],
    modules: [],
    commands: { deploy: 'desplegar {version}', tag: 'etiquetar {tag} {commit}' },
    changes: null,
    reported_at: '2026-12-21T12:00:00+00:00',
    ...overrides,
  };
}

export function deploymentRelease(overrides: Partial<DeploymentRelease> = {}): DeploymentRelease {
  return {
    version: '1.0.0',
    tag: 'v1.0.0',
    commit: '98194227584ace02cff4a3aa6125021b8d61a362',
    released_at: '2026-11-17T12:30:00+00:00',
    image_status: 'ok',
    image_url: 'https://github.com/Maya-AQSS/maya_audit/actions/runs/1',
    registry_status: 'ok',
    ...overrides,
  };
}

export function deploymentService(overrides: Partial<DeploymentService> = {}): DeploymentService {
  return {
    service: 'maya-audit',
    name: 'AudiCEED (maya_audit)',
    kind: 'app',
    in_sync: true,
    activity: null,
    failure: null,
    release: deploymentRelease(),
    environments: { dev: deploymentEnvironment(), prod: deploymentEnvironment() },
    ...overrides,
  };
}

export function deploymentStep(overrides: Partial<DeploymentStep> = {}): DeploymentStep {
  return {
    state: 'ok',
    current: false,
    at: null,
    url: null,
    message: null,
    elapsed_seconds: null,
    expected_seconds: null,
    percent: null,
    steps: [],
    ...overrides,
  };
}

/** Una versión de `main` ya construida, que no ha llegado a ningún entorno. */
export function deploymentVersion(
  version: string,
  overrides: Partial<Omit<DeploymentVersion, 'steps'>> & {
    steps?: Partial<DeploymentVersion['steps']>;
  } = {},
): DeploymentVersion {
  const { steps, ...rest } = overrides;
  return {
    version,
    aliases: [],
    tag: null,
    next_version: null,
    modules: null,
    commit: '98194227584ace02cff4a3aa6125021b8d61a362',
    title: null,
    released_at: '2026-12-20T12:00:00+00:00',
    ...rest,
    steps: {
      image: deploymentStep(),
      registry: deploymentStep(),
      dev: deploymentStep({ state: 'none' }),
      prod: deploymentStep({ state: 'none' }),
      ...steps,
    },
  };
}

/** Un cambio pedido en desarrollo que el servidor ya está haciendo. */
export function deploymentRequest(overrides: Partial<DeploymentRequest> = {}): DeploymentRequest {
  return {
    id: 7,
    service: 'maya-audit',
    environment: 'dev',
    action: 'deploy',
    version: '1.0.0',
    tag: null,
    from_version: null,
    rehearsal: false,
    status: 'running',
    requested_by: 'Ana Prueba',
    message: null,
    url: null,
    cancel_requested: false,
    created_at: new Date().toISOString(),
    finished_at: null,
    elapsed_seconds: 12,
    ...overrides,
  };
}
