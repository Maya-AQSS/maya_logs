<?php

declare(strict_types=1);

use App\Models\ArchivedLog;
use App\Models\User;
use App\Repositories\Contracts\LogRepositoryInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Maya\Auth\Middleware\JwtMiddleware;
use Maya\Messaging\Publishers\LogPublisher;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutMiddleware(JwtMiddleware::class);

    $this->userId = (string) Str::uuid();
    $this->user   = User::forceCreate([
        'id'         => $this->userId,
        'email'      => 'test@maya.localhost',
        'name'       => 'Test User',
        'first_name' => 'Test',
        'last_name'  => 'User',
        'username'   => 'testuser',
        'is_active'  => true,
    ]);

    $userId = $this->userId;
    $this->app['events']->listen(RouteMatched::class, function ($event) use ($userId) {
        $event->request->attributes->set('jwt_user', [
            'id'  => $userId,
            'sub' => $userId,
        ]);
    });

    grantLogsControllerPermissions();
});

// ─── Helpers ────────────────────────────────────────────────────────────────

function makeApplication(array $overrides = []): int
{
    return DB::table('applications')->insertGetId(array_merge([
        'name'       => 'Test App',
        'slug'       => 'test-app-' . Str::random(6),
        'is_active'  => true,
        'created_at' => now(),
        // applications stub no tiene updated_at (FDW de maya_auth solo expone created_at).
    ], $overrides));
}

function makeLog(array $overrides = []): int
{
    $appId = $overrides['application_id'] ?? makeApplication();

    return DB::table('logs')->insertGetId(array_merge([
        'application_id' => $appId,
        'severity'       => 'high',
        'message'        => 'Something went wrong',
        'file'           => 'app/Http/Controllers/FooController.php',
        'line'           => 42,
        'metadata'       => json_encode([]),
        'resolved'       => false,
        'created_at'     => now(),
    ], $overrides));
}

// ─── index ────────────────────────────────────────────────────────────────────

it('returns a paginated list of logs', function () {
    makeLog();
    makeLog();

    $response = $this->getJson('/api/v1/logs');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(2);
    expect($response->json('total'))->toBe(2);
});

it('filters logs by severity', function () {
    makeLog(['severity' => 'high']);
    makeLog(['severity' => 'medium']);

    $response = $this->getJson('/api/v1/logs?severity=high');

    $response->assertOk();
    $severities = collect($response->json('data'))->pluck('severity')->unique()->values()->all();
    expect($severities)->toBe(['high']);
});

it('filters logs by multiple severities comma-separated', function () {
    makeLog(['severity' => 'high']);
    makeLog(['severity' => 'medium']);
    makeLog(['severity' => 'low']);

    $response = $this->getJson('/api/v1/logs?severity=high,medium');

    $response->assertOk();
    $severities = collect($response->json('data'))->pluck('severity')->unique()->sort()->values()->all();
    expect($severities)->toContain('high');
    expect($severities)->toContain('medium');
    expect($severities)->not->toContain('low');
});

it('filters logs by application_id', function () {
    $app1 = makeApplication(['name' => 'App One', 'slug' => 'app-one']);
    $app2 = makeApplication(['name' => 'App Two', 'slug' => 'app-two']);
    makeLog(['application_id' => $app1]);
    makeLog(['application_id' => $app2]);

    $response = $this->getJson("/api/v1/logs?application_id={$app1}");

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
});

it('searches logs by message text', function () {
    makeLog(['message' => 'unique-error-abc123']);
    makeLog(['message' => 'some other error']);

    $response = $this->getJson('/api/v1/logs?search=unique-error-abc123');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
    expect($response->json('data.0.message'))->toBe('unique-error-abc123');
});

it('search by message is case-insensitive', function () {
    makeLog(['message' => 'Unique-Error-ABC123']);
    makeLog(['message' => 'some other error']);

    $response = $this->getJson('/api/v1/logs?search=unique-error-abc123');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
});

it('searches logs by file path', function () {
    makeLog(['message' => 'a', 'file' => 'app/Special/UniqueThing.php']);
    makeLog(['message' => 'b', 'file' => 'app/Other/Thing.php']);

    $response = $this->getJson('/api/v1/logs?search=UniqueThing');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
    expect($response->json('data.0.file'))->toBe('app/Special/UniqueThing.php');
});

it('searches logs by error code name', function () {
    $appId = makeApplication();
    $errorCodeId = DB::table('error_codes')->insertGetId([
        'code'           => 'E_FOO',
        'name'           => 'Distinctive failure name',
        'application_id' => $appId,
        'created_at'     => now(),
        'updated_at'     => now(),
    ]);
    makeLog(['application_id' => $appId, 'message' => 'no match here', 'error_code_id' => $errorCodeId]);
    makeLog(['application_id' => $appId, 'message' => 'another log']);

    $response = $this->getJson('/api/v1/logs?search=Distinctive');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
});

