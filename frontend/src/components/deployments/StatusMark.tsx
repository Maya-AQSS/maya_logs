import { useTranslation } from 'react-i18next';
import type { DeploymentStatus, DeploymentStepState } from '../../types/deployments';

type MarkState = DeploymentStepState | DeploymentStatus;

const quiet =
  'bg-ui-card dark:bg-ui-dark-card text-text-muted dark:text-text-dark-muted border-ui-border dark:border-ui-dark-border';

const markClass: Record<MarkState, string> = {
  ok: 'bg-success-light text-success-dark border-success/40',
  running: 'bg-info-light text-info-dark border-info/40',
  waiting: `${quiet} border-dashed`,
  failed: 'bg-danger-light text-danger-dark border-danger/50',
  past: 'bg-ui-body dark:bg-ui-dark-bg text-text-secondary dark:text-text-dark-secondary border-ui-border dark:border-ui-dark-border',
  none: `${quiet} border-dashed`,
  unknown: `${quiet} border-dashed`,
};

const glyph: Record<Exclude<MarkState, 'running'>, string> = {
  ok: '✓',
  waiting: '…',
  failed: '✕',
  past: '✓',
  none: '–',
  unknown: '–',
};

/** Marca de estado. El color nunca va solo: lleva símbolo y, para lectores de pantalla, texto. */
export function StatusMark({ state, size = 'md' }: { state: MarkState; size?: 'sm' | 'md' }) {
  const { t } = useTranslation('deployments');

  return (
    <span
      className={`inline-flex shrink-0 items-center justify-center rounded-full border font-bold ${size === 'sm' ? 'h-5 w-5 text-[0.65rem]' : 'h-6 w-6 text-xs'} ${markClass[state]}`}
      title={t(`state.${state}`)}
    >
      {state === 'running' ? (
        <span
          aria-hidden
          className="h-3 w-3 rounded-full border-2 border-current/30 border-t-current motion-safe:animate-spin"
        />
      ) : (
        <span aria-hidden>{glyph[state]}</span>
      )}
      <span className="sr-only">{t(`state.${state}`)}</span>
    </span>
  );
}
