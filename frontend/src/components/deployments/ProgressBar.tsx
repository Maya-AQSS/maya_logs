/** Barra de avance. Sin porcentaje, se mueve sin decir cuánto falta. */
export function ProgressBar({
  percent,
  label,
  className = '',
}: {
  percent: number | null;
  label: string;
  className?: string;
}) {
  return (
    <span
      role="progressbar"
      aria-label={label}
      aria-valuemin={0}
      aria-valuemax={100}
      aria-valuenow={percent ?? undefined}
      className={`block h-1 w-full overflow-hidden rounded-full bg-odoo-teal/20 dark:bg-odoo-dark-teal/25 ${className}`}
    >
      <span
        className={`block h-full rounded-full bg-odoo-teal motion-safe:transition-[width] motion-safe:duration-1000 dark:bg-odoo-dark-teal ${percent === null ? 'w-1/3 motion-safe:animate-pulse' : ''}`}
        style={percent === null ? undefined : { width: `${percent}%` }}
      />
    </span>
  );
}
