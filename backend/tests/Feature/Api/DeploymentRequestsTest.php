<?php

declare(strict_types=1);

use App\Models\DeploymentRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Maya\Auth\Middleware\JwtMiddleware;

uses(RefreshDatabase::class);

const NEWEST = '0.0.0-main.17.gaaaaaaa';
const OLDEST = '0.9.0';

beforeEach(function () {
    config([
        'cache.default' => 'array',
        'deployments.environment' => 'dev',
        'deployments.tokens' => ['dev' => str_repeat('d', 40), 'prod' => str_repeat('p', 40)],
    ]);
    $this->withoutMiddleware([JwtMiddleware::class]);
    $this->travelTo('2026-12-22T12:00:00Z');

    $userId = $this->userId = (string) Str::uuid();
    User::forceCreate([
        'id' => $userId, 'email' => 'changes@maya.localhost', 'name' => 'Ana Prueba', 'first_name' => 'Ana',
        'last_name' => 'Prueba', 'username' => 'anaprueba', 'is_active' => true,
    ]);
    $this->app['events']->listen(RouteMatched::class, function ($event) use ($userId) {
        $event->request->attributes->set('jwt_user', ['id' => $userId, 'sub' => $userId]);
    });
    seedLogsLoginForTests();
    grantLogsPermission('deployments.index');
    grantLogsPermission('deployments.promote');
    grantLogsPermission('deployments.rollback');
});

/** Desarrollo corre 1.0.0; hay una más nueva y otra más antigua, las dos con su imagen. */
function reportEnvironment(string $environment, array $service = [], array $newest = []): void
{
    $release = fn (string $version, string $commit, string $date, array $extra = []): array => [
        'service' => 'maya-audit', 'version' => $version, 'commit' => str_repeat($commit, 40), 'released_at' => $date,
        'image_status' => 'ok', 'registry_status' => 'ok', ...$extra,
    ];

    test()->withToken(str_repeat($environment[0], 40))->postJson('/api/v1/deployments/report', array_filter([
        'services' => [[
            'service' => 'maya-audit', 'name' => 'AudiCEED', 'kind' => 'app', 'running_version' => '1.0.0',
            'health' => 'ok', 'deploy_status' => 'ok', 'replicas_ready' => 2, 'replicas_desired' => 2,
            'deployed_at' => '2026-11-17T12:36:00Z', 'changes' => 'real', ...$service,
        ]],
        'releases' => $environment === 'dev' ? [
            $release(NEWEST, 'a', '2026-12-22T11:50:00Z', $newest),
            $release('1.0.0', 'b', '2026-11-17T12:31:00Z', ['tag' => 'v1.0.0']),
            $release(OLDEST, 'c', '2026-10-01T10:00:00Z', ['tag' => 'v0.9.0']),
        ] : null,
    ]))->assertNoContent();
}

function askChange(string $version = NEWEST, string $environment = 'dev', string $action = 'deploy', ?string $tag = null): TestResponse
{
    return test()->postJson('/api/v1/deployments/maya-audit/requests', compact('environment', 'action', 'version', 'tag'));
}

function claimAs(string $environment): TestResponse
{
    return test()->withToken(str_repeat($environment[0], 40))->postJson('/api/v1/deployments/requests/claim');
}

function tellProgress(string $environment, int $id, array $report): TestResponse
{
    return test()->withToken(str_repeat($environment[0], 40))->patchJson("/api/v1/deployments/requests/{$id}", $report);
}

it('writes a change down, hands it to the agent of its environment and shows how it went', function () {
    reportEnvironment('dev');

    $id = askChange()->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.rehearsal', false)
        ->assertJsonPath('data.from_version', '1.0.0')
        ->assertJsonPath('data.requested_by', 'Ana Prueba')
        ->json('data.id');

    claimAs('prod')->assertNoContent();
    claimAs('dev')->assertOk()->assertJsonPath('data.id', $id)->assertJsonPath('data.version', NEWEST);
    claimAs('dev')->assertNoContent();

    tellProgress('dev', $id, ['status' => 'running', 'url' => 'https://github.com/x/y/actions/runs/1'])
        ->assertOk()->assertJsonPath('data.cancel_requested', false);
    $this->travel(90)->seconds();
    tellProgress('dev', $id, ['status' => 'done', 'log' => "línea 1\nlínea 2"])->assertOk();

    $list = $this->getJson('/api/v1/deployments/maya-audit/requests')->assertOk()->assertJsonCount(1, 'data');
    expect($list->json('data.0'))->toMatchArray(['status' => 'done', 'elapsed_seconds' => 90, 'url' => 'https://github.com/x/y/actions/runs/1'])
        ->not->toHaveKey('log');
    $this->getJson("/api/v1/deployments/requests/{$id}")->assertJsonPath('data.log', "línea 1\nlínea 2");
});

