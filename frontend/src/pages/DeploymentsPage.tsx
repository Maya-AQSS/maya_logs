import { createDataHook } from '@ceedcv-maya/shared-auth-react';
import { Alert, Card, EmptyState, PageTitle } from '@ceedcv-maya/shared-ui-react';
import { useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useSearchParams } from 'react-router-dom';
import { fetchDeployments } from '../api/deployments';
import { ServiceList, ServicePanel } from '../components/deployments';
import { PermissionGate } from '../components/layout/PermissionGate';
import { useUserProfile } from '../features/user-profile';
import { LOGS_PERMISSIONS } from '../permissions';
import type { DeploymentKind, DeploymentService } from '../types/deployments';

const KINDS: DeploymentKind[] = ['app', 'odoo', 'platform'];

/** Los agentes informan cada 30 o 60 segundos y, con algo en marcha, cada 10. */
const IDLE_REFRESH = 15_000;
const BUSY_REFRESH = 5_000;

const refreshOf = (busy: boolean) => (busy ? BUSY_REFRESH : IDLE_REFRESH);

const useDeploymentsQuery = createDataHook<null, DeploymentService[]>({
  queryKey: () => ['deployments'],
  fetcher: () => fetchDeployments(),
  defaultOptions: {
    staleTime: 0,
    refetchInterval: (query) =>
      refreshOf(query.state.data?.some((service) => service.activity !== null) ?? false),
  },
});

export function DeploymentsPage() {
  const { t } = useTranslation('deployments');
  const { hasPermission } = useUserProfile();
  const [searchParams, setSearchParams] = useSearchParams();
  const [suggested, setSuggested] = useState<string | null>(null);
  const panelRef = useRef<HTMLDivElement>(null);
  const query = useDeploymentsQuery(null, {
    enabled: hasPermission(LOGS_PERMISSIONS.deploymentsIndex),
  });
  const services = KINDS.flatMap((kind) =>
    (query.data ?? []).filter((service) => service.kind === kind),
  );
  // Sin elegir, el que tiene algo en marcha; si no, el que ha fallado. Se queda ese: no salta a otro al acabar.
  const selected =
    services.find((service) => service.service === (searchParams.get('service') ?? suggested)) ??
    services.find((service) => service.activity !== null) ??
    services.find((service) => service.failure !== null) ??
    services[0];
  if (suggested === null && selected) setSuggested(selected.service);
  const select = (service: string) => {
    setSearchParams({ service }, { replace: true });
    // En el móvil el servicio queda debajo de la lista: se baja hasta él.
    const panel = panelRef.current;
    if (panel && panel.getBoundingClientRect().top > window.innerHeight / 2) panel.scrollIntoView();
  };
  const silent = (['dev', 'prod'] as const).filter((name) =>
    services.some((service) => service.environments[name]?.stale),
  );

  return (
    <PermissionGate permission={LOGS_PERMISSIONS.deploymentsIndex}>
      <div className="px-4 py-6 sm:px-6 lg:px-8">
        <PageTitle title={t('title')} subtitle={t('subtitle')} />

        {query.isError && (
          <Alert tone="danger" className="mb-4">
            {t('loadError', { message: query.error.message })}
          </Alert>
        )}
        {query.isLoading && (
          <Card
            padding="lg"
            className="text-center text-sm text-text-muted dark:text-text-dark-muted"
          >
            {t('loading')}
          </Card>
        )}
        {query.data && services.length === 0 && (
          <EmptyState title={t('empty.title')} description={t('empty.description')} />
        )}
        {silent.map((name) => (
          <Alert key={name} tone="warning" className="mb-4">
            {t('silent', { environment: t(`steps.${name}`) })}
          </Alert>
        ))}

        {selected && (
          <div className="grid items-start gap-4 lg:grid-cols-[16rem_minmax(0,1fr)]">
            <Card>
              <ServiceList
                services={services}
                selected={selected.service}
                updatedAt={query.dataUpdatedAt}
                onSelect={select}
              />
            </Card>
            <div ref={panelRef} className="min-w-0">
              <ServicePanel
                key={selected.service}
                service={selected}
                refetchInterval={refreshOf(selected.activity !== null)}
              />
            </div>
          </div>
        )}
      </div>
    </PermissionGate>
  );
}
