import { Button, ConfirmDialog } from '@ceedcv-maya/shared-ui-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useUserProfile } from '../../features/user-profile';
import type {
  DeploymentEnvironmentName,
  DeploymentService,
  DeploymentVersion,
} from '../../types/deployments';
import { useRequestDeployment } from './useDeploymentRequests';
import {
  actionOf,
  incoming,
  launchMode,
  missingModules,
  permissionOf,
  planChange,
  splitName,
  versionLabel,
} from './versions';

type Props = {
  service: DeploymentService;
  versions: DeploymentVersion[];
  target: { version: DeploymentVersion; environment: DeploymentEnvironmentName };
  onClose: () => void;
};

/** Qué pasa al poner una versión en un entorno, el botón que lo lanza y los comandos para hacerlo a mano. */
export function ChangeDialog({ service, versions, target, onClose }: Props) {
  const { t } = useTranslation('deployments');
  const { hasPermission } = useUserProfile();
  const request = useRequestDeployment();
  const [copied, setCopied] = useState<'yes' | 'no' | null>(null);
  const change = planChange(service, versions, target.version, target.environment);
  const { environment } = change;
  const action = actionOf(change);
  const mode = launchMode(service, change);
  const allowed = hasPermission(permissionOf(action));
  const launch = mode !== null && allowed;
  const rehearsal = launch && mode === 'rehearsal';
  const label = versionLabel(target.version.version);
  const odoo = service.kind === 'odoo';
  const modules = odoo && change.needsTag ? missingModules(target.version) : [];
  const next = environment === 'prod' && !rehearsal && !odoo ? (change.tag ?? label) : label;
  const names = { version: next, environment: t(`steps.${environment}`) };
  const title = rehearsal
    ? t('request.rehearsal', names)
    : t(change.goesBack ? 'change.back' : 'change.forward', names);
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
  const start = async () => {
    await request.mutateAsync({
      service: service.service,
      payload: {
        environment,
        action,
        version: target.version.version,
        ...(change.needsTag && change.tag && !rehearsal ? { tag: change.tag } : {}),
      },
    });
  };
  const copyLabel = copied === 'yes' ? t('change.copied') : t('change.copy');
  const commands = (
    <pre className="m-0 shrink-0 rounded-md bg-ui-sidebar p-3 font-mono text-xs whitespace-pre-wrap break-words text-text-inverse">
      {change.commands}
    </pre>
  );

  return (
    <ConfirmDialog
      open
      icon={null}
      title={title}
      confirmLabel={
        rehearsal
          ? t('change.rehearse')
          : launch
            ? t(change.goesBack ? 'actions.goBack' : 'change.launch', { version: next })
            : copyLabel
      }
      cancelLabel={t(launch ? 'change.cancel' : 'change.close')}
      onConfirm={launch ? start : copy}
      onCancel={onClose}
      error={request.error?.message ?? (copied === 'no' ? t('change.copyError') : null)}
      description={
        <div className="flex max-h-[60vh] flex-col gap-3 overflow-y-auto">
          <p className="m-0">
            {t(rehearsal ? 'change.rehearsalSummary' : 'change.summary', {
              name: splitName(service.name).name,
              from: versionLabel(service.environments[environment]?.running_version),
              to: next,
            })}
          </p>
          {modules.length > 0 && (
            <div>
              <p className="m-0">{t('change.modules')}</p>
              <ul className="m-0 mt-1 list-disc pl-5">
                {modules.map((module) => (
                  <li key={module.name}>
                    {t(module.new ? 'change.moduleNew' : 'change.module', {
                      name: module.name,
                      version: module.version,
                    })}
                  </li>
                ))}
              </ul>
            </div>
          )}
          {change.needsTag && !rehearsal && modules.length === 0 && (
            <p className="m-0">
              {t(change.tag ? 'change.needsTag' : 'change.needsUnknownTag', {
                version: label,
                tag: next,
              })}
            </p>
          )}
          {change.goesBack && !rehearsal && (
            <Warning>{t(odoo ? 'change.odooBack' : 'change.database')}</Warning>
          )}
          {odoo && !change.goesBack && environment === 'prod' && (
            <Warning>{t('change.odooForward')}</Warning>
          )}
          {environment === 'prod' && launch && !rehearsal && !odoo && (
            <Warning>{t('change.production')}</Warning>
          )}
          {environment === 'dev' && <Warning>{t('change.nextPush')}</Warning>}
          {onItsWay && (
            <Warning>
              {t('change.onItsWay', { version: versionLabel(onItsWay.version.version) })}
            </Warning>
          )}
          {!change.commands ? (
            !launch && <p className="m-0">{t('change.onlyFromPanel')}</p>
          ) : launch ? (
            <details>
              <summary className="cursor-pointer">{t('change.manual')}</summary>
              <div className="mt-2 flex flex-col items-start gap-2">
                {commands}
                <Button size="xs" variant="outline" onClick={copy}>
                  {copyLabel}
                </Button>
              </div>
            </details>
          ) : (
            <>
              <p className="m-0">{t(allowed ? 'change.byHand' : 'change.notAllowed')}</p>
              {commands}
            </>
          )}
        </div>
      }
    />
  );
}

function Warning({ children }: { children: string }) {
  return <p className="m-0 rounded-md bg-warning-light px-3 py-2 text-warning-dark">{children}</p>;
}
