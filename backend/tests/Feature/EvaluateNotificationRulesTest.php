<?php

declare(strict_types=1);

use App\Repositories\Contracts\LogRepositoryInterface;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Maya\Messaging\Publishers\NotificationPublisher;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-20 15:00:30');
});

/** @param array<string, mixed> $overrides */
function makeRule(array $overrides = []): void
{
    DB::table('notification_rules')->insert(array_merge([
        'id' => 1,
        'evaluator_key' => 'logs.error_spike',
        'source_app' => config('messaging.app'),
        'schedule_cron' => '0 * * * *',
        'severity' => 'high',
        'params' => json_encode(['threshold' => 2, 'window_seconds' => 60]),
    ], $overrides));
}

/** @param array<string, mixed> $overrides */
function makeSpikeLog(array $overrides = []): void
{
    DB::table('logs')->insert(array_merge([
        'application_id' => 1, 'severity' => 'high', 'message' => 'm', 'resolved' => false, 'created_at' => now(),
    ], $overrides));
}

it('publica el pico de errores cuando toca, y no lo repite en la misma hora', function () {
    makeRule();
    makeSpikeLog();
    makeSpikeLog(['severity' => 'critical']);
    $this->mock(NotificationPublisher::class)->shouldReceive('send')->once()
        ->withArgs(fn (...$args) => $args[0] === 'logs.error_spike');

    $this->artisan('notifications:evaluate-rules')->expectsOutputToContain('Published 1')->assertSuccessful();
    $this->assertDatabaseHas('notification_rule_runs', ['rule_id' => 1, 'last_run_at' => now()]);

    $this->travel(10)->minutes();
    makeSpikeLog();
    makeSpikeLog();
    $this->artisan('notifications:evaluate-rules')->expectsOutputToContain('Published 0')->assertSuccessful();
});

it('no publica por debajo del umbral, fuera de la ventana ni reglas de otra aplicación', function (array $rule, array $log) {
    makeRule($rule);
    makeSpikeLog();
    makeSpikeLog($log);
    $this->mock(NotificationPublisher::class)->shouldReceive('send')->never();

    $this->artisan('notifications:evaluate-rules')->expectsOutputToContain('Published 0')->assertSuccessful();
})->with([
    'gravedad baja' => [[], ['severity' => 'low']],
    'fuera de la ventana' => [[], ['created_at' => '2026-12-20 14:58:00']],
    'otra aplicación' => [['source_app' => 'otra'], []],
]);

it('una regla que falla se registra y no queda como ejecutada', function (Closure $averia) {
    makeRule(['params' => json_encode(['threshold' => 0])]);
    $averia();
    $avisos = [];
    Log::listen(function (MessageLogged $log) use (&$avisos): void {
        $avisos[] = $log->message;
    });

    $this->artisan('notifications:evaluate-rules')->expectsOutputToContain('Published 0')->assertSuccessful();

    expect($avisos)->toBe(['notifications.rule_execution_failed']);
    $this->assertDatabaseCount('notification_rule_runs', 0);
})->with([
    'al contar' => [fn () => test()->mock(LogRepositoryInterface::class)
        ->shouldReceive('countBySeveritiesSince')->andThrow(new RuntimeException('bd caída'))],
    'al publicar' => [fn () => DB::table('notification_rules')->update(['severity' => 'no-existe'])],
]);

it('avisa una vez por hora de una regla mal configurada', function (array $rule, string $problem) {
    makeRule($rule);
    Log::shouldReceive('warning')->twice()
        ->withArgs(fn (string $message, array $context) => $message === 'notifications.rule_misconfigured' && $context['problem'] === $problem);

    $this->artisan('notifications:evaluate-rules')->assertSuccessful();
    $this->artisan('notifications:evaluate-rules')->assertSuccessful();
    $this->travel(61)->minutes();
    $this->artisan('notifications:evaluate-rules')->assertSuccessful();

    $this->assertDatabaseCount('notification_rule_runs', 0);
})->with([
    'evaluador desconocido' => [['evaluator_key' => 'logs.error_spikes'], 'unknown evaluator_key'],
    'cron no válido' => [['schedule_cron' => 'cada hora'], 'invalid schedule_cron'],
]);

it('el planificador evalúa las reglas y vacía la cola de reintentos', function () {
    $this->artisan('schedule:list')->assertSuccessful();

    $commands = array_keys(app(Kernel::class)->all());
    $scheduled = array_map(
        fn ($event) => Str::of($event->command)->afterLast("'artisan' ")->before(' ')->toString(),
        app(Schedule::class)->events(),
    );

    expect($scheduled)->toBe(['notifications:evaluate-rules', 'queue:work'])
        ->and(array_diff($scheduled, $commands))->toBe([]);
});

it('no siembra datos de prueba en producción', function () {
    $this->app->detectEnvironment(fn () => 'production');

    $this->artisan('notifications:seed-rule-data')->run();

    $this->assertDatabaseCount('logs', 0);
});