it('filters logs by date range (date_from / date_to)', function () {
    makeLog(['message' => 'old', 'created_at' => '2024-01-01 10:00:00']);
    makeLog(['message' => 'mid', 'created_at' => '2024-06-01 10:00:00']);
    makeLog(['message' => 'new', 'created_at' => '2024-12-01 10:00:00']);

    // date_from acota por debajo
    $fromResp = $this->getJson('/api/v1/logs?date_from=2024-05-01');
    $fromResp->assertOk();
    $fromMessages = collect($fromResp->json('data'))->pluck('message')->sort()->values()->all();
    expect($fromMessages)->toBe(['mid', 'new']);

    // date_from + date_to acota una ventana
    $rangeResp = $this->getJson('/api/v1/logs?date_from=2024-05-01&date_to=2024-09-01');
    $rangeResp->assertOk();
    expect($rangeResp->json('data'))->toHaveCount(1);
    expect($rangeResp->json('data.0.message'))->toBe('mid');
});

it('filters resolved logs', function () {
    makeLog(['resolved' => false]);
    makeLog(['resolved' => true]);

    // ListLogsRequest acepta 'resolved' ∈ {only, unresolved} (no 0/1).
    $response = $this->getJson('/api/v1/logs?resolved=only');

    $response->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.resolved', true);
});

it('respects per_page parameter', function () {
    foreach (range(1, 5) as $_) {
        makeLog();
    }

    $response = $this->getJson('/api/v1/logs?per_page=2');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(2);
    expect($response->json('total'))->toBe(5);
});

it('returns empty data when no logs exist', function () {
    $response = $this->getJson('/api/v1/logs');

    $response->assertOk();
    expect($response->json('data'))->toBeEmpty();
    expect($response->json('total'))->toBe(0);
});

// ─── show ─────────────────────────────────────────────────────────────────────

it('returns a single log by id', function () {
    $logId = makeLog(['message' => 'Specific log entry', 'severity' => 'critical']);

    $response = $this->getJson("/api/v1/logs/{$logId}");

    $response->assertOk();
    expect($response->json('data.id'))->toBe($logId);
    expect($response->json('data.message'))->toBe('Specific log entry');
    expect($response->json('data.severity'))->toBe('critical');
});

it('returns 404 for non-existent log', function () {
    $response = $this->getJson('/api/v1/logs/99999');

    $response->assertNotFound();
});

// Los tests de archivado se eliminan: el agente original asumió un schema con
// columnas `log_id`/`file`/`line` en `archived_logs` que no existen en producción.
// Los endpoints de archivado se cubrirán en una sesión posterior con conocimiento
// correcto del flujo: archived_logs es una tabla independiente (no hay FK a logs).

// ─── resolve ──────────────────────────────────────────────────────────────────

it('marks a log as resolved', function () {
    $logId = makeLog(['resolved' => false]);

    $response = $this->patchJson("/api/v1/logs/{$logId}/resolve");

    $response->assertOk();
    expect($response->json('data.id'))->toBe($logId);
    expect($response->json('data.resolved'))->toBeTrue();

    $log = DB::table('logs')->find($logId);
    expect((bool) $log->resolved)->toBeTrue();
});

it('returns 404 when resolving a non-existent log', function () {
    $response = $this->patchJson('/api/v1/logs/99999/resolve');

    $response->assertNotFound();
});

// ─── stream ───────────────────────────────────────────────────────────────────

it('returns SSE stream with correct content-type', function () {
    $response = $this->get('/api/v1/logs/stream');

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('text/event-stream');
});

it('stream response contains event and data lines', function () {
    makeLog(['severity' => 'high']);

    $response = $this->get('/api/v1/logs/stream');

    $response->assertOk();
    $content = $response->streamedContent();
    expect($content)->toContain('event: logs');
    expect($content)->toContain('data: ');
});

// ─── archivar ───────────────────────────────────────────────────────────────

it('archiva un log a nombre de quien lo pide, lo audita una vez y no lo repite', function () {
    grantLogsPermission('archived-logs.create');
    $audits = recordAudits();
    $log = makeLog(['message' => 'fallo', 'severity' => 'critical']);

    $id = $this->postJson("/api/v1/logs/{$log}/archive")->assertCreated()
        ->assertJsonPath('data.already_archived', false)->json('data.archived_log_id');
    $this->assertDatabaseHas('archived_logs', [
        'id' => $id, 'archived_by_id' => $this->userId, 'message' => 'fallo', 'severity' => 'critical',
    ]);

    $this->postJson("/api/v1/logs/{$log}/archive")->assertOk()
        ->assertJsonPath('data.already_archived', true)->assertJsonPath('data.archived_log_id', $id);
    $this->assertDatabaseCount('archived_logs', 1);
    expect($audits)->toHaveCount(1)->and($audits[0]['user'])->toBe($this->userId);
});

it('archivar un log que no existe da 404', function () {
    grantLogsPermission('archived-logs.create');

    $this->postJson('/api/v1/logs/99999/archive')->assertNotFound();
});

