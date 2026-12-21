import { Badge, Button, Card } from '@ceedcv-maya/shared-ui-react';
import { useId, useState } from 'react';
import { useTranslation } from 'react-i18next';
import type { DeploymentService } from '../../types/deployments';
import { DeploymentDetails } from './DeploymentDetails';
import { DeploymentPipeline } from './DeploymentPipeline';

export function DeploymentCard({ service }: { service: DeploymentService }) {
  const { t } = useTranslation('deployments');
  const [open, setOpen] = useState(false);
  const detailsId = useId();
  const errors = service.environments.prod?.errors_since_deploy ?? 0;

  return (
    <Card data-testid={`deployment-${service.service}`}>
      <Card.Header>
        <div className="flex min-w-0 flex-wrap items-center gap-2">
          <Card.Title>{service.name}</Card.Title>
          {service.in_sync === false && (
            <Badge size="sm" variant="warning">
              {t('badges.differs')}
            </Badge>
          )}
          {errors > 0 && (
            <Badge size="sm" variant="danger">
              {t('badges.errors', { count: errors })}
            </Badge>
          )}
        </div>
        <Card.Actions>
          <Button
            variant="outline"
            size="xs"
            className="shrink-0 whitespace-nowrap"
            aria-expanded={open}
            aria-controls={detailsId}
            onClick={() => setOpen((value) => !value)}
          >
            {open ? t('actions.hideDetails') : t('actions.showDetails')}
            <span className="sr-only"> ({service.name})</span>
          </Button>
        </Card.Actions>
      </Card.Header>
      <Card.Body>
        <DeploymentPipeline service={service} />
        <div id={detailsId} hidden={!open}>
          {open && (
            <div className="mt-4 border-t border-ui-border-l pt-4 dark:border-ui-dark-border-l">
              <DeploymentDetails service={service} />
            </div>
          )}
        </div>
      </Card.Body>
    </Card>
  );
}
