import { useTranslation } from 'react-i18next';
import type { DeploymentStatus } from '../../types/deployments';

const markClass: Record<DeploymentStatus, string> = {
  ok: 'bg-success-light text-success-dark border-success/40',
  running: 'bg-info-light text-info-dark border-info/40 motion-safe:animate-pulse',
  failed: 'bg-danger-light text-danger-dark border-danger/50',
  unknown:
    'bg-ui-body dark:bg-ui-dark-bg text-text-muted dark:text-text-dark-muted border-ui-border dark:border-ui-dark-border',
};

const glyph: Record<DeploymentStatus, string> = {
  ok: '✓',
  running: '…',
  failed: '✕',
  unknown: '–',
};

/** Marca de estado. El color nunca va solo: lleva símbolo y, para lectores de pantalla, texto. */
export function StatusMark({ status }: { status: DeploymentStatus }) {
  const { t } = useTranslation('deployments');

  return (
    <span
      className={`inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full border text-xs font-bold ${markClass[status]}`}
      title={t(`status.${status}`)}
    >
      <span aria-hidden>{glyph[status]}</span>
      <span className="sr-only">{t(`status.${status}`)}</span>
    </span>
  );
}