it('needs the permission of each action', function (string $missing, string $version, string $action) {
    reportEnvironment('dev');
    DB::table('user_resolved_permissions')->where('permission_slug', $missing)->delete();

    askChange($version, action: $action)->assertForbidden();
    expect(DeploymentRequest::count())->toBe(0);
})->with([
    'going up' => ['deployments.promote', NEWEST, 'deploy'],
    'going back' => ['deployments.rollback', OLDEST, 'rollback'],
    'not even seeing the panel' => ['deployments.index', NEWEST, 'deploy'],
]);

it('only cancels for those who could have asked for it', function () {
    DB::table('user_resolved_permissions')->where('permission_slug', 'deployments.promote')->delete();
    $request = DeploymentRequest::create([
        'service' => 'maya-audit', 'environment' => 'dev', 'action' => 'deploy', 'version' => NEWEST, 'rehearsal' => false,
        'status' => 'pending', 'requested_by' => (string) Str::uuid(),
    ]);

    $this->postJson("/api/v1/deployments/requests/{$request->id}/cancel")->assertForbidden()->assertExactJson([
        'error' => ['code' => 'deployments_permission_denied', 'message' => __('deployments.forbidden')],
    ]);
    expect($request->refresh()->status->value)->toBe('pending');
});

it('does not accept the direction the user did not ask for', function () {
    reportEnvironment('dev');

    askChange(OLDEST, action: 'deploy')->assertUnprocessable();
    askChange(NEWEST, action: 'rollback')->assertUnprocessable();
    askChange(OLDEST, action: 'rollback')->assertCreated();
});

it('rejects versions that cannot be deployed', function (string $version, array $newest) {
    reportEnvironment('dev', newest: $newest);

    askChange($version)->assertUnprocessable()->assertJsonValidationErrors('version');
})->with([
    'unknown' => ['9.9.9', []],
    'already running' => ['1.0.0', []],
    'without image' => [NEWEST, ['image_status' => 'failed', 'registry_status' => 'unknown']],
]);

it('accepts one change at a time per environment', function () {
    reportEnvironment('dev');
    askChange()->assertCreated();
    askChange(OLDEST, action: 'rollback')->assertConflict();

    DeploymentRequest::query()->delete();
    reportEnvironment('dev', ['deploy_status' => 'running', 'rollout' => ['version' => NEWEST, 'status' => 'running']]);
    askChange(OLDEST, action: 'rollback')->assertConflict();
});

it('accepts nothing if the agent does not take changes or has gone silent', function () {
    reportEnvironment('dev', ['changes' => null]);
    askChange()->assertConflict();

    reportEnvironment('dev');
    $this->getJson('/api/v1/deployments')->assertJsonPath('data.0.environments.dev.changes', 'real');
    $this->travel(6)->minutes();
    $this->getJson('/api/v1/deployments')->assertJsonPath('data.0.environments.dev.changes', null);
    askChange()->assertConflict();
});

it('only rehearses production from another environment, whatever its agent says', function () {
    reportEnvironment('dev', ['running_version' => NEWEST]);
    reportEnvironment('prod');

    $this->getJson('/api/v1/deployments')->assertJsonPath('data.0.environments.prod.changes', 'rehearsal');
    // Sin etiqueta: en ensayo vale, para ver qué cambiaría.
    askChange(environment: 'prod')->assertCreated()->assertJsonPath('data.rehearsal', true)->assertJsonPath('data.tag', null);
});

it('takes to production only versions that have been tested', function () {
    config(['deployments.environment' => 'prod']);
    reportEnvironment('dev', ['running_version' => NEWEST]);
    reportEnvironment('prod', ['running_version' => OLDEST]);

    askChange('1.0.0', 'prod')->assertUnprocessable();

    reportEnvironment('dev');
    askChange('1.0.0', 'prod', tag: 'v7.0.0')->assertCreated()
        ->assertJsonPath('data.rehearsal', false)
        ->assertJsonPath('data.tag', null);
});

