import { Link } from 'react-router-dom';
import { severityDotClassFor } from '../severity/palette';

type SeverityCardProps = {
  title: string;
  href: string;
  severityKey: string;
  unresolvedCount: number;
  resolvedCount: number;
  unresolvedLabel: string;
  resolvedLabel: string;
};

export function SeverityCard({
  title,
  href,
  severityKey,
  unresolvedCount,
  resolvedCount,
  unresolvedLabel,
  resolvedLabel,
}: SeverityCardProps) {
  const cls = [
    'block rounded-lg border border-ui-border bg-ui-card p-4 shadow-card transition-colors',
    'hover:border-odoo-purple/40 dark:border-ui-dark-border dark:bg-ui-dark-card dark:hover:border-odoo-dark-purple/50',
    'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-odoo-purple',
  ].join(' ');

  return (
    <Link to={href} className={cls}>
      <p className="flex items-center gap-2 text-sm font-medium text-text-secondary dark:text-text-dark-secondary">
        <span
          aria-hidden="true"
          className={`h-2 w-2 shrink-0 rounded-full ${severityDotClassFor(severityKey)}`}
        />
        {title}
      </p>
      <p className="mt-2 text-3xl font-bold leading-none tabular-nums text-text-primary dark:text-text-dark-primary">
        {unresolvedCount}
      </p>
      <div className="mt-3 flex items-center justify-between text-xs text-text-secondary dark:text-text-dark-secondary">
        <span>{unresolvedLabel}</span>
        <span>
          {resolvedLabel}: <strong>{resolvedCount}</strong>
        </span>
      </div>
    </Link>
  );
}
