import { severityBadgeClassFor, severityLabel } from './palette';

type SeverityBadgeProps = {
  severity?: string | null;
};

export function SeverityBadge({ severity }: SeverityBadgeProps) {
  const label = severity ? severityLabel(severity) : '-';
  const classes = severityBadgeClassFor(severity);
  return <span className={classes}>{label}</span>;
}