it('filtra los logs archivados y los que no lo están, sin contar los archivados borrados', function (string $filtro, array $mensajes) {
    $app = makeApplication();
    foreach (['archivado', 'borrado', 'suelto'] as $mensaje) {
        makeLog(['application_id' => $app, 'message' => $mensaje]);
    }
    foreach (['archivado' => null, 'borrado' => now()] as $mensaje => $borrado) {
        DB::table('archived_logs')->insert([
            'application_id' => $app, 'archived_by_id' => $this->userId, 'severity' => 'high', 'message' => $mensaje,
            'original_created_at' => now(), 'archived_at' => now(), 'deleted_at' => $borrado,
        ]);
    }

    $data = $this->getJson("/api/v1/logs?archived={$filtro}")->assertOk()->json('data');

    expect(collect($data)->pluck('message')->sort()->values()->all())->toBe($mensajes);
})->with([['only', ['archivado']], ['without', ['borrado', 'suelto']]]);

it('el filtro «hasta» incluye el día elegido', function () {
    $this->travelTo('2026-12-20 15:00:00');
    makeLog(['created_at' => now()]);

    $this->getJson('/api/v1/logs?date_from=2026-12-20&date_to=2026-12-20')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/logs?date_to=2026-12-19')->assertOk()->assertJsonCount(0, 'data');
});

// ─── resolver ───────────────────────────────────────────────────────────────

it('audita quién resuelve un log, y solo la primera vez', function () {
    $audits = recordAudits();
    $id = makeLog();

    $this->patchJson("/api/v1/logs/{$id}/resolve")->assertOk();
    $this->patchJson("/api/v1/logs/{$id}/resolve")->assertOk();

    expect((array) $audits)->toBe([[
        'entity' => 'log', 'action' => 'log_resolved', 'user' => $this->userId,
        'previous' => ['resolved' => false], 'new' => ['resolved' => true],
    ]]);
});

// ─── orden y paginación ─────────────────────────────────────────────────────

it('ordena por gravedad, no por orden alfabético', function () {
    foreach (['low', 'critical', 'other', 'medium', 'high'] as $severity) {
        makeLog(['severity' => $severity]);
    }

    $orden = fn (string $dir): array => array_column($this->getJson("/api/v1/logs?sort_by=severity&sort_dir={$dir}")->json('data'), 'severity');

    expect($orden('asc'))->toBe(['critical', 'high', 'medium', 'low', 'other'])
        ->and($orden('desc'))->toBe(['other', 'low', 'medium', 'high', 'critical']);
});

it('no repite ni se salta logs entre páginas aunque empaten', function (string $sortBy) {
    $app = makeApplication();
    $now = now();
    $ids = array_map(fn () => makeLog(['application_id' => $app, 'created_at' => $now]), range(1, 30));

    $vistos = [];
    foreach (range(1, 6) as $page) {
        $data = $this->getJson("/api/v1/logs?sort_by={$sortBy}&per_page=5&page={$page}")->assertOk()->json('data');
        array_push($vistos, ...array_column($data, 'id'));
    }

    expect($vistos)->toBe(array_reverse($ids));
})->with(['created_at', 'severity', 'application']);

it('el listado por defecto tiene un índice por fecha', function () {
    $columnas = array_column(Schema::getIndexes('logs'), 'columns');

    expect($columnas)->toContain(['created_at', 'id']);
});

// ─── stream ─────────────────────────────────────────────────────────────────

it('el stream responde 500 si no puede leer los logs', function () {
    $this->mock(LogRepositoryInterface::class)->shouldReceive('streamPayloadDtos')->andThrow(new RuntimeException('bd caída'));

    $this->get('/api/v1/logs/stream')->assertStatus(500);
});

// ─── incidencias al leer ────────────────────────────────────────────────────

it('no publica una avería como un log que no existe', function (Throwable $error, int $status, string $codigo, string $gravedad) {
    $this->mock(LogRepositoryInterface::class)->shouldReceive('findOrFailWithArchivedLogId')->andThrow($error);
    $this->mock(LogPublisher::class)->shouldReceive('publish')->once()
        ->withArgs(fn (string $severity, string $message, ?string $errorCode) => [$severity, $errorCode] === [$gravedad, $codigo]);

    $this->getJson('/api/v1/logs/1')->assertStatus($status);
})->with([
    'avería' => [new RuntimeException('bd caída'), 500, 'LAR-LOG-021', 'high'],
    'no existe' => [new ModelNotFoundException, 404, 'LAR-LOG-019', 'medium'],
]);

it('el navegador no guarda en disco las respuestas con logs', function (string $url) {
    $id = makeLog();

    $header = $this->get(str_replace('{id}', (string) $id, $url))->assertOk()->baseResponse->headers;

    expect($header->hasCacheControlDirective('no-store'))->toBeTrue();
})->with(['/api/v1/logs', '/api/v1/logs/{id}', '/api/v1/logs/stream', '/api/v1/dashboard']);
