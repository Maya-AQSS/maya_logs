<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\Contracts\DeploymentServiceInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maya\Auth\Middleware\JwtMiddleware;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['cache.default' => 'array', 'deployments.environment' => 'prod']);
    $this->withoutMiddleware([JwtMiddleware::class]);

    $this->userId = (string) Str::uuid();
    User::forceCreate([
        'id' => $this->userId,
        'email' => 'deployments@maya.localhost',
        'name' => 'Deployments Test',
        'first_name' => 'Deployments',
        'last_name' => 'Test',
        'username' => 'deploymentstest',
        'is_active' => true,
    ]);

    $userId = $this->userId;
    $this->app['events']->listen(RouteMatched::class, function ($event) use ($userId) {
        $event->request->attributes->set('jwt_user', ['id' => $userId, 'sub' => $userId]);
    });

    seedLogsLoginForTests();
});

/** @param  array<string, mixed>  $overrides */
function recordDeployment(string $environment, array $overrides = [], array $releases = []): void
{
    app(DeploymentServiceInterface::class)->record($environment, [
        'services' => [[
            'service' => 'maya-audit',
            'kind' => 'app',
            'running_version' => '1.0.0',
            'expected_version' => '1.0.0',
            'health' => 'ok',
            'deploy_status' => 'ok',
            'replicas_ready' => 2,
            'replicas_desired' => 2,
            'deployed_at' => now()->subDay()->toIso8601String(),
            ...$overrides,
        ]],
        'releases' => $releases,
    ]);
}

it('is closed to people who can only see logs', function (string $path) {
    grantLogsPermission('logs.index');

    $this->getJson($path)->assertForbidden();
})->with(['/api/v1/deployments', '/api/v1/deployments/maya-audit/events', '/api/v1/deployments/maya-audit/versions']);

it('opens with its own permission', function (string $path) {
    grantLogsPermission('deployments.index');

    $this->getJson($path)->assertOk();
})->with(['/api/v1/deployments', '/api/v1/deployments/maya-audit/events', '/api/v1/deployments/maya-audit/versions']);

it('returns both environments and whether they run the same version', function () {
    grantLogsPermission('deployments.index');
    recordDeployment('dev', ['running_version' => '1.1.0', 'expected_version' => '1.1.0']);
    recordDeployment('prod');

    $this->getJson('/api/v1/deployments')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.service', 'maya-audit')
        ->assertJsonPath('data.0.in_sync', false)
        ->assertJsonPath('data.0.release', null)
        ->assertJsonPath('data.0.environments.dev.running_version', '1.1.0')
        ->assertJsonPath('data.0.environments.prod.running_version', '1.0.0')
        ->assertJsonPath('data.0.environments.prod.status', 'ok')
        ->assertJsonPath('data.0.environments.prod.drift', false);
});

it('returns null for an environment nobody reports', function () {
    grantLogsPermission('deployments.index');
    recordDeployment('prod');

    $this->getJson('/api/v1/deployments')
        ->assertJsonPath('data.0.environments.dev', null)
        ->assertJsonPath('data.0.in_sync', null);
});

it('marks what runs but is not the version written in IaC', function () {
    grantLogsPermission('deployments.index');
    recordDeployment('prod', ['expected_version' => '1.1.0']);

    $this->getJson('/api/v1/deployments')->assertJsonPath('data.0.environments.prod.drift', true);
});

it('stops trusting a state when the agent goes silent', function () {
    grantLogsPermission('deployments.index');
    recordDeployment('prod');

    $this->travel(10)->minutes();

    $this->getJson('/api/v1/deployments')
        ->assertJsonPath('data.0.environments.prod.status', 'unknown')
        ->assertJsonPath('data.0.environments.prod.stale', true);
});

it('returns the most recent release of each service', function () {
    grantLogsPermission('deployments.index');
    recordDeployment('dev', releases: [
        ['service' => 'maya-audit', 'version' => '1.1.0', 'tag' => 'v1.1.0', 'released_at' => '2026-12-20T09:00:00Z', 'image_status' => 'failed'],
        ['service' => 'maya-audit', 'version' => '1.0.0', 'tag' => 'v1.0.0', 'released_at' => '2026-11-17T09:00:00Z', 'image_status' => 'ok'],
    ]);

    $this->getJson('/api/v1/deployments')
        ->assertJsonPath('data.0.release.tag', 'v1.1.0')
        ->assertJsonPath('data.0.release.image_status', 'failed');
});

it('counts the severe errors since the deployment, only in its own environment', function () {
    grantLogsPermission('deployments.index');
    $appId = DB::table('applications')->insertGetId([
        'name' => 'AudiCEED', 'slug' => 'maya-audit', 'is_active' => true, 'created_at' => now(),
    ]);
    $log = fn (string $severity, $at): array => [
        'application_id' => $appId, 'severity' => $severity, 'message' => 'x', 'metadata' => '{}', 'resolved' => false, 'created_at' => $at,
    ];
    DB::table('logs')->insert([
        $log('critical', now()),
        $log('high', now()),
        $log('low', now()),
        $log('critical', now()->subDays(3)),
    ]);
    recordDeployment('dev');
    recordDeployment('prod');

    $this->getJson('/api/v1/deployments')
        ->assertJsonPath('data.0.environments.prod.errors_since_deploy', 2)
        ->assertJsonPath('data.0.environments.dev.errors_since_deploy', null);
});

it('does not claim zero errors for a service that is not a registered application', function () {
    grantLogsPermission('deployments.index');
    recordDeployment('prod', ['service' => 'keycloak', 'kind' => 'platform']);

    $this->getJson('/api/v1/deployments')->assertOk()
        ->assertJsonPath('data.0.environments.prod.errors_since_deploy', null);
});

it('returns the history, newest first', function () {
    grantLogsPermission('deployments.index');
    recordDeployment('prod');
    recordDeployment('prod', ['running_version' => '1.1.0', 'deployed_at' => now()->toIso8601String()]);

    $this->getJson('/api/v1/deployments/maya-audit/events')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.to_version', '1.1.0')
        ->assertJsonPath('data.0.from_version', '1.0.0')
        ->assertJsonPath('data.0.type', 'deployed');
});
