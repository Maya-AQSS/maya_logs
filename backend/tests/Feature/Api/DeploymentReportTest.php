<?php

declare(strict_types=1);

use App\Models\DeploymentEvent;
use App\Models\DeploymentRelease;
use App\Models\DeploymentState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'deployments.tokens' => ['dev' => str_repeat('d', 40), 'prod' => str_repeat('p', 40)],
    ]);
});

/** @param  array<string, mixed>  $overrides */
function deploymentService(array $overrides = []): array
{
    return [
        'service' => 'maya-audit',
        'name' => 'maya-audit',
        'kind' => 'app',
        'running_version' => '1.0.0',
        'expected_version' => '1.0.0',
        'health' => 'ok',
        'deploy_status' => 'ok',
        'replicas_ready' => 2,
        'replicas_desired' => 2,
        'deployed_at' => '2026-12-01T10:00:00Z',
        ...$overrides,
    ];
}

/** @param  array<string, mixed>  $service */
function reportDeployment(array $service = [], string $letter = 'p')
{
    return test()->withToken(str_repeat($letter, 40))
        ->postJson('/api/v1/deployments/report', ['services' => [deploymentService($service)]]);
}

it('answers 503 when no agent token is configured', function () {
    config(['deployments.tokens' => ['dev' => null, 'prod' => 'corta']]);

    reportDeployment()->assertStatus(503);
});

it('rejects a missing or unknown token', function () {
    $this->postJson('/api/v1/deployments/report', ['services' => [deploymentService()]])->assertUnauthorized();
    reportDeployment(letter: 'x')->assertUnauthorized();

    expect(DeploymentState::count())->toBe(0);
});

it('takes the environment from the token, not from the body', function () {
    $this->withToken(str_repeat('d', 40))->postJson('/api/v1/deployments/report', [
        'environment' => 'prod',
        'services' => [deploymentService(['environment' => 'prod'])],
    ])->assertNoContent();

    expect(DeploymentState::pluck('environment')->all())->toBe(['dev']);
});

it('stores one row per service and environment', function () {
    reportDeployment()->assertNoContent();
    reportDeployment()->assertNoContent();
    reportDeployment(letter: 'd')->assertNoContent();

    expect(DeploymentState::count())->toBe(2);
});

it('forgets the services the agent no longer reports, only in its environment', function () {
    reportDeployment();
    reportDeployment(letter: 'd');
    reportDeployment(['service' => 'odoo', 'kind' => 'odoo']);

    expect(DeploymentState::orderBy('id')->get()->map(fn ($s) => "{$s->environment}/{$s->service}")->all())
        ->toBe(['dev/maya-audit', 'prod/odoo']);
});

it('stores releases without touching the states', function () {
    reportDeployment();
    $this->withToken(str_repeat('d', 40))->postJson('/api/v1/deployments/report', ['releases' => [[
        'service' => 'maya-audit',
        'version' => '1.1.0',
        'tag' => 'v1.1.0',
        'commit' => '98194227584ace02cff4a3aa6125021b8d61a362',
        'released_at' => '2026-12-20T09:00:00Z',
        'image_status' => 'running',
    ]]])->assertNoContent();

    $release = DeploymentRelease::sole();
    expect($release->image_status->value)->toBe('running')
        ->and($release->registry_status->value)->toBe('unknown')
        ->and(DeploymentState::count())->toBe(1);
});

it('rejects links that are not https', function (string $url) {
    reportDeployment(['deploy_url' => $url])->assertUnprocessable();
})->with(['javascript:alert(1)', 'http://example.com/run/1', 'no-es-un-enlace']);

it('computes the status of the service', function (array $report, string $expected) {
    reportDeployment($report)->assertNoContent();

    expect(DeploymentState::sole()->status->value)->toBe($expected);
})->with([
    'todo bien' => [[], 'ok'],
    'sin comprobación de salud' => [['health' => 'unknown'], 'ok'],
    'no responde' => [['health' => 'failed'], 'failed'],
    'faltan réplicas' => [['replicas_ready' => 1], 'failed'],
    'parado' => [['replicas_ready' => 0, 'replicas_desired' => 0], 'failed'],
    'desplegando, aún faltan réplicas' => [['deploy_status' => 'running', 'replicas_ready' => 1], 'running'],
    'falló, pero la anterior responde' => [['deploy_status' => 'failed'], 'failed'],
    'sin versión' => [['running_version' => null], 'unknown'],
]);

it('keeps the instant of dates that come with an offset', function () {
    reportDeployment(['deployed_at' => '2026-12-20T10:00:00+01:00']);

    expect(DeploymentState::sole()->deployed_at->utc()->toIso8601String())->toBe('2026-12-20T09:00:00+00:00');
});

