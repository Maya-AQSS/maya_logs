<?php

declare(strict_types=1);

namespace App\Notifications\Rules;

use App\Repositories\Contracts\LogRepositoryInterface;
use Maya\Messaging\Publishers\NotificationPublisher;

class ErrorSpikeRule implements ScheduledNotificationRule
{
    private const MAX = 2_147_483_647;

    public function __construct(
        private readonly LogRepositoryInterface $logRepository,
    ) {}

    public static function invalidParams(array $params): ?string
    {
        $unknown = array_diff_key($params, self::settings([]));
        if ($unknown !== []) {
            return 'unknown params: '.implode(', ', array_keys($unknown));
        }

        $invalid = array_filter(self::settings($params), static fn (mixed $value): bool => ! (is_int($value) || is_string($value))
            || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX]]) === false);

        return $invalid === [] ? null : 'params must be integers from 1: '.implode(', ', array_keys($invalid));
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private static function settings(array $params): array
    {
        return array_filter($params, static fn (mixed $value): bool => $value !== null) + [
            'window_seconds' => config('logs.error_spike_window_seconds', 60),
            'threshold' => config('logs.error_spike_threshold', 10),
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function evaluate(NotificationPublisher $publisher, array $params, string $severity, RuleAudience $audience): int
    {
        $settings = self::settings($params);

        // Count critical and high severity logs in the window (data access via repo).
        $errorCount = $this->logRepository->countBySeveritiesSince(
            ['critical', 'high'],
            now()->subSeconds((int) $settings['window_seconds']),
        );

        if ($errorCount < (int) $settings['threshold']) {
            return 0;
        }

        // null es el canal común del dashboard; con un grupo, un aviso a cada uno de sus miembros.
        $recipients = $audience->members() ?? [null];

        // i18n resuelto en el dashboard por locale del usuario (claves +
        // params); severidad/url se rellenan desde la definición si se omiten.
        foreach ($recipients as $recipientId) {
            $publisher->send(
                type: 'logs.error_spike',
                recipientId: $recipientId,
                titleKey: 'notifications.logs.error_spike.title',
                bodyKey: 'notifications.logs.error_spike.body',
                params: ['count' => $errorCount],
                severity: $severity,
                channels: ['app'],
                scope: $recipientId === null ? 'dashboard' : 'user',
            );
        }

        return count($recipients);
    }
}
