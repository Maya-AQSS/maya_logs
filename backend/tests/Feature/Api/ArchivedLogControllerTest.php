<?php

declare(strict_types=1);

use App\Models\ArchivedLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maya\Auth\Middleware\JwtMiddleware;
use Maya\Auth\Middleware\RequirePermissionMiddleware;
use Maya\Messaging\Publishers\LogPublisher;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutMiddleware([JwtMiddleware::class, RequirePermissionMiddleware::class]);

    $this->userId = (string) Str::uuid();
    $this->user = User::forceCreate([
        'id'         => $this->userId,
        'email'      => 'arch-test@maya.localhost',
        'name'       => 'Arch User',
        'first_name' => 'Arch',
        'last_name'  => 'User',
        'username'   => 'archuser',
        'is_active'  => true,
    ]);

    $userId = $this->userId;
    $this->app['events']->listen(RouteMatched::class, function ($event) use ($userId) {
        $event->request->attributes->set('jwt_user', ['id' => $userId, 'sub' => $userId]);
    });

    // Create test application
    $this->appId = DB::table('applications')->insertGetId([
        'name'       => 'Arch App',
        'slug'       => 'arch-app-' . Str::random(4),
        'is_active'  => true,
        'created_at' => now(),
    ]);

    seedLogsLoginForTests();
});

function makeArchivedLog(int $appId, string $archivedById, array $overrides = []): int
{
    return DB::table('archived_logs')->insertGetId(array_merge([
        'application_id'      => $appId,
        'archived_by_id'      => $archivedById,
        'severity'            => 'high',
        'message'             => 'Archived log message',
        'metadata'            => json_encode([]),
        'archived_at'         => now(),
        'original_created_at' => now(),
        'updated_at'          => now(),
    ], $overrides));
}

// ─── index ────────────────────────────────────────────────────────────────────

it('returns paginated archived logs', function () {
    makeArchivedLog($this->appId, $this->userId);
    makeArchivedLog($this->appId, $this->userId);

    $response = $this->getJson('/api/v1/archived-logs');

    $response->assertOk();
    expect($response->json('total'))->toBe(2);
    expect($response->json('data'))->toHaveCount(2);
});

it('returns empty list when no archived logs exist', function () {
    $response = $this->getJson('/api/v1/archived-logs');

    $response->assertOk();
    expect($response->json('total'))->toBe(0);
});

it('filters archived logs by severity', function () {
    makeArchivedLog($this->appId, $this->userId, ['severity' => 'critical']);
    makeArchivedLog($this->appId, $this->userId, ['severity' => 'low']);

    $response = $this->getJson('/api/v1/archived-logs?severity=critical');

    $response->assertOk();
    expect($response->json('total'))->toBe(1)
        ->and($response->json('data.0.severity'))->toBe('critical');
});

// ─── show ────────────────────────────────────────────────────────────────────

it('returns single archived log by id', function () {
    $id = makeArchivedLog($this->appId, $this->userId);

    $response = $this->getJson("/api/v1/archived-logs/{$id}");

    $response->assertOk();
    expect($response->json('data.id'))->toBe($id);
});

it('returns 404 for non-existent archived log', function () {
    $response = $this->getJson('/api/v1/archived-logs/99999');

    $response->assertNotFound();
});

// ─── update ──────────────────────────────────────────────────────────────────

it('allows update when user has archived-logs.update', function () {
    grantLogsPermission('archived-logs.update');
    $id = makeArchivedLog($this->appId, $this->userId);

    $response = $this->patchJson("/api/v1/archived-logs/{$id}", [
        'description' => 'Updated description',
    ]);

    $response->assertOk();
    expect($response->json('data.description'))->toBe('Updated description');
});

it('returns 403 when user lacks archived-logs.update', function () {
    $id = makeArchivedLog($this->appId, $this->userId);

    $response = $this->patchJson("/api/v1/archived-logs/{$id}", [
        'description' => 'Should fail',
    ]);

    $response->assertForbidden()->assertExactJson([
        'error' => ['code' => 'archived_logs_permission_denied', 'message' => __('api.error_codes.forbidden')],
    ]);
});

// ─── destroy ─────────────────────────────────────────────────────────────────

