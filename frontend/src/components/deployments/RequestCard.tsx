import { Alert, Button, Card } from '@ceedcv-maya/shared-ui-react';
import { useId, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useUserProfile } from '../../features/user-profile';
import type { DeploymentRequest } from '../../types/deployments';
import { StatusMark } from './StatusMark';
import { useCancelDeployment, useDeploymentRequestQuery } from './useDeploymentRequests';
import { useSecondsSince } from './useSecondsSince';
import { isOpenRequest, permissionOf, requestMark, safeUrl, versionLabel } from './versions';

/** El último cambio pedido desde el panel: cómo va, quién lo pidió, su registro y anularlo. */
export function RequestCard({
  request,
  updatedAt,
}: {
  request: DeploymentRequest;
  updatedAt: number;
}) {
  const { t } = useTranslation('deployments');
  const { hasPermission } = useUserProfile();
  const cancel = useCancelDeployment();
  const logId = useId();
  const open = isOpenRequest(request);
  const seconds = request.elapsed_seconds + useSecondsSince(updatedAt, open);
  // El resultado de un ensayo es su registro: al acabar se enseña solo.
  const [chosen, setChosen] = useState<boolean | null>(null);
  const showLog = chosen ?? (request.rehearsal && request.status === 'done');
  const url = safeUrl(request.url);
  const time =
    seconds < 60
      ? t('details.seconds', { seconds })
      : t('details.minutes', {
          minutes: Math.floor(seconds / 60),
          seconds: String(seconds % 60).padStart(2, '0'),
        });

  return (
    <Card padding="md" data-testid="request" className="flex flex-col gap-2">
      <div className="flex flex-wrap items-center gap-2">
        <StatusMark state={requestMark(request.status)} />
        <h3 className="m-0 min-w-0 flex-1 text-sm font-bold text-text-primary dark:text-text-dark-primary">
          {t(
            request.rehearsal
              ? 'request.rehearsal'
              : request.action === 'rollback'
                ? 'change.back'
                : 'change.forward',
            {
              version: request.tag ?? versionLabel(request.version),
              environment: t(`steps.${request.environment}`),
            },
          )}
        </h3>
        <span className="text-xs text-text-muted dark:text-text-dark-muted">
          {[request.requested_by, time].filter(Boolean).join(' · ')}
        </span>
      </div>
      <p role="status" className="m-0 text-sm text-text-secondary dark:text-text-dark-secondary">
        {request.cancel_requested && open
          ? (request.message ?? t('request.cancelling'))
          : (request.message ?? t(`request.${request.status}`))}
      </p>
      {cancel.isError && <Alert tone="danger">{cancel.error.message}</Alert>}
      <div className="flex flex-wrap items-center gap-2">
        {request.status !== 'pending' && (
          <Button
            size="xs"
            variant="outline"
            aria-expanded={showLog}
            aria-controls={logId}
            onClick={() => setChosen(!showLog)}
          >
            {t(showLog ? 'request.hideLog' : 'request.showLog')}
          </Button>
        )}
        {open && !request.cancel_requested && hasPermission(permissionOf(request.action)) && (
          <Button
            size="xs"
            variant="outline"
            disabled={cancel.isPending}
            onClick={() => cancel.mutate({ id: request.id, service: request.service })}
          >
            {t('request.cancel')}
          </Button>
        )}
        {url && (
          <a
            href={url}
            target="_blank"
            rel="noopener noreferrer"
            className="text-sm text-text-link underline dark:text-text-dark-link"
          >
            {t('actions.viewLog')}
          </a>
        )}
      </div>
      <div id={logId} hidden={!showLog}>
        {showLog && <RequestLog request={request} />}
      </div>
    </Card>
  );
}

function RequestLog({ request }: { request: DeploymentRequest }) {
  const { t } = useTranslation('deployments');
  const query = useDeploymentRequestQuery({
    id: request.id,
    service: request.service,
    status: request.status,
  });

  if (query.isError) return <Alert tone="danger">{query.error.message}</Alert>;

  return (
    <pre className="m-0 max-h-96 overflow-auto rounded-md bg-ui-sidebar p-3 font-mono text-xs whitespace-pre-wrap break-words text-text-inverse">
      {query.isLoading ? t('loading') : query.data?.log || t('request.noLog')}
    </pre>
  );
}
