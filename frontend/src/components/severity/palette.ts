import type { LogSeverity } from '../../types/logs';

export type SeverityKey = LogSeverity | 'all';

/**
 * Severidad en pastillas con punto (`.maya-pill` de shared-styles). Se conserva
 * el reparto revisado con QA: Baja en gris (no verde “resuelto”), Media azul
 * frente a Alta ámbar y Crítica roja.
 */
const PILL = 'maya-pill px-2 py-0.5 text-xs';

export const SEVERITY_BADGE_CLASSES: Record<LogSeverity, string> = {
  critical: `${PILL} maya-pill--danger`,
  high: `${PILL} maya-pill--warning`,
  medium: `${PILL} maya-pill--primary`,
  low: `${PILL} maya-pill--neutral`,
  other: `${PILL} maya-pill--neutral`,
};

/** Punto de color de las tarjetas del panel: la tarjeta es blanca y el tono va aquí. */
const SEVERITY_DOT_CLASSES: Record<SeverityKey, string> = {
  all: 'bg-odoo-purple dark:bg-odoo-dark-purple',
  critical: 'bg-danger',
  high: 'bg-warning',
  medium: 'bg-[#3B82F6]',
  low: 'bg-[#94A3B8]',
  other: 'bg-ui-border dark:bg-ui-dark-border',
};

export function severityDotClassFor(key: string): string {
  return (SEVERITY_DOT_CLASSES as Record<string, string>)[key] ?? SEVERITY_DOT_CLASSES.other;
}

export function severityBadgeClassFor(severity: string | null | undefined): string {
  if (!severity) return 'text-text-muted dark:text-text-dark-muted';
  return (
    (SEVERITY_BADGE_CLASSES as Record<string, string>)[severity] ??
    'text-text-muted dark:text-text-dark-muted'
  );
}

export const SEVERITY_LABELS_ES: Record<string, string> = {
  all: 'Todos',
  critical: 'Crítica',
  high: 'Alta',
  medium: 'Media',
  low: 'Baja',
  other: 'Otra',
};

export function severityLabel(key: string): string {
  return SEVERITY_LABELS_ES[key] ?? key;
}
