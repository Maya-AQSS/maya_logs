import type {
  DeploymentEnvironment,
  DeploymentRelease,
  DeploymentService,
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
    name: 'maya-audit',
    kind: 'app',
    in_sync: true,
    release: deploymentRelease(),
    environments: { dev: deploymentEnvironment(), prod: deploymentEnvironment() },
    ...overrides,
  };
}
