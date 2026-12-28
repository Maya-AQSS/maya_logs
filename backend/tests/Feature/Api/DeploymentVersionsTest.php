<?php

declare(strict_types=1);

use App\Models\DeploymentRelease;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Str;
use Maya\Auth\Middleware\JwtMiddleware;

uses(RefreshDatabase::class);

const DEPLOY_COMMIT = '98194227584ace02cff4a3aa6125021b8d61a362';
const NEXT_COMMIT = 'aaaaaaa7584ace02cff4a3aa6125021b8d61a362';

beforeEach(function () {
    config([
        'cache.default' => 'array',
        'deployments.tokens' => ['dev' => str_repeat('d', 40), 'prod' => str_repeat('p', 40)],
    ]);
    $this->withoutMiddleware([JwtMiddleware::class]);
    $this->travelTo('2026-12-22T12:00:00Z');

    $userId = $this->userId = (string) Str::uuid();
    User::forceCreate([
        'id' => $userId, 'email' => 'versions@maya.localhost', 'name' => 'Versions Test', 'first_name' => 'Versions',
        'last_name' => 'Test', 'username' => 'versionstest', 'is_active' => true,
    ]);
    $this->app['events']->listen(RouteMatched::class, function ($event) use ($userId) {
        $event->request->attributes->set('jwt_user', ['id' => $userId, 'sub' => $userId]);
    });
    seedLogsLoginForTests();
    grantLogsPermission('deployments.index');
});

/**
 * @param  array<string, mixed>  $service
 * @param  list<array<string, mixed>>  $releases
 */
function reportVersions(string $environment, array $service = [], array $releases = []): void
{
    test()->withToken(str_repeat($environment[0], 40))->postJson('/api/v1/deployments/report', array_filter([
        'services' => [[
            'service' => 'maya-audit', 'name' => 'AudiCEED', 'kind' => 'app', 'running_version' => '1.0.0',
            'expected_version' => '1.0.0', 'health' => 'ok', 'deploy_status' => 'ok', 'replicas_ready' => 2,
            'replicas_desired' => 2, 'deployed_at' => '2026-11-17T12:36:00Z', ...$service,
        ]],
        'releases' => array_map(fn (array $release): array => ['service' => 'maya-audit', 'image_status' => 'ok', ...$release], $releases),
    ]))->assertNoContent();
}

/** Las tres versiones de los ejemplos: la etiquetada, su imagen de main y una más nueva. */
function auditReleases(array $newest = []): array
{
    return [
        ['version' => '0.0.0-main.17.gaaaaaaa', 'commit' => NEXT_COMMIT, 'title' => 'feat: algo nuevo', 'next_version' => '1.1.0', 'released_at' => '2026-12-22T11:50:00Z', 'registry_status' => 'ok', ...$newest],
        ['version' => '1.0.0', 'tag' => 'v1.0.0', 'commit' => DEPLOY_COMMIT, 'released_at' => '2026-11-17T12:31:00Z', 'registry_status' => 'ok'],
        ['version' => '0.0.0-main.16.g9819422', 'commit' => DEPLOY_COMMIT, 'released_at' => '2026-11-16T11:30:00Z', 'registry_status' => 'ok'],
    ];
}

function auditVersions(): array
{
    return test()->getJson('/api/v1/deployments/maya-audit/versions')->assertOk()->json('data');
}

it('lists the versions newest first and joins a tag with the main build of its commit', function () {
    reportVersions('dev', releases: auditReleases());

    $versions = auditVersions();
    expect(array_column($versions, 'version'))->toBe(['0.0.0-main.17.gaaaaaaa', '1.0.0'])
        ->and($versions[0]['title'])->toBe('feat: algo nuevo')
        ->and($versions[0]['next_version'])->toBe('1.1.0')
        ->and($versions[0]['steps']['image']['state'])->toBe('ok')
        ->and($versions[0]['steps']['dev']['state'])->toBe('none')
        ->and($versions[1]['aliases'])->toBe(['0.0.0-main.16.g9819422'])
        ->and($versions[1]['next_version'])->toBeNull()
        ->and($versions[1]['steps']['dev'])->toMatchArray(['state' => 'ok', 'current' => true])
        ->and($versions[1]['steps']['prod'])->toBeNull();
});

