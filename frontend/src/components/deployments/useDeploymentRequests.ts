import { createDataHook, createMutationHook } from '@ceedcv-maya/shared-auth-react';
import {
  cancelDeploymentRequest,
  type DeploymentRequestPayload,
  fetchDeploymentRequest,
  fetchDeploymentRequests,
  requestDeployment,
} from '../../api/deployments';
import type { DeploymentRequest } from '../../types/deployments';
import { isOpenRequest } from './versions';

const IDLE_REFRESH = 15_000;
const OPEN_REFRESH = 3_000;

const requestsKey = (service: string) => ['deployments', service, 'requests'];

export const useDeploymentRequestsQuery = createDataHook<string, DeploymentRequest[]>({
  queryKey: requestsKey,
  fetcher: (service) => fetchDeploymentRequests(service),
  defaultOptions: {
    staleTime: 0,
    refetchInterval: (query) =>
      query.state.data?.some(isOpenRequest) ? OPEN_REFRESH : IDLE_REFRESH,
  },
});

/** Un cambio con su registro. La clave lleva el estado: al acabar se vuelve a pedir y ya no cambia. */
export const useDeploymentRequestQuery = createDataHook<
  Pick<DeploymentRequest, 'id' | 'service' | 'status'>,
  DeploymentRequest
>({
  queryKey: ({ id, service, status }) => [...requestsKey(service), id, status],
  fetcher: ({ id }) => fetchDeploymentRequest(id),
  defaultOptions: {
    staleTime: 0,
    refetchInterval: (query) => (isOpenRequest(query.state.data) ? OPEN_REFRESH : false),
  },
});

export const useRequestDeployment = createMutationHook<
  { service: string; payload: DeploymentRequestPayload },
  DeploymentRequest
>({
  mutationFn: ({ service, payload }) => requestDeployment(service, payload),
  invalidates: ({ service }) => [requestsKey(service)],
});

export const useCancelDeployment = createMutationHook<
  Pick<DeploymentRequest, 'id' | 'service'>,
  DeploymentRequest
>({
  mutationFn: ({ id }) => cancelDeploymentRequest(id),
  invalidates: ({ service }) => [requestsKey(service)],
});
