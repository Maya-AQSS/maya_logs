import type { DeploymentEvent, DeploymentService, DeploymentVersion } from '../types/deployments';
import { apiGetJson } from './http';

/** GET /api/v1/deployments — cada servicio, con su última versión y lo que corre en cada entorno. */
export async function fetchDeployments(): Promise<DeploymentService[]> {
  const body = await apiGetJson<{ data: DeploymentService[] }>('deployments');
  return body.data;
}

/** GET /api/v1/deployments/{service}/versions — sus versiones y sus pasos, la más nueva primero. */
export async function fetchDeploymentVersions(service: string): Promise<DeploymentVersion[]> {
  const body = await apiGetJson<{ data: DeploymentVersion[] }>(
    `deployments/${encodeURIComponent(service)}/versions`,
  );
  return body.data;
}

/** GET /api/v1/deployments/{service}/events — historial, lo más reciente primero. */
export async function fetchDeploymentEvents(service: string): Promise<DeploymentEvent[]> {
  const body = await apiGetJson<{ data: DeploymentEvent[] }>(
    `deployments/${encodeURIComponent(service)}/events`,
  );
  return body.data;
}