it('tells what each environment runs from what it ran before', function () {
    reportVersions('dev', [
        'running_version' => '0.0.0-main.17.gaaaaaaa',
        'history' => [
            ['version' => '1.0.0', 'deployed_at' => '2026-11-17T12:36:00Z', 'status' => 'ok'],
            ['version' => '0.0.0-main.17.gaaaaaaa', 'deployed_at' => '2026-12-22T11:55:00Z', 'status' => 'ok'],
        ],
    ], auditReleases());
    reportVersions('prod');

    [$new, $tagged] = auditVersions();
    expect($new['steps']['dev'])->toMatchArray(['state' => 'ok', 'current' => true])
        ->and($new['steps']['prod']['state'])->toBe('none')
        ->and($tagged['steps']['dev'])->toMatchArray(['state' => 'past', 'current' => false, 'at' => '2026-11-17T12:36:00+00:00'])
        ->and($tagged['steps']['prod'])->toMatchArray(['state' => 'ok', 'current' => true]);
});

it('remembers from its own history what the agent has already forgotten', function () {
    reportVersions('dev', releases: auditReleases());
    reportVersions('dev', ['running_version' => '0.0.0-main.17.gaaaaaaa'], auditReleases());

    expect(auditVersions()[1]['steps']['dev']['state'])->toBe('past');
});

it('shows a build in progress with its steps, how long it takes and what comes next', function () {
    reportVersions('dev', releases: auditReleases(['image_status' => 'running', 'registry_status' => 'unknown', 'stages' => [
        'image' => [
            'status' => 'running', 'url' => 'https://github.com/x/runs/1', 'started_at' => '2026-12-22T11:59:00Z', 'expected_seconds' => 150,
            'steps' => [
                ['name' => 'Preparar el entorno', 'status' => 'ok', 'seconds' => 10],
                ['name' => 'Construir el servidor', 'status' => 'running', 'started_at' => '2026-12-22T11:59:20Z', 'expected_seconds' => 62],
                ['name' => 'Construir la pantalla', 'status' => 'waiting'],
            ],
        ],
        'registry' => ['status' => 'waiting', 'steps' => []],
        'dev' => ['status' => 'waiting', 'steps' => []],
    ]]));

    $steps = auditVersions()[0]['steps'];
    expect($steps['image'])->toMatchArray(['state' => 'running', 'elapsed_seconds' => 60, 'expected_seconds' => 150])
        ->and($steps['image']['steps'][1])->toBe(['name' => 'Construir el servidor', 'status' => 'running', 'seconds' => 40, 'expected_seconds' => 62])
        ->and($steps['registry']['state'])->toBe('waiting')
        ->and($steps['dev']['state'])->toBe('waiting');

    $this->getJson('/api/v1/deployments')
        ->assertJsonPath('data.0.activity.version', '0.0.0-main.17.gaaaaaaa')
        ->assertJsonPath('data.0.activity.step', 'image')
        ->assertJsonPath('data.0.activity.elapsed_seconds', 60)
        ->assertJsonPath('data.0.failure', null);
});

it('follows a deployment by what the cluster shows', function () {
    reportVersions('prod', ['deploy_status' => 'running', 'rollout' => [
        'version' => '0.0.0-main.17.gaaaaaaa', 'status' => 'running', 'percent' => 10,
        'steps' => [['name' => 'Migrar la base de datos', 'status' => 'running']],
    ]]);
    reportVersions('dev', releases: auditReleases());

    [$new, $tagged] = auditVersions();
    expect($new['steps']['prod'])->toMatchArray(['state' => 'running', 'current' => false, 'percent' => 10])
        ->and($tagged['steps']['prod'])->toMatchArray(['state' => 'ok', 'current' => true]);
    $this->getJson('/api/v1/deployments')->assertJsonPath('data.0.activity.step', 'prod');
});

