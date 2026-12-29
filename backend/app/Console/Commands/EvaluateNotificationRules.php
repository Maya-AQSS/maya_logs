<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\NotificationRule;
use App\Models\NotificationRuleRun;
use App\Notifications\Rules\ErrorSpikeRule;
use App\Notifications\Rules\RuleAudience;
use App\Notifications\Rules\ScheduledNotificationRule;
use Cron\CronExpression;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Maya\Messaging\Publishers\NotificationPublisher;
use Maya\Messaging\Support\MessagingConfig;
use Throwable;

/**
 * Level B: reads this service's active scheduled rules from the dashboard
 * (notification_rules FDW view), computes cron due-ness against the local
 * run-state, and dispatches each due rule to its registered evaluator with
 * the admin-configured params/severity.
 */
#[Description('Evaluate dashboard-configured scheduled rules (FDW) and publish alerts')]
#[Signature('notifications:evaluate-rules')]
class EvaluateNotificationRules extends Command
{
    /**
     * @var array<string, class-string<ScheduledNotificationRule>>
     */
    private const EVALUATORS = [
        'logs.error_spike' => ErrorSpikeRule::class,
    ];

    public function handle(NotificationPublisher $publisher): int
    {
        $app = MessagingConfig::appSlug();
        $now = now();
        $total = 0;
        $exitCode = self::SUCCESS;

        foreach (NotificationRule::query()->forApp($app)->get() as $rule) {
            try {
                if (($problem = $this->misconfiguration($rule)) !== null) {
                    $this->warnMisconfigured($rule, $problem);

                    continue;
                }

                if (! $this->isDue($rule, $now)) {
                    continue;
                }

                /** @var ScheduledNotificationRule $evaluator */
                $evaluator = app(self::EVALUATORS[$rule->evaluator_key]);
                $total += $evaluator->evaluate(
                    $publisher,
                    $this->params($rule),
                    (string) ($rule->severity ?? 'info'),
                    RuleAudience::fromArray($rule->audience),
                );

                $this->stampRun((int) $rule->id, $now);
            } catch (Throwable $e) {
                $exitCode = self::FAILURE;
                Log::error('notifications.rule_execution_failed', [
                    'rule_id' => $rule->id ?? null,
                    'evaluator_key' => $rule->evaluator_key ?? null,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Published {$total} notification(s)");

        return $exitCode;
    }

    private function misconfiguration(NotificationRule $rule): ?string
    {
        return match (true) {
            ! isset(self::EVALUATORS[$rule->evaluator_key]) => 'unknown evaluator_key',
            ! CronExpression::isValidExpression((string) $rule->schedule_cron) => 'invalid schedule_cron',
            default => self::EVALUATORS[$rule->evaluator_key]::invalidParams($this->params($rule)),
        };
    }

    /** @return array<string, mixed> */
    private function params(NotificationRule $rule): array
    {
        return is_array($rule->params) ? $rule->params : [];
    }

    /** Una vez por hora: la orden se ejecuta cada minuto. */
    private function warnMisconfigured(NotificationRule $rule, string $problem): void
    {
        if (Cache::add("notification_rule_misconfigured:{$rule->id}", true, now()->addHour())) {
            Log::warning('notifications.rule_misconfigured', [
                'rule_id' => $rule->id,
                'problem' => $problem,
                'evaluator_key' => $rule->evaluator_key,
                'schedule_cron' => $rule->schedule_cron,
                'params' => $rule->params,
            ]);
        }
    }

    private function isDue(NotificationRule $rule, Carbon $now): bool
    {
        $lastRun = NotificationRuleRun::query()->whereKey($rule->id)->value('last_run_at');
        $since = $lastRun !== null ? Carbon::parse($lastRun) : $now->copy()->subYear();

        return (new CronExpression((string) $rule->schedule_cron))->getNextRunDate($since->toDateTimeString()) <= $now;
    }

    private function stampRun(int $ruleId, Carbon $now): void
    {
        NotificationRuleRun::query()->updateOrCreate(['rule_id' => $ruleId], ['last_run_at' => $now]);
    }
}
