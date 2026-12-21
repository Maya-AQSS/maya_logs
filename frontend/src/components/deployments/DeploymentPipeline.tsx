import { useTranslation } from 'react-i18next';
import type { DeploymentService } from '../../types/deployments';
import { type PipelineStep, pipelineSteps } from './pipeline';
import { StatusMark } from './StatusMark';

/** Los pasos de un servicio, en fila; en pantallas estrechas, en columna. */
export function DeploymentPipeline({ service }: { service: DeploymentService }) {
  return (
    <ol className="m-0 grid list-none gap-3 p-0 sm:grid-cols-5">
      {pipelineSteps(service).map((step) => (
        <Step key={step.id} step={step} />
      ))}
    </ol>
  );
}

function Step({ step }: { step: PipelineStep }) {
  const { t } = useTranslation('deployments');

  return (
    <li className="flex min-w-0 items-start gap-2">
      <StatusMark status={step.status} />
      <div className="min-w-0 text-sm leading-tight">
        <p className="m-0 font-semibold text-text-primary dark:text-text-dark-primary">
          {t(`steps.${step.id}`)}
        </p>
        <p className="m-0 mt-0.5 truncate font-mono text-xs text-text-secondary dark:text-text-dark-secondary">
          <span title={step.value ?? undefined}>{step.value ?? t(`status.${step.status}`)}</span>
        </p>
        {step.note && (
          <p className="m-0 mt-0.5 text-xs text-text-muted dark:text-text-dark-muted">
            {t(`notes.${step.note}`)}
          </p>
        )}
        {step.url && (
          <a
            href={step.url}
            target="_blank"
            rel="noopener noreferrer"
            className="mt-0.5 inline-block text-xs text-text-link underline dark:text-text-dark-link"
          >
            {t('actions.viewRun')}
            <span className="sr-only"> ({t(`steps.${step.id}`)})</span>
          </a>
        )}
      </div>
    </li>
  );
}
