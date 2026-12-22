import { useTranslation } from 'react-i18next';
import type { DeploymentService, DeploymentStepState } from '../../types/deployments';
import { ProgressBar } from './ProgressBar';
import { StatusMark } from './StatusMark';
import { useSecondsSince } from './useSecondsSince';
import { progress, splitName, versionLabel } from './versions';

type Props = {
  services: DeploymentService[];
  selected: string;
  /** Cuándo llegaron los datos: desde ahí avanzan las barras. */
  updatedAt: number;
  onSelect: (service: string) => void;
};

/** Todos los servicios, con lo que está en marcha o ha fallado en cada uno. */
export function ServiceList({ services, selected, updatedAt, onSelect }: Props) {
  const { t } = useTranslation('deployments');
  const seconds = useSecondsSince(
    updatedAt,
    services.some((service) => service.activity !== null),
  );

  return (
    <nav aria-label={t('list.label')}>
      <ul className="m-0 grid list-none gap-1 p-2 sm:grid-cols-2 lg:grid-cols-1">
        {services.map((service) => (
          <li key={service.service}>
            <ServiceButton
              service={service}
              seconds={seconds}
              selected={service.service === selected}
              onSelect={onSelect}
            />
          </li>
        ))}
      </ul>
    </nav>
  );
}

function ServiceButton({
  service,
  seconds,
  selected,
  onSelect,
}: {
  service: DeploymentService;
  seconds: number;
  selected: boolean;
  onSelect: (service: string) => void;
}) {
  const { t } = useTranslation('deployments');
  const { activity } = service;
  const percent = activity ? progress(activity, seconds) : null;
  const { name } = splitName(service.name);

  return (
    // eslint-disable-next-line no-restricted-syntax -- selector de una lista, con marca, dos líneas y barra
    <button
      type="button"
      aria-current={selected || undefined}
      onClick={() => onSelect(service.service)}
      className={`flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-odoo-purple/40 ${selected ? 'bg-odoo-purple/10 dark:bg-odoo-dark-purple/25' : 'hover:bg-ui-body dark:hover:bg-ui-dark-bg'}`}
    >
      <StatusMark state={serviceState(service)} />
      <span className="min-w-0 flex-1">
        <span className="block text-sm font-semibold text-text-primary dark:text-text-dark-primary">
          {name}
        </span>
        <span className="block text-xs text-text-secondary dark:text-text-dark-secondary">
          <ServiceSummary service={service} percent={percent} />
        </span>
        {activity?.state === 'running' && (
          <ProgressBar percent={percent} label={t('list.progress', { name })} className="mt-1" />
        )}
      </span>
    </button>
  );
}

function serviceState(service: DeploymentService): DeploymentStepState | 'unknown' {
  if (service.activity) return service.activity.state;
  if (service.failure) return 'failed';
  const states = Object.values(service.environments).map((environment) => environment?.status);
  if (states.includes('failed')) return 'failed';
  return states.includes('ok') && !states.includes('unknown') ? 'ok' : 'unknown';
}

/** Una línea: lo que está en marcha, lo que ha fallado o qué versión corre. */
function ServiceSummary({
  service,
  percent,
}: {
  service: DeploymentService;
  percent: number | null;
}) {
  const { t } = useTranslation('deployments');
  const { activity, failure, environments } = service;

  if (activity) {
    const values = { step: t(`steps.${activity.step}`), version: versionLabel(activity.version) };
    return percent === null
      ? t('list.running', values)
      : t('list.runningPercent', { ...values, percent });
  }
  if (failure) {
    return t('list.failed', {
      step: t(`steps.${failure.step}`),
      version: versionLabel(failure.version),
    });
  }
  const down = (['prod', 'dev'] as const).find((name) => environments[name]?.status === 'failed');
  if (down) return t('list.down', { step: t(`steps.${down}`) });
  const silent = (['prod', 'dev'] as const).find((name) => environments[name]?.stale);
  if (silent) return t('list.silent', { step: t(`steps.${silent}`) });

  const dev = versionLabel(environments.dev?.running_version);
  const prod = versionLabel(environments.prod?.running_version);
  return service.in_sync ? t('list.same', { version: dev }) : t('list.different', { dev, prod });
}
