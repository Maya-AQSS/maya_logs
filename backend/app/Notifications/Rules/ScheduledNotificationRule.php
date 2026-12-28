<?php

declare(strict_types=1);

namespace App\Notifications\Rules;

use Maya\Messaging\Publishers\NotificationPublisher;

interface ScheduledNotificationRule
{
    /**
     * Evaluate the rule with the dashboard-configured params and publish.
     *
     * Si falla tiene que lanzar: quien la llama lo registra y no la da por ejecutada, así que se
     * vuelve a evaluar al minuto siguiente.
     *
     * @param  array<string, mixed>  $params
     * @return int Number of notifications published
     */
    public function evaluate(NotificationPublisher $publisher, array $params, string $severity): int;
}