it('does not take to production what may no longer work in development', function (array $dev, int $days) {
    config(['deployments.environment' => 'prod']);
    reportEnvironment('dev', ['running_version' => NEWEST, ...$dev], ['tag' => 'v1.1.0']);
    $this->travel($days)->days();
    reportEnvironment('prod');

    askChange(environment: 'prod')->assertJsonPath('errors.version.0', __('deployments.not_tested'));
})->with([
    'its agent has gone silent' => [[], 3],
    'its health is unknown' => [['health' => 'unknown'], 0],
]);

it('tells going up from going back when what runs is not among the reported versions', function (string $runs, string $since, string $version, string $action, array $missing, int $status) {
    reportEnvironment('dev', ['running_version' => $runs, 'deployed_at' => $since]);
    DB::table('user_resolved_permissions')->whereIn('permission_slug', $missing)->delete();

    askChange($version, action: $action)->assertStatus($status);
})->with([
    'its number is higher: not up' => ['2.0.0', '2026-12-22T11:00:00Z', OLDEST, 'deploy', ['deployments.rollback'], 422],
    'its number is higher: back' => ['2.0.0', '2026-12-22T11:00:00Z', OLDEST, 'rollback', ['deployments.promote'], 201],
    'its main build is older: up' => ['0.0.0-main.9.gbbbbbbb', '2026-12-22T11:55:00Z', NEWEST, 'deploy', ['deployments.rollback'], 201],
    'released after it was deployed: up' => ['2.0.0', '2026-12-22T11:00:00Z', NEWEST, 'deploy', ['deployments.rollback'], 201],
    'impossible to know: up' => ['cfb6d406', '2026-12-22T11:55:00Z', '1.0.0', 'deploy', ['deployments.rollback'], 403],
    'impossible to know: back' => ['cfb6d406', '2026-12-22T11:55:00Z', '1.0.0', 'rollback', ['deployments.promote'], 403],
    'impossible to know, with both permissions' => ['cfb6d406', '2026-12-22T11:55:00Z', '1.0.0', 'rollback', [], 201],
]);

it('needs both permissions when nobody knows what runs in production', function (array $missing, string $version, string $action, int $status) {
    config(['deployments.environment' => 'prod']);
    $history = [
        ['version' => OLDEST, 'deployed_at' => '2026-10-02T10:00:00Z', 'status' => 'ok'],
        ['version' => '1.0.0', 'deployed_at' => '2026-11-17T12:36:00Z', 'status' => 'ok'],
    ];
    reportEnvironment('dev');
    reportEnvironment('prod', ['history' => $history]);
    reportEnvironment('prod', ['running_version' => null, 'history' => $history]);
    DB::table('user_resolved_permissions')->whereIn('permission_slug', $missing)->delete();

    askChange($version, 'prod', $action)->assertStatus($status);
    expect(DeploymentRequest::count())->toBe($status === 201 ? 1 : 0);
})->with([
    'an old one, without permission to go back' => [['deployments.rollback'], OLDEST, 'deploy', 403],
    'an old one, without permission to go up' => [['deployments.promote'], OLDEST, 'rollback', 403],
    'the one in development, without permission to go back' => [['deployments.rollback'], '1.0.0', 'deploy', 403],
    'with both' => [[], OLDEST, 'rollback', 201],
]);

it('publishes an untagged version with the number the user saw', function () {
    config(['deployments.environment' => 'prod']);
    reportEnvironment('dev', ['running_version' => NEWEST], ['next_version' => '1.1.0']);
    reportEnvironment('prod');

    askChange(environment: 'prod')->assertJsonPath('errors.version.0', __('deployments.tag_changed'));
    askChange(environment: 'prod', tag: 'v1.0.1')->assertJsonPath('errors.version.0', __('deployments.tag_changed'));
    askChange(environment: 'prod', tag: '1.1.0; rm -rf /')->assertJsonValidationErrors('tag');
    askChange(environment: 'prod', tag: 'v1.1.0')->assertCreated()->assertJsonPath('data.tag', 'v1.1.0');

    claimAs('prod')->assertJsonPath('data.version', NEWEST)->assertJsonPath('data.tag', 'v1.1.0')->assertJsonPath('data.rehearsal', false);
});

it('does not publish a version whose number is unknown', function () {
    config(['deployments.environment' => 'prod']);
    reportEnvironment('dev', ['running_version' => NEWEST]);
    reportEnvironment('prod');

    askChange(environment: 'prod', tag: 'v1.1.0')->assertJsonPath('errors.version.0', __('deployments.no_tag'));
    expect(DeploymentRequest::count())->toBe(0);
});

