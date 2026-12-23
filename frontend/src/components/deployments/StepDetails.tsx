import { Alert, formatDateTime } from '@ceedcv-maya/shared-ui-react';
import type { TFunction } from 'i18next';
import { useTranslation } from 'react-i18next';
import type { DeploymentService, DeploymentVersion } from '../../types/deployments';
import { ProgressBar } from './ProgressBar';
import { StatusMark } from './StatusMark';
import { progress, type StepId, safeUrl, stepOf, stepState, versionLabel } from './versions';

type Props = {
  id: StepId;
  service: DeploymentService;
  version: DeploymentVersion;
  seconds: number;
};

/** Un paso por dentro: cómo va, sus propios pasos y el enlace a su registro. */
export function StepDetails({ id, service, version, seconds }: Props) {
  const { t, i18n } = useTranslation('deployments');
  const step = stepOf(version, id);
  const state = stepState(version, id);
  const running = state === 'running';
  const url = safeUrl(step?.url);

  return (
    <section
      aria-label={t('versions.stepOf', {
        step: t(`steps.${id}`),
        version: versionLabel(version.version),
      })}
      className="max-w-3xl rounded-lg bg-ui-body p-4 dark:bg-ui-dark-bg"
    >
      <h5 className="m-0 text-sm font-bold text-text-primary dark:text-text-dark-primary">
        {t('versions.stepOf', { step: t(`steps.${id}`), version: versionLabel(version.version) })}
      </h5>
      <p className="m-0 mt-1 text-sm text-text-secondary dark:text-text-dark-secondary">
        {describe()}
      </p>
      {running && step && (
        <ProgressBar percent={progress(step, seconds)} label={t(`steps.${id}`)} className="mt-2" />
      )}
      {state === 'failed' && step?.message && (
        <Alert tone="danger" live={false} className="mt-3">
          {step.message}
        </Alert>
      )}
      {id === 'tag' && version.modules && (
        <ul className="m-0 mt-3 flex list-none flex-col gap-1 p-0">
          {version.modules.map((module) => (
            <li
              key={module.name}
              className="flex items-center gap-2 px-2 py-1 text-sm text-text-primary dark:text-text-dark-primary"
            >
              <StatusMark state={module.published ? 'ok' : 'none'} size="sm" />
              <span className="min-w-0 flex-1">
                {module.name} {module.version}
              </span>
              <span className="text-xs text-text-secondary dark:text-text-dark-secondary">
                {t(module.published ? 'details.module.published' : 'details.module.missing')}
              </span>
            </li>
          ))}
        </ul>
      )}
      {step && step.steps.length > 0 && (
        <ol className="m-0 mt-3 flex list-none flex-col gap-1 p-0">
          {step.steps.map((sub) => (
            <li
              key={sub.name}
              className={`flex items-center gap-2 rounded-md px-2 py-1 text-sm text-text-primary dark:text-text-dark-primary ${sub.status === 'running' ? 'bg-info-light/50 dark:bg-info-dark/40' : ''}`}
            >
              <StatusMark state={sub.status} size="sm" />
              <span className="min-w-0 flex-1">{sub.name}</span>
              <span className="text-xs tabular-nums text-text-secondary dark:text-text-dark-secondary">
                {sub.status === 'running'
                  ? elapsed(
                      t,
                      sub.seconds === null ? null : sub.seconds + seconds,
                      sub.expected_seconds,
                    )
                  : sub.seconds !== null && duration(t, sub.seconds)}
              </span>
            </li>
          ))}
        </ol>
      )}
      {url && (
        <a
          href={url}
          target="_blank"
          rel="noopener noreferrer"
          className="mt-3 inline-block text-sm text-text-link underline dark:text-text-dark-link"
        >
          {t('actions.viewLog')}
        </a>
      )}
    </section>
  );

  function describe(): string {
    if (id === 'commit') return version.title ?? version.commit ?? '-';
    if (id === 'tag') {
      if (version.tag) return t('details.tagged', { tag: version.tag });
      if (version.modules) return t('details.moduleTags');
      return version.next_version
        ? t('details.nextTag', { tag: `v${version.next_version}` })
        : t('details.noTag');
    }
    const timing = running
      ? elapsed(
          t,
          step?.elapsed_seconds == null ? null : step.elapsed_seconds + seconds,
          step?.expected_seconds ?? null,
        )
      : null;
    if (running) return timing ? t('details.running', { timing }) : t('state.running');
    if (state === 'ok' && !step?.current && step?.elapsed_seconds) {
      return t('details.took', { duration: duration(t, step.elapsed_seconds) });
    }
    if ((id === 'dev' || id === 'prod') && step?.at && state !== 'waiting') {
      return t(`details.${state === 'ok' ? 'since' : state}`, {
        date: formatDateTime(step.at, i18n.language),
        name: service.name,
      });
    }
    return t(`details.plain.${state}`);
  }
}

function duration(t: TFunction<'deployments'>, seconds: number): string {
  const minutes = Math.floor(seconds / 60);
  return minutes === 0
    ? t('details.seconds', { seconds })
    : t('details.minutes', { minutes, seconds: String(seconds % 60).padStart(2, '0') });
}

/** «39 s de unos 1 min 02 s»; sin referencia, solo lo que lleva. */
function elapsed(
  t: TFunction<'deployments'>,
  seconds: number | null,
  expected: number | null,
): string {
  if (seconds === null) return '';
  return expected
    ? t('details.elapsedOf', { elapsed: duration(t, seconds), expected: duration(t, expected) })
    : duration(t, seconds);
}
