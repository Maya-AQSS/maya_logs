<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maya\Auth\Middleware\JwtMiddleware;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['cache.default' => 'array']);
    $this->withoutMiddleware([JwtMiddleware::class]);

    $this->userId = (string) Str::uuid();
    User::forceCreate([
        'id'         => $this->userId,
        'email'      => 'logs-resource@maya.localhost',
        'name'       => 'Logs Resource Test',
        'first_name' => 'Logs',
        'last_name'  => 'Resource',
        'username'   => 'logsresource',
        'is_active'  => true,
    ]);

    $userId = $this->userId;
    $this->app['events']->listen(RouteMatched::class, function ($event) use ($userId) {
        $event->request->attributes->set('jwt_user', ['id' => $userId, 'sub' => $userId]);
    });

    seedLoginPermission();
});

function seedLoginPermission(): void
{
    DB::table('user_resolved_permissions')->insert([
        'user_id'         => test()->userId,
        'permission_slug' => 'logs.login',
    ]);
}

function grantPermission(string $slug): void
{
    DB::table('user_resolved_permissions')->insert([
        'user_id'         => test()->userId,
        'permission_slug' => $slug,
    ]);
}

function existingLog(): int
{
    return DB::table('logs')->insertGetId([
        'application_id' => 1, 'severity' => 'high', 'message' => 'm', 'resolved' => false, 'created_at' => now(),
    ]);
}

it('denies logs index without logs.index', function () {
    $response = $this->getJson('/api/v1/logs');

    $response->assertForbidden();
});

it('allows logs index with logs.index', function () {
    grantPermission('logs.index');

    $response = $this->getJson('/api/v1/logs');

    $response->assertOk();
});

it('denies log show without logs.show', function () {
    grantPermission('logs.index');

    $response = $this->getJson('/api/v1/logs/1');

    $response->assertForbidden();
});

it('allows log show with logs.show', function () {
    grantPermission('logs.index');
    grantPermission('logs.show');

    $this->getJson('/api/v1/logs/'.existingLog())->assertOk();
});

it('denies resolve without logs.update', function () {
    grantPermission('logs.show');

    $response = $this->patchJson('/api/v1/logs/1/resolve');

    $response->assertForbidden();
});

it('allows resolve with logs.update', function () {
    grantPermission('logs.show');
    grantPermission('logs.update');

    $this->patchJson('/api/v1/logs/'.existingLog().'/resolve')->assertOk();
});

it('closes the stream and the comments to people who only have logs.login', function (string $method, string $path) {
    $archived = DB::table('archived_logs')->insertGetId([
        'application_id' => 1, 'archived_by_id' => 'otra-persona', 'severity' => 'high', 'message' => 'm',
        'original_created_at' => now(), 'archived_at' => now(),
    ]);
    $code = DB::table('error_codes')->insertGetId(['code' => 'E1', 'name' => 'uno', 'application_id' => 1]);

    $this->json($method, '/api/v1/'.strtr($path, ['{archived}' => $archived, '{code}' => $code]), ['content' => '<p>comentario</p>'])
        ->assertForbidden();
    $this->assertDatabaseCount('comments', 0);
})->with([
    ['GET', 'logs/stream'],
    ['GET', 'archived-logs/{archived}'],
    ['GET', 'archived-logs/{archived}/comments'],
    ['POST', 'archived-logs/{archived}/comments'],
    ['GET', 'error-codes/{code}/comments'],
    ['POST', 'error-codes/{code}/comments'],
]);
