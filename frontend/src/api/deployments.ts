import type {
  DeploymentAction,
  DeploymentEnvironmentName,
  DeploymentEvent,
  DeploymentRequest,
  DeploymentService,
  DeploymentVersion,
} from '../types/deployments';
import { apiFetchJson, apiGetJson } from './http';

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

/** GET /api/v1/deployments/{service}/requests — los últimos cambios pedidos, sin su registro. */
export async function fetchDeploymentRequests(service: string): Promise<DeploymentRequest[]> {
  const body = await apiGetJson<{ data: DeploymentRequest[] }>(
    `deployments/${encodeURIComponent(service)}/requests`,
  );
  return body.data;
}

/** GET /api/v1/deployments/requests/{id} — un cambio, con su registro. */
export async function fetchDeploymentRequest(id: number): Promise<DeploymentRequest> {
  const body = await apiGetJson<{ data: DeploymentRequest }>(`deployments/requests/${id}`);
  return body.data;
}

export type DeploymentRequestPayload = {
  environment: DeploymentEnvironmentName;
  action: DeploymentAction;
  version: string;
  /** Al subir a producción una versión sin etiqueta: la que se le pondrá. */
  tag?: string;
};

/** POST /api/v1/deployments/{service}/requests — pide un cambio: lo hace el servidor del entorno. */
export async function requestDeployment(
  service: string,
  payload: DeploymentRequestPayload,
): Promise<DeploymentRequest> {
  const body = await apiFetchJson<{ data: DeploymentRequest }>(
    `deployments/${encodeURIComponent(service)}/requests`,
    { method: 'POST', body: payload },
  );
  return body.data;
}

/** POST /api/v1/deployments/requests/{id}/cancel */
export async function cancelDeploymentRequest(id: number): Promise<DeploymentRequest> {
  const body = await apiFetchJson<{ data: DeploymentRequest }>(
    `deployments/requests/${id}/cancel`,
    { method: 'POST' },
  );
  return body.data;
}
