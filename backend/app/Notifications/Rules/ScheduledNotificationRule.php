<?php

declare(strict_types=1);

namespace App\Notifications\Rules;

use Maya\Messaging\Publishers\NotificationPublisher;

interface ScheduledNotificationRule
{
    /**
     * Qué tienen de malo los parámetros del dashboard, que llegan sin comprobar; null si valen. Con uno
     * mal escrito la regla no se evalúa: podría no avisar nunca o avisar siempre.
     *
     * @param  array<string, mixed>  $params
     */
    public static function invalidParams(array $params): ?string;

    /**
     * Evaluate the rule with the dashboard-configured params and publish.
     *
     * Si falla tiene que lanzar: quien la llama lo registra y no la da por ejecutada, así que se
     * vuelve a evaluar al minuto siguiente.
     *
     * @param  array<string, mixed>  $params
     * @param  RuleAudience  $audience  Whom it may reach: nobody outside it is notified
     * @return int Number of notifications published
     */
    public function evaluate(NotificationPublisher $publisher, array $params, string $severity, RuleAudience $audience): int;
}
