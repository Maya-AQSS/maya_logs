<?php

declare(strict_types=1);

namespace App\Services\Concerns;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Maya\Messaging\Publishers\ResilientLogPublisher;
use Maya\Messaging\Support\MessagingConfig;
use Throwable;

/**
 * Publica en maya.logs que no se ha podido leer un registro por su id, sin confundir una avería con
 * un id que no existe.
 *
 * @property-read ResilientLogPublisher $resilientLogPublisher
 */
trait PublishesReadFailures
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    private function publishReadFailure(Throwable $e, string $notFoundCode, array $metadata): void
    {
        $notFound = $e instanceof ModelNotFoundException;

        $this->resilientLogPublisher->publishFromThrowable(
            $e,
            $notFound ? 'medium' : 'high',
            $notFound ? $notFoundCode : 'LAR-LOG-021',
            $metadata,
            MessagingConfig::appSlug(),
        );
    }
}
