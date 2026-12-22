import { Badge, Button, Card } from '@ceedcv-maya/shared-ui-react';
import { useTranslation } from 'react-i18next';
import type {
  DeploymentEnvironmentName,
  DeploymentService,
  DeploymentVersion,
} from '../../types/deployments';
import { ProgressBar } from './ProgressBar';
import { StatusMark } from './StatusMark';
import {
  incoming,
  previousVersion,
  progress,
  promotable,
  safeUrl,
  shortDateTime,
  stepOf,
  versionLabel,
} from './versions';

type Props = {
  service: DeploymentService;
  name: DeploymentEnvironmentName;
  versions: DeploymentVersion[];
  seconds: number;
  /** Ya hay un cambio en marcha en este entorno. */
  busy: boolean;
  onChange: (version: DeploymentVersion, environment: DeploymentEnvironmentName) => void;
};

/** Lo que corre en un entorno, lo que viene de camino y a qué se puede cambiar. */
export function EnvironmentCard({ service, name, versions, seconds, busy, onChange }: Props) {
  const { t, i18n } = useTranslation('deployments');
  const environment = service.environments[name];

  if (!environment) {
    return (
      <Card padding="md">
        <h3 className="m-0 text-sm font-bold text-text-primary dark:text-text-dark-primary">
          {t(`steps.${name}`)}
        </h3>
        <p className="m-0 mt-2 text-sm text-text-muted dark:text-text-dark-muted">
          {t('environment.nobody')}
        </p>
      </Card>
    );
  }

  const row = versions.find((version) => version.steps[name]?.current);
  // Lo que se enseña es si responde lo que corre; que fallara otra versión se dice aparte.
  const state = environment.stale
    ? 'unknown'
    : environment.health === 'failed' || environment.replicas_ready < environment.replicas_desired
      ? 'failed'
      : 'ok';
  const coming = incoming(versions, name);
  const comingStep = coming ? stepOf(coming.version, coming.step) : null;
  const percent = comingStep ? progress(comingStep, seconds) : null;
  const failure = service.failure?.step === name ? service.failure : null;
  const url = safeUrl(environment.deploy_url);
  const errors = environment.errors_since_deploy ?? 0;
  const previous = previousVersion(versions, name);
  const promoted = name === 'prod' ? promotable(versions) : null;
  const rehearsal = environment.changes === 'rehearsal';
  const canChange = Boolean(environment.commands?.deploy) && coming?.step !== name;

  return (
    <Card padding="md" data-testid={`environment-${name}`} className="flex flex-col gap-2">
      <div className="flex items-center gap-2">
        <StatusMark state={state} />
        <h3 className="m-0 flex-1 text-sm font-bold text-text-primary dark:text-text-dark-primary">
          {t(`steps.${name}`)}
        </h3>
        {environment.deployed_at && (
          <span className="text-xs text-text-muted dark:text-text-dark-muted">
            {t('environment.since', {
              date: shortDateTime(environment.deployed_at, i18n.language),
            })}
          </span>
        )}
      </div>

      <p className="m-0 flex flex-wrap items-baseline gap-x-2">
        <span className="text-2xl font-bold tracking-tight text-text-primary dark:text-text-dark-primary">
          {versionLabel(row?.version ?? environment.running_version)}
        </span>
        {row?.commit && row.commit !== row.version && (
          <span className="font-mono text-xs text-text-secondary dark:text-text-dark-secondary">
            {row.commit.slice(0, 7)}
          </span>
        )}
      </p>

      {coming && (
        <div className="text-sm font-semibold text-odoo-teal-d dark:text-odoo-dark-teal">
          <p className="m-0 mb-1">
            {t(percent === null ? 'environment.coming' : 'environment.comingPercent', {
              version: versionLabel(coming.version.version),
              step: t(`steps.${coming.step}`),
              percent,
            })}
          </p>
          <ProgressBar
            percent={percent}
            label={t('environment.progress', { environment: t(`steps.${name}`) })}
          />
        </div>
      )}
      {environment.stale && <Note tone="warning">{t('environment.stale')}</Note>}
      {failure && !coming && (
        <Note tone="danger">
          {t('environment.failed', { version: versionLabel(failure.version) })}
        </Note>
      )}
      {!failure && !coming && state === 'failed' && (
        <Note tone="danger">{environment.message ?? t('environment.down')}</Note>
      )}
      {environment.drift && !coming && (
        <Note tone="warning">
          {t('environment.drift', { version: versionLabel(environment.expected_version) })}
        </Note>
      )}
      {errors > 0 && (
        <span>
          <Badge size="sm" variant="danger">
            {t('environment.errors', { count: errors })}
          </Badge>
        </span>
      )}

      <div className="mt-auto flex flex-wrap items-center gap-2 pt-1">
        {canChange && promoted && (
          <Button size="sm" disabled={busy} onClick={() => onChange(promoted, 'prod')}>
            {rehearsal
              ? t('actions.rehearse', { version: versionLabel(promoted.version) })
              : promoted.tag || !promoted.next_version
                ? t('actions.publish', { version: versionLabel(promoted.version) })
                : t('actions.publishAs', {
                    version: versionLabel(promoted.version),
                    tag: `v${promoted.next_version}`,
                  })}
          </Button>
        )}
        {canChange && previous && (
          <Button
            size="sm"
            variant="outline"
            disabled={busy}
            onClick={() => onChange(previous, name)}
          >
            {t(rehearsal ? 'actions.rehearseBack' : 'actions.goBack', {
              version: versionLabel(previous.version),
            })}
          </Button>
        )}
        {url && (
          <a
            href={url}
            target="_blank"
            rel="noopener noreferrer"
            className="text-sm text-text-link underline dark:text-text-dark-link"
          >
            {t('actions.viewRun')}
            <span className="sr-only"> ({t(`steps.${name}`)})</span>
          </a>
        )}
      </div>
    </Card>
  );
}

function Note({ tone, children }: { tone: 'danger' | 'warning'; children: string }) {
  return (
    <p
      className={`m-0 text-sm font-semibold ${tone === 'danger' ? 'text-danger-dark dark:text-danger-light' : 'text-warning-dark dark:text-warning-light'}`}
    >
      {children}
    </p>
  );
}
