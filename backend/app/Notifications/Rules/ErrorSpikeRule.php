<?php

declare(strict_types=1);

namespace App\Notifications\Rules;

use App\Repositories\Contracts\LogRepositoryInterface;
use Maya\Messaging\Publishers\NotificationPublisher;

class ErrorSpikeRule implements ScheduledNotificationRule
{
    public function __construct(
        private readonly LogRepositoryInterface $logRepository,
    ) {}

    /**
     * @param  array<string, mixed>  $params
     */
    public function evaluate(NotificationPublisher $publisher, array $params, string $severity): int
    {
        $windowSeconds = (int) ($params['window_seconds'] ?? config('logs.error_spike_window_seconds', 60));
        $threshold = (int) ($params['threshold'] ?? config('logs.error_spike_threshold', 10));

        // Count critical and high severity logs in the window (data access via repo).
        $errorCount = $this->logRepository->countBySeveritiesSince(
            ['critical', 'high'],
            now()->subSeconds($windowSeconds),
        );

        if ($errorCount < $threshold) {
            return 0;
        }

        // i18n resuelto en el dashboard por locale del usuario (claves +
        // params); severidad/url se rellenan desde la definición si se omiten.
        $publisher->send(
            type: 'logs.error_spike',
            recipientId: null,
            titleKey: 'notifications.logs.error_spike.title',
            bodyKey: 'notifications.logs.error_spike.body',
            params: ['count' => $errorCount],
            severity: $severity,
            channels: ['app'],
            scope: 'dashboard',
        );

        return 1;
    }
}
