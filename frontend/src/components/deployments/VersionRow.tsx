import { Badge, Button } from '@ceedcv-maya/shared-ui-react';
import { useId } from 'react';
import { useTranslation } from 'react-i18next';
import type {
  DeploymentEnvironmentName,
  DeploymentService,
  DeploymentVersion,
} from '../../types/deployments';
import { ProgressBar } from './ProgressBar';
import { StatusMark } from './StatusMark';
import { StepDetails } from './StepDetails';
import {
  canDeploy,
  missingModules,
  progress,
  type StepId,
  shortDateTime,
  stepIds,
  stepOf,
  stepState,
  versionLabel,
} from './versions';

type Props = {
  service: DeploymentService;
  version: DeploymentVersion;
  seconds: number;
  openStep: StepId | null;
  /** Algo se está desplegando ya en ese entorno. */
  busy: Record<DeploymentEnvironmentName, boolean>;
  onToggleStep: (step: StepId) => void;
  onChange: (version: DeploymentVersion, environment: DeploymentEnvironmentName) => void;
};

/** Una versión: qué cambia, dónde está y sus pasos en orden. */
export function VersionRow({
  service,
  version,
  seconds,
  openStep,
  busy,
  onToggleStep,
  onChange,
}: Props) {
  const { t, i18n } = useTranslation('deployments');
  const detailsId = useId();
  const label = versionLabel(version.version);
  const facts = [
    ...version.aliases.map(versionLabel),
    version.commit && version.commit !== version.version ? version.commit.slice(0, 7) : null,
    version.released_at ? shortDateTime(version.released_at, i18n.language) : null,
  ].filter(Boolean);
  const available = (name: DeploymentEnvironmentName) =>
    Boolean(service.environments[name]?.commands?.deploy) && canDeploy(version, name);

  return (
    <li
      data-testid={`version-${version.version}`}
      className="border-t border-ui-border-l px-4 py-4 first:border-t-0 dark:border-ui-dark-border-l"
    >
      <div className="flex flex-wrap items-start gap-x-4 gap-y-2">
        <div className="min-w-0 flex-1 basis-64">
          <h4 className="m-0 flex flex-wrap items-center gap-x-2 gap-y-1 text-base font-bold text-text-primary dark:text-text-dark-primary">
            {label}
            <span className="text-xs font-normal text-text-secondary dark:text-text-dark-secondary">
              {facts.join(' · ')}
            </span>
            {version.steps.dev?.current && (
              <Badge size="sm" variant="info">
                {t('versions.inDev')}
              </Badge>
            )}
            {version.steps.prod?.current && (
              <Badge size="sm" variant="default">
                {t('versions.inProd')}
              </Badge>
            )}
          </h4>
          {version.title && (
            <p className="m-0 mt-0.5 text-sm text-text-secondary dark:text-text-dark-secondary">
              {version.title}
            </p>
          )}
        </div>
        <div className="flex flex-wrap gap-2">
          {available('prod') && (
            <Button
              size="sm"
              variant="outline"
              disabled={busy.prod}
              onClick={() => onChange(version, 'prod')}
            >
              {service.environments.prod?.changes === 'rehearsal'
                ? t('actions.rehearseRow')
                : version.tag || !version.next_version
                  ? t('actions.toProd')
                  : t('actions.publishRow', { tag: `v${version.next_version}` })}
              <span className="sr-only"> ({label})</span>
            </Button>
          )}
          {available('dev') && (
            <Button
              size="sm"
              variant="outline"
              disabled={busy.dev}
              onClick={() => onChange(version, 'dev')}
            >
              {t(version.steps.dev?.state === 'failed' ? 'actions.retryDev' : 'actions.toDev')}
              <span className="sr-only"> ({label})</span>
            </Button>
          )}
        </div>
      </div>

      <ol
        className={`m-0 mt-3 grid list-none grid-cols-2 gap-2 p-0 ${service.kind === 'platform' ? 'sm:grid-cols-4' : 'sm:grid-cols-3 xl:grid-cols-6'}`}
      >
        {stepIds(service.kind).map((id) => (
          <li key={id} className="min-w-0">
            <StepButton
              id={id}
              version={version}
              seconds={seconds}
              open={openStep === id}
              detailsId={detailsId}
              onToggle={() => onToggleStep(id)}
            />
          </li>
        ))}
      </ol>
      {openStep && (
        <div id={detailsId} className="mt-3">
          <StepDetails id={openStep} service={service} version={version} seconds={seconds} />
        </div>
      )}
    </li>
  );
}

function StepButton({
  id,
  version,
  seconds,
  open,
  detailsId,
  onToggle,
}: {
  id: StepId;
  version: DeploymentVersion;
  seconds: number;
  open: boolean;
  detailsId: string;
  onToggle: () => void;
}) {
  const { t } = useTranslation('deployments');
  const state = stepState(version, id);
  const step = stepOf(version, id);
  const percent = step && state === 'running' ? progress(step, seconds) : null;
  const text =
    id === 'commit'
      ? (version.commit?.slice(0, 7) ?? '-')
      : id === 'tag'
        ? version.modules
          ? t('versions.tagged', {
              done: version.modules.length - missingModules(version).length,
              total: version.modules.length,
            })
          : (version.tag ?? t('state.none'))
        : percent !== null
          ? t('versions.percent', { percent })
          : t(step?.current && state === 'ok' ? 'state.current' : `state.${state}`);

  return (
    // eslint-disable-next-line no-restricted-syntax -- casilla de un paso que se despliega, no una acción
    <button
      type="button"
      aria-expanded={open}
      aria-controls={open ? detailsId : undefined}
      onClick={onToggle}
      className={`flex h-full w-full items-center gap-2 rounded-lg border px-3 py-2 text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-odoo-purple/40 ${open ? 'border-odoo-purple bg-odoo-purple/5 dark:border-odoo-dark-purple dark:bg-odoo-dark-purple/20' : 'border-ui-border-l hover:border-odoo-purple/40 dark:border-ui-dark-border dark:hover:border-odoo-dark-purple'}`}
    >
      <StatusMark state={state} size="sm" />
      <span className="min-w-0 flex-1 leading-tight">
        <span className="block text-sm font-semibold text-text-primary dark:text-text-dark-primary">
          {t(`steps.${id}`)}
        </span>
        <span className="block text-xs text-text-secondary dark:text-text-dark-secondary">
          {text}
        </span>
        {state === 'running' && (
          <ProgressBar percent={percent} label={t(`steps.${id}`)} className="mt-1" />
        )}
      </span>
    </button>
  );
}
