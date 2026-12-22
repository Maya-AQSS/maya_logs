import { createDataHook } from '@ceedcv-maya/shared-auth-react';
import { Alert, Card, EmptyState, PageTitle } from '@ceedcv-maya/shared-ui-react';
import { useTranslation } from 'react-i18next';
import { fetchDeployments } from '../api/deployments';
import { DeploymentCard, summarize } from '../components/deployments';
import { PermissionGate } from '../components/layout/PermissionGate';
import { useUserProfile } from '../features/user-profile';
import { LOGS_PERMISSIONS } from '../permissions';
import type { DeploymentKind, DeploymentService } from '../types/deployments';

const KINDS: DeploymentKind[] = ['app', 'odoo', 'platform'];

const useDeploymentsQuery = createDataHook<null, DeploymentService[]>({
  queryKey: () => ['deployments'],
  fetcher: () => fetchDeployments(),
  // Los agentes informan cada minuto: con esto se ve un despliegue avanzar sin recargar.
  defaultOptions: { staleTime: 0, refetchInterval: 15_000 },
});

export function DeploymentsPage() {
  const { t } = useTranslation('deployments');
  const { hasPermission } = useUserProfile();
  const query = useDeploymentsQuery(null, {
    enabled: hasPermission(LOGS_PERMISSIONS.deploymentsIndex),
  });
  const services = query.data ?? [];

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

        {services.length > 0 && <Summary services={services} />}

        {KINDS.map((kind) => {
          const group = services.filter((service) => service.kind === kind);
          return group.length === 0 ? null : (
            <section key={kind} className="mt-6">
              <h2 className="m-0 mb-3 text-lg font-bold text-text-primary dark:text-text-dark-primary">
                {t(`kinds.${kind}`)}
              </h2>
              <div className="space-y-3">
                {group.map((service) => (
                  <DeploymentCard key={service.service} service={service} />
                ))}
              </div>
            </section>
          );
        })}
      </div>
    </PermissionGate>
  );
}

function Summary({ services }: { services: DeploymentService[] }) {
  const { t } = useTranslation('deployments');
  const { failed, running, silent } = summarize(services);
  const names = (list: DeploymentService[]) => list.map((service) => service.name).join(', ');

  return (
    <div className="space-y-2">
      {failed.length > 0 && (
        <Alert tone="danger">{t('summary.failed', { names: names(failed) })}</Alert>
      )}
      {silent.map((name) => (
        <Alert key={name} tone="warning">
          {t('summary.silent', { environment: t(`steps.${name}`) })}
        </Alert>
      ))}
      {running.length > 0 && (
        <Alert tone="info">{t('summary.running', { names: names(running) })}</Alert>
      )}
      {failed.length + silent.length + running.length === 0 && (
        <Alert tone="success">{t('summary.ok')}</Alert>
      )}
    </div>
  );
}