it('allows delete when user has archived-logs.delete', function () {
    grantLogsPermission('archived-logs.delete');
    $id = makeArchivedLog($this->appId, $this->userId);

    $response = $this->deleteJson("/api/v1/archived-logs/{$id}");

    $response->assertNoContent();
    $this->assertDatabaseMissing('archived_logs', ['id' => $id, 'deleted_at' => null]);
});

it('returns 403 when user lacks archived-logs.delete', function () {
    $id = makeArchivedLog($this->appId, $this->userId);

    $response = $this->deleteJson("/api/v1/archived-logs/{$id}");

    $response->assertForbidden()->assertExactJson([
        'error' => ['code' => 'archived_logs_permission_denied', 'message' => __('api.error_codes.forbidden')],
    ]);
});

// ─── auditoría ────────────────────────────────────────────────────────────────

it('audita la edición y el borrado a nombre de quien los hace, no de quien archivó', function () {
    grantLogsPermission('archived-logs.update');
    grantLogsPermission('archived-logs.delete');
    $audits = recordAudits();
    $id = makeArchivedLog($this->appId, 'quien-archivo');

    $this->patchJson("/api/v1/archived-logs/{$id}", ['description' => 'editado'])->assertOk();
    $this->deleteJson("/api/v1/archived-logs/{$id}")->assertNoContent();

    expect(array_column((array) $audits, 'user', 'action'))->toBe(['update.fields' => $this->userId, 'delete' => $this->userId]);
});

// ─── listado y edición: casos límite ──────────────────────────────────────────

it('el filtro «hasta» incluye el día elegido', function () {
    $this->travelTo('2026-12-20 15:00:00');
    makeArchivedLog($this->appId, $this->userId);

    $this->getJson('/api/v1/archived-logs?date_from=2026-12-20&date_to=2026-12-20')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/archived-logs?date_to=2026-12-19')->assertOk()->assertJsonCount(0, 'data');
});

it('devuelve el número de comentarios con cualquier orden', function (string $orden) {
    $id = makeArchivedLog($this->appId, $this->userId);
    DB::table('comments')->insert(array_fill(0, 2, [
        'commentable_type' => ArchivedLog::class, 'commentable_id' => $id, 'user_id' => $this->userId, 'content' => 'c',
    ]));

    $this->getJson("/api/v1/archived-logs?sort_by={$orden}")->assertOk()->assertJsonPath('data.0.comments_count', 2);
})->with(['archived_at', 'severity', 'application', 'original_created_at']);

it('rechaza con 422 los datos que la base de datos no admite', function (string $metodo, string $ruta, array $datos, string $campo) {
    grantLogsPermission('archived-logs.update');
    $id = makeArchivedLog($this->appId, $this->userId);

    $this->json($metodo, str_replace('{id}', (string) $id, "/api/v1/{$ruta}"), $datos)
        ->assertUnprocessable()->assertJsonValidationErrors($campo);
})->with([
    'url larga' => ['PATCH', 'archived-logs/{id}', ['url_tutorial' => 'https://a.es/'.str_repeat('x', 500)], 'url_tutorial'],
    'url como lista' => ['PATCH', 'archived-logs/{id}', ['url_tutorial' => ['x']], 'url_tutorial'],
    'gravedad anidada' => ['GET', 'archived-logs?severity[0][0]=x', [], 'severity.0'],
]);

it('guarda un cambio que como número sería el mismo', function () {
    grantLogsPermission('archived-logs.update');
    $id = makeArchivedLog($this->appId, $this->userId, ['description' => '1.10']);

    $this->patchJson("/api/v1/archived-logs/{$id}", ['description' => '1.1'])->assertOk();

    $this->assertDatabaseHas('archived_logs', ['id' => $id, 'description' => '1.1']);
});

it('editar o borrar un archivado que no existe publica una sola incidencia', function (string $metodo) {
    grantLogsPermission('archived-logs.update');
    grantLogsPermission('archived-logs.delete');
    $codigos = [];
    $this->mock(LogPublisher::class)->shouldReceive('publish')
        ->andReturnUsing(function (string $severity, string $message, ?string $errorCode) use (&$codigos): void {
            $codigos[] = $errorCode;
        });

    $this->json($metodo, '/api/v1/archived-logs/99999', ['description' => 'x'])->assertNotFound();

    expect($codigos)->toBe(['LAR-LOG-004']);
})->with(['PATCH', 'DELETE']);
