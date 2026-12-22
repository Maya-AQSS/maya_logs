import { ConfirmDialog } from '@ceedcv-maya/shared-ui-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import type {
  DeploymentEnvironmentName,
  DeploymentService,
  DeploymentVersion,
} from '../../types/deployments';
import { incoming, planChange, splitName, versionLabel } from './versions';

type Props = {
  service: DeploymentService;
  versions: DeploymentVersion[];
  target: { version: DeploymentVersion; environment: DeploymentEnvironmentName };
  onClose: () => void;
};

/** Qué pasa al poner una versión en un entorno y los comandos para hacerlo. */
export function ChangeDialog({ service, versions, target, onClose }: Props) {
  const { t } = useTranslation('deployments');
  const [copied, setCopied] = useState<'yes' | 'no' | null>(null);
  const change = planChange(service, versions, target.version, target.environment);
  const { environment } = change;
  const label = versionLabel(target.version.version);
  const next = environment === 'prod' ? (change.tag ?? label) : label;
  const onItsWay = environment === 'dev' ? incoming(versions, 'dev') : null;

  const copy = async () => {
    try {
      await navigator.clipboard.writeText(change.commands ?? '');
      setCopied('yes');
    } catch {
      setCopied('no');
    }
    return false;
  };

  return (
    <ConfirmDialog
      open
      icon={null}
      title={t(change.goesBack ? 'change.back' : 'change.forward', {
        version: next,
        environment: t(`steps.${environment}`),
      })}
      confirmLabel={copied === 'yes' ? t('change.copied') : t('change.copy')}
      cancelLabel={t('change.close')}
      onConfirm={copy}
      onCancel={onClose}
      error={copied === 'no' ? t('change.copyError') : null}
      description={
        <div className="flex max-h-[60vh] flex-col gap-3 overflow-y-auto">
          <p className="m-0">
            {t('change.summary', {
              name: splitName(service.name).name,
              from: versionLabel(service.environments[environment]?.running_version),
              to: next,
            })}
          </p>
          {change.needsTag && (
            <p className="m-0">
              {t(change.tag ? 'change.needsTag' : 'change.needsUnknownTag', {
                version: label,
                tag: next,
              })}
            </p>
          )}
          {change.goesBack && <Warning>{t('change.database')}</Warning>}
          {environment === 'dev' && <Warning>{t('change.nextPush')}</Warning>}
          {onItsWay && (
            <Warning>
              {t('change.onItsWay', { version: versionLabel(onItsWay.version.version) })}
            </Warning>
          )}
          <p className="m-0">{t('change.byHand')}</p>
          <pre className="m-0 shrink-0 rounded-md bg-ui-sidebar p-3 font-mono text-xs whitespace-pre-wrap break-words text-text-inverse">
            {change.commands}
          </pre>
        </div>
      }
    />
  );
}

function Warning({ children }: { children: string }) {
  return <p className="m-0 rounded-md bg-warning-light px-3 py-2 text-warning-dark">{children}</p>;
}
