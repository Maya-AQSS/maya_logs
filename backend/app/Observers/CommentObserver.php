<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Comment;
use Illuminate\Database\Eloquent\Model;
use Maya\Messaging\Observers\AbstractAuditableModelObserver;

/**
 * Observer CRUD para {@see Comment}. Publica `created`, `updated`,
 * `deleted` al exchange `maya.audit` vía el patrón canónico
 * `AbstractAuditableModelObserver` shared.
 */
final class CommentObserver extends AbstractAuditableModelObserver
{
    /** De un texto mayor se audita el tamaño y la huella: con el de antes y el de ahora, RabbitMQ rechaza el mensaje. */
    private const MAX_CONTENT_BYTES = 65_536;

    protected function auditEntityType(): string
    {
        return 'comment';
    }

    /** @return list<string> */
    protected function auditTemporalKeys(): array
    {
        return ['created_at', 'updated_at'];
    }

    protected function auditSnapshot(Model $model): ?array
    {
        return $this->summarizeContent(parent::auditSnapshot($model));
    }

    protected function auditUpdateDiff(Model $model): array
    {
        return array_map($this->summarizeContent(...), parent::auditUpdateDiff($model));
    }

    /**
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>|null
     */
    private function summarizeContent(?array $values): ?array
    {
        $content = $values['content'] ?? null;

        if (is_string($content) && strlen($content) > self::MAX_CONTENT_BYTES) {
            $values['content'] = ['bytes' => strlen($content), 'sha256' => hash('sha256', $content)];
        }

        return $values;
    }

    protected function resolveAuditUserId(Model $model): string
    {
        // Actor preferente: usuario del panel (JWT actor); fallback al
        // `user_id` del propio comentario (autor) si no hay request HTTP.
        $panel = $this->resolvePanelActorUserId(null);

        return $panel ?? (string) $model->getAttribute('user_id');
    }

    public function created(Comment $comment): void
    {
        $this->auditAfterCreate('created', $comment);
    }

    public function updated(Comment $comment): void
    {
        $this->auditAfterUpdate('updated', $comment);
    }

    public function deleted(Comment $comment): void
    {
        $this->auditAfterDelete('deleted', $comment);
    }
}