it('writes one history line per version change', function () {
    reportDeployment();
    reportDeployment();
    reportDeployment(['running_version' => '1.1.0', 'deployed_at' => '2026-12-20T10:00:00Z']);

    $events = DeploymentEvent::orderBy('id')->get();
    expect($events)->toHaveCount(2)
        ->and($events[0]->from_version)->toBeNull()
        ->and($events[1]->from_version)->toBe('1.0.0')
        ->and($events[1]->to_version)->toBe('1.1.0')
        ->and($events[1]->occurred_at->toIso8601String())->toBe('2026-12-20T10:00:00+00:00');
});

it('writes a failure once and its recovery, even through a rollout', function () {
    reportDeployment();
    reportDeployment(['health' => 'failed', 'message' => 'HTTP 500']);
    reportDeployment(['health' => 'failed', 'message' => 'HTTP 500']);
    reportDeployment(['deploy_status' => 'running']);
    reportDeployment();
    reportDeployment();

    expect(DeploymentEvent::orderBy('id')->get()->map(fn ($e) => $e->type->value)->all())
        ->toBe(['deployed', 'failed', 'recovered'])
        ->and(DeploymentEvent::where('type', 'failed')->sole()->message)->toBe('HTTP 500');
});

it('writes the failure of a new version', function () {
    reportDeployment(['health' => 'failed']);
    reportDeployment(['running_version' => '1.1.0', 'health' => 'failed']);

    expect(DeploymentEvent::orderBy('id')->get()->map(fn ($e) => "{$e->type->value} {$e->to_version}")->all())
        ->toBe(['deployed 1.0.0', 'failed 1.0.0', 'deployed 1.1.0', 'failed 1.1.0']);
});

it('does not write a deployment that did not happen when a service comes back to the reports', function () {
    reportDeployment();
    reportDeployment(['service' => 'maya-dms']);
    reportDeployment();
    expect(DeploymentEvent::where('service', 'maya-audit')->count())->toBe(1);

    reportDeployment(['service' => 'maya-dms']);
    reportDeployment(['running_version' => '1.1.0']);
    expect(DeploymentEvent::where('service', 'maya-audit')->latest('id')->first())
        ->from_version->toBe('1.0.0')->to_version->toBe('1.1.0');
});

it('stores a long list of versions with a handful of queries, and the last one wins', function () {
    $release = fn (string $version, string $title): array => ['service' => 'maya-audit', 'version' => $version, 'title' => $title];
    $releases = array_map(fn (int $i): array => $release("1.0.{$i}", 'uno'), range(1, 199));
    $report = fn (array $releases) => $this->withToken(str_repeat('d', 40))
        ->postJson('/api/v1/deployments/report', ['releases' => $releases])->assertNoContent();

    $report([...$releases, $release('1.0.199', 'dos')]);
    DB::enableQueryLog();
    $report($releases);

    expect(DB::getQueryLog())->toHaveCount(2)
        ->and(DeploymentRelease::count())->toBe(199)
        ->and(DeploymentRelease::where('version', '1.0.199')->value('title'))->toBe('uno');
});

it('writes down who calls with an unknown token, once a minute and without the token', function () {
    $this->freezeTime();
    $warnings = [];
    Log::listen(function ($log) use (&$warnings): void {
        $warnings[] = [$log->level, $log->message, $log->context];
    });
    $try = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])->withToken(str_repeat('x', 40))
        ->postJson('/api/v1/deployments/report', [])->assertUnauthorized();
    $warning = fn (string $ip): array => ['warning', 'deployments.invalid_token', ['ip' => $ip, 'path' => 'api/v1/deployments/report']];

    $try('10.0.0.1');
    $try('10.0.0.1');
    $try('10.0.0.2');
    expect($warnings)->toBe([$warning('10.0.0.1'), $warning('10.0.0.2')]);

    $this->travel(61)->seconds();
    $try('10.0.0.1');
    expect($warnings)->toHaveCount(3);

    reportDeployment()->assertNoContent();
    expect($warnings)->toHaveCount(3);
});

it('says when an agent token is ignored for being too short', function () {
    config(['deployments.tokens' => ['dev' => str_repeat('d', 40), 'prod' => 'corta']]);
    Log::shouldReceive('warning')->once()
        ->withArgs(fn (string $message, array $context) => $message === 'deployments.token_too_short' && $context['environments'] === ['prod']);
    Log::shouldReceive('warning')->with('deployments.invalid_token', Mockery::any());

    $this->withToken('corta')->postJson('/api/v1/deployments/report', [])->assertUnauthorized();
    $this->withToken('corta')->postJson('/api/v1/deployments/report', [])->assertUnauthorized();
});