it('says which version failed and which one is still running', function () {
    reportVersions('dev', [
        'deploy_status' => 'failed', 'message' => 'El último despliegue falló y se volvió a la versión anterior',
        'history' => [
            ['version' => '1.0.0', 'deployed_at' => '2026-11-17T12:36:00Z', 'status' => 'ok'],
            ['version' => '0.0.0-main.17.gaaaaaaa', 'deployed_at' => '2026-12-22T11:55:00Z', 'status' => 'failed'],
            ['version' => '1.0.0', 'deployed_at' => '2026-12-22T11:57:00Z', 'status' => 'ok'],
        ],
    ], auditReleases());

    [$new, $tagged] = auditVersions();
    expect($new['steps']['dev'])->toMatchArray(['state' => 'failed', 'current' => false])
        ->and($new['steps']['dev']['message'])->toContain('volvió a la versión anterior')
        ->and($tagged['steps']['dev'])->toMatchArray(['state' => 'ok', 'current' => true]);
    $this->getJson('/api/v1/deployments')
        ->assertJsonPath('data.0.failure.version', '0.0.0-main.17.gaaaaaaa')
        ->assertJsonPath('data.0.failure.step', 'dev');
});

it('points at the newest version when its image failed, and forgets it when a newer one works', function () {
    reportVersions('dev', releases: auditReleases(['image_status' => 'failed', 'registry_status' => 'unknown']));
    $this->getJson('/api/v1/deployments')->assertJsonPath('data.0.failure.step', 'image');

    reportVersions('dev', releases: [
        ['version' => '0.0.0-main.18.gbbbbbbb', 'commit' => str_repeat('b', 40), 'released_at' => '2026-12-22T11:58:00Z', 'registry_status' => 'ok'],
        ...auditReleases(['image_status' => 'failed', 'registry_status' => 'unknown']),
    ]);
    $this->getJson('/api/v1/deployments')->assertJsonPath('data.0.failure', null);
});

it('drops the versions deleted from the registry, but not those of other services', function () {
    reportVersions('dev', releases: [...auditReleases(), ['service' => 'odoo', 'version' => 'cfb6d406']]);
    reportVersions('dev', releases: [auditReleases()[1]]);

    expect(DeploymentRelease::orderBy('service')->pluck('version')->all())->toBe(['1.0.0', 'cfb6d406']);
});

it('always lists what runs, even if nobody reports it as a version', function () {
    reportVersions('prod', ['running_version' => '0.9.0@abcdef12']);

    expect(auditVersions())->toHaveCount(1)
        ->and(auditVersions()[0]['version'])->toBe('0.9.0')
        ->and(auditVersions()[0]['steps']['prod']['current'])->toBeTrue();
});

it('lists what runs in its place by number, if nobody reports it as a version', function () {
    reportVersions('dev', ['running_version' => '0.9.0', 'deployed_at' => '2026-12-22T11:55:00Z'], auditReleases());

    expect(array_column(auditVersions(), 'version'))->toBe(['0.0.0-main.17.gaaaaaaa', '1.0.0', '0.9.0']);

    reportVersions('dev', ['running_version' => '2.0.0', 'deployed_at' => '2026-12-22T11:55:00Z'], auditReleases());
    expect(array_column(auditVersions(), 'version'))->toBe(['2.0.0', '0.0.0-main.17.gaaaaaaa', '1.0.0']);
});

it('treats an empty stage or rollout as missing', function () {
    reportVersions('dev', ['rollout' => (object) []], auditReleases(['image_status' => 'unknown', 'stages' => ['image' => (object) []]]));

    expect(auditVersions()[0]['steps']['image']['state'])->toBe('none');
    $this->getJson('/api/v1/deployments')->assertOk();
});

it('hands over the commands of each environment', function () {
    reportVersions('prod', ['commands' => ['tag' => 'gh api … {tag}', 'deploy' => 'aplicar.sh {version}']]);

    $this->getJson('/api/v1/deployments')->assertJsonPath('data.0.environments.prod.commands.deploy', 'aplicar.sh {version}');
});

it('rejects a step with a state that does not exist', function () {
    $this->withToken(str_repeat('d', 40))->postJson('/api/v1/deployments/report', ['releases' => [[
        'service' => 'maya-audit', 'version' => '1.1.0', 'stages' => ['image' => ['status' => 'ok', 'steps' => [['name' => 'x', 'status' => 'raro']]]],
    ]]])->assertUnprocessable();
});

it('is empty for a service nobody has reported', function () {
    $this->getJson('/api/v1/deployments/no-existe/versions')->assertOk()->assertJsonCount(0, 'data');
});
