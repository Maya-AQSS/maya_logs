import { createDataHook } from '@ceedcv-maya/shared-auth-react';
import { Alert, Badge, type BadgeVariant, formatDateTime } from '@ceedcv-maya/shared-ui-react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { fetchDeploymentEvents } from '../../api/deployments';
import type {
  DeploymentEnvironment,
  DeploymentEnvironmentName,
  DeploymentEvent,
  DeploymentService,
} from '../../types/deployments';
import { StatusMark } from './StatusMark';
import { useDeploymentRequestsQuery } from './useDeploymentRequests';
import { requestMark, safeUrl, versionLabel } from './versions';

const useDeploymentEventsQuery = createDataHook<string, DeploymentEvent[]>({
  queryKey: (service) => ['deployments', service, 'events'],
  fetcher: (service) => fetchDeploymentEvents(service),
  defaultOptions: { staleTime: 15_000 },
});

const eventVariant: Record<DeploymentEvent['type'], BadgeVariant> = {
  deployed: 'info',
  failed: 'danger',
  recovered: 'success',
};

export function DeploymentDetails({ service }: { service: DeploymentService }) {
  return (
    <div className="grid gap-6 lg:grid-cols-3">
      <EnvironmentDetails name="dev" environment={service.environments.dev} />
      <EnvironmentDetails name="prod" environment={service.environments.prod} />
      <div className="flex min-w-0 flex-col gap-6">
        <Requests service={service.service} />
        <History service={service.service} />
      </div>
    </div>
  );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
  return (
    <section className="min-w-0">
      <h4 className="m-0 mb-2 text-sm font-bold text-text-primary dark:text-text-dark-primary">
        {title}
      </h4>
      {children}
    </section>
  );
}

function EnvironmentDetails({
  name,
  environment,
}: {
  name: DeploymentEnvironmentName;
  environment: DeploymentEnvironment | null;
}) {
  const { t } = useTranslation('deployments');

  if (!environment) {
    return (
      <Section title={t(`steps.${name}`)}>
        <p className="m-0 text-sm text-text-muted dark:text-text-dark-muted">
          {t('environment.nobody')}
        </p>
      </Section>
    );
  }

  const facts: [string, ReactNode][] = [
    [t('fields.version'), <Mono key="version">{environment.running_version ?? '-'}</Mono>],
    ...(environment.drift
      ? ([[t('fields.expected'), <Mono key="expected">{environment.expected_version}</Mono>]] as [
          string,
          ReactNode,
        ][])
      : []),
    [t('fields.since'), environment.deployed_at ? formatDateTime(environment.deployed_at) : '-'],
    ...(environment.deployed_by
      ? ([[t('fields.by'), environment.deployed_by]] as [string, ReactNode][])
      : []),
    [t('fields.health'), t(`state.${environment.health}`)],
    [
      t('fields.replicas'),
      t('replicas', { ready: environment.replicas_ready, desired: environment.replicas_desired }),
    ],
    ...(environment.errors_since_deploy === null
      ? []
      : ([[t('fields.errors'), environment.errors_since_deploy]] as [string, ReactNode][])),
    [t('fields.reported'), formatDateTime(environment.reported_at)],
  ];

  return (
    <Section title={t(`steps.${name}`)}>
      {environment.message && (
        <Alert
          tone={environment.status === 'failed' ? 'danger' : 'info'}
          live={false}
          className="mb-2"
        >
          {environment.message}
        </Alert>
      )}
      <dl className="m-0 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
        {facts.map(([label, value]) => (
          <div key={label} className="contents">
            <dt className="text-text-muted dark:text-text-dark-muted">{label}</dt>
            <dd className="m-0 min-w-0 break-words text-text-primary dark:text-text-dark-primary">
              {value}
            </dd>
          </div>
        ))}
      </dl>
      {environment.components.length > 0 && (
        <SubList title={t('fields.components')}>
          {environment.components.map((component) => (
            <li key={component.name}>
              <Mono>{component.name}</Mono>{' '}
              {t('replicas', { ready: component.ready, desired: component.desired })}
            </li>
          ))}
        </SubList>
      )}
      {environment.modules.length > 0 && (
        <SubList title={t('fields.modules')}>
          {environment.modules.map((module) => (
            <li key={module.name}>
              <Mono>{module.name}</Mono> {module.ref}
              {module.commit && <Mono> {module.commit.slice(0, 8)}</Mono>}
            </li>
          ))}
        </SubList>
      )}
    </Section>
  );
}

