import { createDataHook } from '@ceedcv-maya/shared-auth-react';
import { Alert, Button, Card } from '@ceedcv-maya/shared-ui-react';
import { useId, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { fetchDeploymentVersions } from '../../api/deployments';
import type {
  DeploymentEnvironmentName,
  DeploymentService,
  DeploymentVersion,
} from '../../types/deployments';
import { ChangeDialog } from './ChangeDialog';
import { DeploymentDetails } from './DeploymentDetails';
import { EnvironmentCard } from './EnvironmentCard';
import { useSecondsSince } from './useSecondsSince';
import { VersionRow } from './VersionRow';
import { focusStep, incoming, type StepId, splitName } from './versions';

const useDeploymentVersionsQuery = createDataHook<string, DeploymentVersion[]>({
  queryKey: (service) => ['deployments', service, 'versions'],
  fetcher: (service) => fetchDeploymentVersions(service),
  defaultOptions: { staleTime: 0 },
});

type Target = { version: DeploymentVersion; environment: DeploymentEnvironmentName };

/** Un servicio: sus dos entornos y, debajo, sus versiones con su recorrido. */
export function ServicePanel({
  service,
  refetchInterval,
}: {
  service: DeploymentService;
  refetchInterval: number;
}) {
  const { t } = useTranslation('deployments');
  const query = useDeploymentVersionsQuery(service.service, { refetchInterval });
  const versions = query.data ?? [];
  // Sin tocar nada, abierto lo que está en marcha o ha fallado, y se pasa solo al paso siguiente.
  const [chosen, setChosen] = useState<{ version: string; step: StepId } | 'closed' | null>(null);
  const [target, setTarget] = useState<Target | null>(null);
  const [showDetails, setShowDetails] = useState(false);
  const detailsId = useId();
  const seconds = useSecondsSince(query.dataUpdatedAt, service.activity !== null);

  const open = chosen === null ? focusStep(versions) : chosen === 'closed' ? null : chosen;
  const busy = { dev: false, prod: incoming(versions, 'prod') !== null };
  busy.dev = versions.some((version) => version.steps.dev?.state === 'running');
  const { name, repository } = splitName(service.name);
  const change = (version: DeploymentVersion, environment: DeploymentEnvironmentName) =>
    setTarget({ version, environment });

  return (
    <div className="flex min-w-0 flex-col gap-4">
      <h2 className="m-0 flex flex-wrap items-baseline gap-x-2 text-xl font-bold text-text-primary dark:text-text-dark-primary">
        {name}
        {repository && (
          <span className="text-sm font-normal text-text-secondary dark:text-text-dark-secondary">
            {repository}
          </span>
        )}
      </h2>

      <div className="grid gap-4 md:grid-cols-2">
        {(['dev', 'prod'] as const).map((environment) => (
          <EnvironmentCard
            key={environment}
            service={service}
            name={environment}
            versions={versions}
            seconds={seconds}
            onChange={change}
          />
        ))}
      </div>

      <Card>
        <Card.Header>
          <Card.Title>{t('versions.title')}</Card.Title>
        </Card.Header>
        {query.isError && (
          <Alert tone="danger" className="m-4">
            {t('versions.loadError', { message: query.error.message })}
          </Alert>
        )}
        {query.isLoading && (
          <p className="m-0 p-4 text-sm text-text-muted dark:text-text-dark-muted">
            {t('loading')}
          </p>
        )}
        <ol className="m-0 list-none p-0">
          {versions.map((version) => {
            const openStep = open?.version === version.version ? open.step : null;
            return (
              <VersionRow
                key={version.version}
                service={service}
                version={version}
                seconds={seconds}
                openStep={openStep}
                busy={busy}
                onToggleStep={(step) =>
                  setChosen(openStep === step ? 'closed' : { version: version.version, step })
                }
                onChange={change}
              />
            );
          })}
        </ol>
      </Card>

      <Card>
        <Card.Header>
          <Card.Title>{t('details.title')}</Card.Title>
          <Card.Actions>
            <Button
              variant="outline"
              size="xs"
              aria-expanded={showDetails}
              aria-controls={detailsId}
              onClick={() => setShowDetails((value) => !value)}
            >
              {showDetails ? t('actions.hideDetails') : t('actions.showDetails')}
            </Button>
          </Card.Actions>
        </Card.Header>
        <div id={detailsId} hidden={!showDetails}>
          {showDetails && (
            <Card.Body>
              <DeploymentDetails service={service} />
            </Card.Body>
          )}
        </div>
      </Card>

      {target && (
        <ChangeDialog
          service={service}
          versions={versions}
          target={target}
          onClose={() => setTarget(null)}
        />
      )}
    </div>
  );
}
