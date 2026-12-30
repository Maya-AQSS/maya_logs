<?php

declare(strict_types=1);

use App\Repositories\Contracts\LogRepositoryInterface;
use App\Services\LogIngestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
        'application_id' => 1, 'severity' => 'high', 'message' => 'm', 'resolved' => false, 'created_at' => now(), 'received_at' => now(),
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
    'fuera de la ventana' => [[], ['received_at' => '2026-12-20 14:58:00']],
    'guardado antes de anotar la hora de llegada' => [[], ['received_at' => null]],
    'otra aplicación' => [['source_app' => 'otra'], []],
]);

it('un pico de errores cuenta cuando llega, no a la hora que trae', function (string $occurredAt) {
    DB::table('applications')->insert(['id' => 7, 'name' => 'App', 'slug' => 'app', 'is_active' => true, 'created_at' => now()]);
    makeRule(['schedule_cron' => '* * * * *']);
    $this->mock(NotificationPublisher::class)->shouldReceive('send')->once();

    foreach (range(1, 2) as $i) {
        app(LogIngestionService::class)->ingest(['app' => 'app', 'severity' => 'critical', 'message' => 'x', 'occurred_at' => $occurredAt]);
    }

    // Avisa una vez, y no en cada pasada mientras la fecha del log siga siendo reciente o futura.
    foreach (range(1, 20) as $i) {
        $this->artisan('notifications:evaluate-rules')->assertSuccessful();
        $this->travel(61)->seconds();
    }
})->with([
    'con dos minutos de retraso' => ['2026-12-20T14:58:00Z'],
    'con un reloj algo adelantado' => ['2026-12-20T15:04:00Z'],
    'con fecha de mañana' => ['2026-12-21T14:00:00Z'],
]);

it('una regla que falla se registra y no queda como ejecutada', function (Closure $averia) {
    makeRule(['params' => json_encode(['threshold' => 1])]);
    makeSpikeLog();
    $averia();
    $avisos = [];
    Log::listen(function (MessageLogged $log) use (&$avisos): void {
        $avisos[] = $log->message;
    });

    $this->artisan('notifications:evaluate-rules')->expectsOutputToContain('Published 0')->assertFailed();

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
    'ventana con letras' => [['params' => '{"window_seconds":"cinco"}'], 'params must be integers from 1: window_seconds'],
    'ventana con unidades' => [['params' => '{"window_seconds":"5m"}'], 'params must be integers from 1: window_seconds'],
    'ventana negativa' => [['params' => '{"window_seconds":-60}'], 'params must be integers from 1: window_seconds'],
    'umbral con letras' => [['params' => '{"threshold":"diez"}'], 'params must be integers from 1: threshold'],
    'umbral cero y ventana con decimales' => [['params' => '{"threshold":0,"window_seconds":1.5}'], 'params must be integers from 1: threshold, window_seconds'],
    'umbral que es una lista' => [['params' => '{"threshold":[1]}'], 'params must be integers from 1: threshold'],
    'umbral que es sí o no' => [['params' => '{"threshold":true}'], 'params must be integers from 1: threshold'],
    'parámetro que no existe' => [['params' => '{"treshold":5}'], 'unknown params: treshold'],
]);

it('admite los parámetros escritos como texto y pone los que faltan', function (?string $params, int $logs) {
    config(['logs.error_spike_threshold' => 3]);
    makeRule(['params' => $params]);
    foreach (range(1, $logs) as $_) {
        makeSpikeLog();
    }
    $this->mock(NotificationPublisher::class)->shouldReceive('send')->once();

    $this->artisan('notifications:evaluate-rules')->assertSuccessful();
})->with([
    'como texto' => ['{"threshold":"2","window_seconds":"60"}', 2],
    'uno vacío' => ['{"threshold":null}', 3],
    'ninguno' => [null, 3],
]);

it('no siembra datos de prueba en producción', function () {
    $this->app->detectEnvironment(fn () => 'production');

    $this->artisan('notifications:seed-rule-data')->run();

    $this->assertDatabaseCount('logs', 0);
});

it('avisa solo a la audiencia de la regla', function (?array $audience, array $recipients, int $exitCode = 0) {
    foreach (['dentro' => ['7', true], 'fuera' => ['8', true], 'de-baja' => ['7', false]] as $id => [$group, $active]) {
        DB::table('users')->insert(['id' => $id, 'name' => $id, 'email' => "{$id}@example.org", 'is_active' => $active]);
        foreach (['team_members' => 'team_id', 'user_study_types' => 'study_type_id', 'user_studies' => 'study_id', 'user_course_modules' => 'module_id'] as $table => $column) {
            DB::table($table)->insert(['id' => "{$table}-{$id}", 'user_id' => $id, $column => $group]);
        }
    }
    makeRule(['audience' => $audience === null ? null : json_encode($audience)]);
    makeSpikeLog();
    makeSpikeLog();
    $sent = [];
    $this->mock(NotificationPublisher::class)->shouldReceive('send')->andReturnUsing(
        function (string $type, ?string $recipientId = null, string $title = '', string $body = '', array $channels = [], array $metadata = [], ?string $app = null, ?string $createdAt = null, bool $isCritical = false, string $scope = 'user') use (&$sent): void {
            $sent[] = [$recipientId, $scope];
        },
    );

    $this->artisan('notifications:evaluate-rules')->assertExitCode($exitCode);

    expect($sent)->toBe($recipients);
})->with([
    'sin audiencia' => [null, [[null, 'dashboard']]],
    'todos' => [['notify_all' => true], [[null, 'dashboard']]],
    'equipo' => [['notify_all' => false, 'audience_kind' => 'team', 'audience_team_id' => '7'], [['dentro', 'user']]],
    'tipo de estudio' => [['notify_all' => false, 'audience_kind' => 'academic', 'academic_level' => 'study_type', 'audience_study_type_id' => '7'], [['dentro', 'user']]],
    'estudio' => [['notify_all' => false, 'audience_kind' => 'academic', 'academic_level' => 'study', 'audience_study_id' => '7'], [['dentro', 'user']]],
    'módulo' => [['notify_all' => false, 'audience_kind' => 'academic', 'academic_level' => 'module', 'audience_module_id' => '7'], [['dentro', 'user']]],
    'equipo sin nadie' => [['notify_all' => false, 'audience_kind' => 'team', 'audience_team_id' => '9'], []],
    'que no se entiende' => [['notify_all' => false, 'audience_kind' => 'role'], [], 1],
]);