function SubList({ title, children }: { title: string; children: ReactNode }) {
  return (
    <div className="mt-3 text-xs text-text-secondary dark:text-text-dark-secondary">
      <p className="m-0 mb-1 font-semibold">{title}</p>
      <ul className="m-0 list-none space-y-0.5 p-0">{children}</ul>
    </div>
  );
}

function Mono({ children }: { children: ReactNode }) {
  return <span className="font-mono text-xs break-all">{children}</span>;
}

function History({ service }: { service: string }) {
  const { t } = useTranslation('deployments');
  const query = useDeploymentEventsQuery(service);

  return (
    <Section title={t('history.title')}>
      {query.isLoading && (
        <p className="m-0 text-sm text-text-muted dark:text-text-dark-muted">{t('loading')}</p>
      )}
      {query.isError && (
        <Alert tone="danger">{t('loadError', { message: query.error.message })}</Alert>
      )}
      {query.data?.length === 0 && (
        <p className="m-0 text-sm text-text-muted dark:text-text-dark-muted">
          {t('history.empty')}
        </p>
      )}
      <ul className="m-0 max-h-72 list-none space-y-2 overflow-y-auto p-0 text-sm">
        {query.data?.map((event) => (
          <li key={event.id}>
            <Badge size="sm" variant={eventVariant[event.type]}>
              {t(`history.${event.type}`)}
            </Badge>{' '}
            {t(`steps.${event.environment}`)}{' '}
            <Mono>
              {event.from_version ? `${event.from_version} → ` : ''}
              {event.to_version ?? ''}
            </Mono>
            <span className="block text-xs text-text-muted dark:text-text-dark-muted">
              {formatDateTime(event.occurred_at)}
              {safeUrl(event.url) && (
                <>
                  {' · '}
                  <a
                    href={safeUrl(event.url) ?? undefined}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="text-text-link underline dark:text-text-dark-link"
                  >
                    {t('actions.viewRun')}
                  </a>
                </>
              )}
            </span>
            {event.message && <span className="block text-xs">{event.message}</span>}
          </li>
        ))}
      </ul>
    </Section>
  );
}

/** Quién ha pedido cada cambio desde el panel y cómo acabó. */
function Requests({ service }: { service: string }) {
  const { t } = useTranslation('deployments');
  const query = useDeploymentRequestsQuery(service);

  return (
    <Section title={t('request.title')}>
      {query.isError && <Alert tone="danger">{query.error.message}</Alert>}
      {query.data?.length === 0 && (
        <p className="m-0 text-sm text-text-muted dark:text-text-dark-muted">
          {t('request.empty')}
        </p>
      )}
      <ul className="m-0 list-none space-y-2 p-0 text-sm">
        {query.data?.map((request) => (
          <li key={request.id} className="flex items-start gap-2">
            <StatusMark state={requestMark(request.status)} size="sm" />
            <span className="min-w-0">
              {t(request.rehearsal ? 'request.rehearsalLine' : 'request.line', {
                version: versionLabel(request.version),
                environment: t(`steps.${request.environment}`),
              })}
              <span className="block text-xs text-text-muted dark:text-text-dark-muted">
                {[request.requested_by, formatDateTime(request.created_at)]
                  .filter(Boolean)
                  .join(' · ')}
              </span>
              {request.message && <span className="block text-xs">{request.message}</span>}
            </span>
          </li>
        ))}
      </ul>
    </Section>
  );
}