it('goes back in production to a version that was there', function () {
    config(['deployments.environment' => 'prod']);
    reportEnvironment('dev', ['running_version' => NEWEST]);
    reportEnvironment('prod', ['history' => [
        ['version' => OLDEST, 'deployed_at' => '2026-10-02T10:00:00Z', 'status' => 'ok'],
        ['version' => '1.0.0', 'deployed_at' => '2026-11-17T12:36:00Z', 'status' => 'ok'],
    ]]);

    askChange(OLDEST, 'prod', 'rollback')->assertCreated();
});

it('cancels at once what nobody has picked up, and tells the agent about the rest', function () {
    reportEnvironment('dev');
    $id = askChange()->json('data.id');
    $this->postJson("/api/v1/deployments/requests/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    claimAs('dev')->assertNoContent();
    $this->postJson("/api/v1/deployments/requests/{$id}/cancel")->assertConflict();

    $id = askChange()->json('data.id');
    claimAs('dev')->assertOk();
    $this->postJson("/api/v1/deployments/requests/{$id}/cancel")
        ->assertJsonPath('data.status', 'running')->assertJsonPath('data.cancel_requested', true);
    tellProgress('dev', $id, ['status' => 'running'])->assertJsonPath('data.cancel_requested', true);
    tellProgress('dev', $id, ['status' => 'cancelled'])->assertOk();
    tellProgress('dev', $id, ['status' => 'running'])->assertConflict();
});

it('writes down and audits who asks for a change and who cancels it', function () {
    $audits = recordAudits();
    reportEnvironment('dev');
    $other = (string) Str::uuid();
    foreach (['logs.login', 'deployments.index', 'deployments.promote'] as $slug) {
        DB::table('user_resolved_permissions')->insert(['user_id' => $other, 'permission_slug' => $slug]);
    }
    $as = fn (string $userId) => app('events')->listen(RouteMatched::class,
        fn ($event) => $event->request->attributes->set('jwt_user', ['id' => $userId, 'sub' => $userId]));

    $pending = askChange()->json('data.id');
    $as($other);
    $this->postJson("/api/v1/deployments/requests/{$pending}/cancel")->assertOk();

    $running = askChange()->json('data.id');
    claimAs('dev')->assertOk();
    $as($this->userId);
    $this->postJson("/api/v1/deployments/requests/{$running}/cancel")->assertOk();
    // Otra vez, y otra persona: sigue constando la primera.
    $as($other);
    $this->postJson("/api/v1/deployments/requests/{$running}/cancel")->assertOk()->assertJsonPath('data.cancel_requested', true);

    expect(DeploymentRequest::query()->orderBy('id')->pluck('cancelled_by')->all())->toBe([$other, $this->userId])
        ->and(array_map(fn (array $audit): array => [$audit['entity'], $audit['action'], $audit['user']], $audits->getArrayCopy()))->toBe([
            ['deployment_request', 'request', $this->userId],
            ['deployment_request', 'cancel', $other],
            ['deployment_request', 'request', $other],
            ['deployment_request', 'cancel', $this->userId],
        ])
        ->and(json_encode($audits[0]['new']))->toBe(json_encode([
            'service' => 'maya-audit', 'environment' => 'dev', 'action' => 'deploy', 'version' => NEWEST, 'tag' => null,
            'from_version' => '1.0.0', 'rehearsal' => false,
        ]))
        ->and(json_encode([$audits[1]['previous'], $audits[1]['new']]))
        ->toBe('[{"status":"pending"},{"status":"cancelled","cancel_requested":false}]')
        ->and(json_encode([$audits[3]['previous'], $audits[3]['new']]))
        ->toBe('[{"status":"running"},{"status":"running","cancel_requested":true}]');
});

it('does not audit a change that is refused', function () {
    $audits = recordAudits();
    reportEnvironment('dev');

    askChange('9.9.9')->assertUnprocessable();
    $id = askChange()->json('data.id');
    askChange(OLDEST, action: 'rollback')->assertConflict();
    claimAs('dev');
    tellProgress('dev', $id, ['status' => 'done']);
    $this->postJson("/api/v1/deployments/requests/{$id}/cancel")->assertConflict();

    expect(array_column($audits->getArrayCopy(), 'action'))->toBe(['request']);
});

it('never runs late what nobody picked up in time', function () {
    reportEnvironment('dev');
    $id = askChange()->json('data.id');
    $this->travel(3)->minutes();

    claimAs('dev')->assertNoContent();
    $this->getJson("/api/v1/deployments/requests/{$id}")
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.message', __('deployments.not_claimed'));
});

it('gives up on a change whose agent went silent, but not on a long one', function () {
    reportEnvironment('dev');
    $id = askChange()->json('data.id');
    claimAs('dev')->assertOk();
    foreach (range(1, 3) as $_) {
        $this->travel(9)->minutes();
        tellProgress('dev', $id, ['status' => 'running'])->assertOk();
    }
    $this->travel(11)->minutes();

    $this->getJson('/api/v1/deployments/maya-audit/requests')
        ->assertJsonPath('data.0.status', 'failed')
        ->assertJsonPath('data.0.message', __('deployments.silent'));
});

it('believes an agent that comes back to say how the change ended', function () {
    reportEnvironment('dev');
    $id = askChange()->json('data.id');
    claimAs('dev')->assertOk();
    $this->travel(11)->minutes();
    $this->getJson('/api/v1/deployments/maya-audit/requests')->assertJsonPath('data.0.message', __('deployments.silent'));

    tellProgress('dev', $id, ['status' => 'done'])->assertOk();

    $this->getJson("/api/v1/deployments/requests/{$id}")
        ->assertJsonPath('data.status', 'done')
        ->assertJsonPath('data.message', null)
        ->assertJsonPath('data.elapsed_seconds', 660);
    tellProgress('dev', $id, ['status' => 'failed'])->assertConflict();
});

it('reopens a change whose agent comes back still working on it', function () {
    reportEnvironment('dev');
    $id = askChange()->json('data.id');
    claimAs('dev')->assertOk();
    $this->travel(11)->minutes();
    reportEnvironment('dev');
    $this->getJson('/api/v1/deployments/maya-audit/requests')->assertJsonPath('data.0.status', 'failed');

    tellProgress('dev', $id, ['status' => 'running'])->assertOk();

    $this->getJson("/api/v1/deployments/requests/{$id}")
        ->assertJsonPath('data.status', 'running')
        ->assertJsonPath('data.message', null)
        ->assertJsonPath('data.finished_at', null);
    askChange(OLDEST, action: 'rollback')->assertConflict();
    tellProgress('dev', $id, ['status' => 'done'])->assertOk();
});

it('does not reopen a change when there is another one, but believes how it ended', function () {
    reportEnvironment('dev');
    $id = askChange()->json('data.id');
    claimAs('dev')->assertOk();
    $this->travel(11)->minutes();
    reportEnvironment('dev');
    $other = askChange(OLDEST, action: 'rollback')->assertCreated()->json('data.id');

    tellProgress('dev', $id, ['status' => 'running'])->assertConflict();
    tellProgress('dev', $id, ['status' => 'done'])->assertOk();

    expect(DeploymentRequest::query()->orderBy('id')->pluck('status', 'id')->map->value->all())
        ->toBe([$id => 'done', $other => 'pending']);
});

it('does not reopen what nobody picked up nor what ended', function (Closure $end) {
    reportEnvironment('dev');
    $id = askChange()->json('data.id');
    $end($id);

    tellProgress('dev', $id, ['status' => 'running'])->assertConflict();
})->with([
    'nobody picked it up' => [function (): void {
        test()->travel(3)->minutes();
        claimAs('dev')->assertNoContent();
    }],
    'it failed' => [function (int $id): void {
        claimAs('dev')->assertOk();
        tellProgress('dev', $id, ['status' => 'failed'])->assertOk();
    }],
]);

it('keeps each agent to its own environment', function () {
    reportEnvironment('dev');
    $id = askChange()->json('data.id');
    claimAs('dev')->assertOk();

    tellProgress('prod', $id, ['status' => 'done'])->assertNotFound();
    test()->withToken(str_repeat('x', 40))->postJson('/api/v1/deployments/requests/claim')->assertUnauthorized();
});

it('refuses links that are not https and states the agent cannot set', function () {
    reportEnvironment('dev');
    $id = askChange()->json('data.id');
    claimAs('dev')->assertOk();

    tellProgress('dev', $id, ['status' => 'running', 'url' => 'javascript:alert(1)'])->assertUnprocessable();
    tellProgress('dev', $id, ['status' => 'pending'])->assertUnprocessable();
});

/** Odoo: desarrollo corre la imagen nueva, con dos módulos sin publicar, y producción, la de antes. */
function reportOdoo(array $modules = [], array $prod = []): void
{
    $module = fn (string $name, string $version, bool $published, bool $new = false): array => [
        'name' => $name, 'version' => $version, 'commit' => str_repeat('e', 40), 'published' => $published, 'new' => $new,
        ...($modules[$name] ?? []),
    ];
    $service = fn (array $extra): array => ['services' => [[
        'service' => 'odoo', 'name' => 'Odoo', 'kind' => 'odoo', 'health' => 'ok', 'deploy_status' => 'ok',
        'replicas_ready' => 2, 'replicas_desired' => 2, ...$extra,
    ]]];

    test()->withToken(str_repeat('d', 40))->postJson('/api/v1/deployments/report', [
        ...$service(['running_version' => '19.0-main.19']),
        'releases' => [
            ['service' => 'odoo', 'version' => '19.0-main.19', 'commit' => str_repeat('a', 40), 'released_at' => '2026-12-22T11:50:00Z',
                'image_status' => 'ok', 'registry_status' => 'ok', 'modules' => [
                    $module('maya_core', '19.0.1.2.1', false),
                    $module('maya_attendance', '19.0.1.2', true),
                    $module('maya_booking', '19.0.1.1.0', false, true),
                ]],
            ['service' => 'odoo', 'version' => 'cfb6d406', 'commit' => 'cfb6d406', 'released_at' => '2026-11-16T17:38:00Z',
                'image_status' => 'ok', 'registry_status' => 'ok', 'modules' => [$module('maya_core', '19.0.1.1', false)]],
        ],
    ])->assertNoContent();
    test()->withToken(str_repeat('p', 40))->postJson('/api/v1/deployments/report', $service([
        'running_version' => 'cfb6d406', 'changes' => 'real', ...$prod,
    ]))->assertNoContent();
}

function askOdoo(string $version, string $action = 'deploy', ?string $tag = null): TestResponse
{
    return test()->postJson('/api/v1/deployments/odoo/requests', ['environment' => 'prod', ...compact('action', 'version', 'tag')]);
}

it('publishes Odoo with the tag of every module that lacks it', function () {
    config(['deployments.environment' => 'prod']);
    reportOdoo();
    $tags = 'maya_booking v19.0.1.1.0, maya_core v19.0.1.2.1';

    expect($this->getJson('/api/v1/deployments/odoo/versions')->json('data.0.modules.2'))->toMatchArray([
        'name' => 'maya_booking', 'version' => '19.0.1.1.0', 'commit' => str_repeat('e', 40), 'published' => false, 'new' => true,
    ]);
    askOdoo('19.0-main.19')->assertJsonPath('errors.version.0', __('deployments.tag_changed'));
    askOdoo('19.0-main.19', tag: 'maya_core v19.0.1.2.1')->assertJsonPath('errors.version.0', __('deployments.tag_changed'));
    askOdoo('19.0-main.19', tag: "{$tags}; rm -rf /")->assertJsonValidationErrors('tag');
    askOdoo('19.0-main.19', tag: $tags)->assertCreated()->assertJsonPath('data.tag', $tags);

    claimAs('prod')->assertJsonPath('data.service', 'odoo')->assertJsonPath('data.action', 'deploy')->assertJsonPath('data.tag', $tags);
});

it('publishes Odoo without a tag once every module has it', function () {
    config(['deployments.environment' => 'prod']);
    reportOdoo(['maya_core' => ['published' => true], 'maya_booking' => ['published' => true]]);

    askOdoo('19.0-main.19')->assertCreated()->assertJsonPath('data.tag', null);
});

it('takes Odoo back to what was there without asking for tags', function () {
    config(['deployments.environment' => 'prod']);
    reportOdoo(prod: ['running_version' => '19.0-main.19', 'history' => [
        ['version' => 'cfb6d406', 'deployed_at' => '2026-11-26T20:21:34Z', 'status' => 'ok'],
        ['version' => '19.0-main.19', 'deployed_at' => '2026-12-22T11:55:00Z', 'status' => 'ok'],
    ]]);

    askOdoo('cfb6d406', 'rollback')->assertCreated()->assertJsonPath('data.tag', null)->assertJsonPath('data.action', 'rollback');
});
