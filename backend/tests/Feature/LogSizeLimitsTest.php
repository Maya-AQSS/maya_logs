<?php

declare(strict_types=1);

use App\Models\ArchivedLog;
use App\Models\User;
use App\Services\LogPayload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maya\Auth\Middleware\JwtMiddleware;

uses(RefreshDatabase::class);

const LOG_LISTS = ['/api/v1/logs?per_page=100', '/api/v1/logs/stream', '/api/v1/archived-logs?per_page=100'];

beforeEach(function () {
    $this->withoutMiddleware(JwtMiddleware::class);
    $this->userId = (string) Str::uuid();
    User::forceCreate([
        'id' => $this->userId, 'email' => 'test@maya.localhost', 'name' => 'Test User', 'first_name' => 'Test',
        'last_name' => 'User', 'username' => 'testuser', 'is_active' => true,
    ]);
    app('events')->listen(RouteMatched::class, fn ($event) => $event->request->attributes->set('jwt_user', ['id' => $this->userId]));
    seedLogsLoginForTests();
    foreach (['logs.index', 'logs.show', 'archived-logs.index', 'archived-logs.show', 'archived-logs.create'] as $slug) {
        grantLogsPermission($slug);
    }

    DB::table('applications')->insert(['id' => 7, 'name' => 'App', 'slug' => 'app', 'is_active' => true, 'created_at' => now()]);
});

function nestedJson(int $levels): string
{
    return str_repeat('[', $levels).str_repeat(']', $levels);
}

/** Una lista de muchos elementos pequeños: lo que más ocupa ya decodificado. */
function branchedJson(int $bytes): string
{
    return '{"a":['.implode(',', array_fill(0, intdiv($bytes, 4), '[1]')).']}';
}

/** Guarda logs como los que quedaron antes de poner topes: sin pasar por la ingesta. */
function storeOldLogs(int $count, array $values = [], string $table = 'logs'): int
{
    $row = $values + ['application_id' => 7, 'severity' => 'high', 'message' => 'antiguo', 'metadata' => null];
    $row += $table === 'logs' ? ['created_at' => now()] : ['archived_by_id' => test()->userId, 'original_created_at' => now(), 'archived_at' => now()];

    foreach (range(1, $count) as $ignored) {
        $id = DB::table($table)->insertGetId($row);
    }

    return $id;
}

it('un log con metadatos muy anidados se guarda y no deja sin responder los listados ni el detalle', function (int $levels, mixed $expected) {
    $result = consumeLogMessages([
        ['app' => 'app', 'severity' => 'high', 'message' => 'anidado', 'metadata' => nestedJson($levels)],
        ['app' => 'app', 'severity' => 'high', 'message' => 'normal', 'metadata' => ['id' => 1]],
    ]);
    $id = DB::table('logs')->where('message', 'anidado')->value('id');

    expect($result)->toBe(['ack' => 2, 'requeue' => 0, 'dlq' => 0]);
    $this->getJson('/api/v1/logs')->assertOk()->assertJsonCount(2, 'data');
    expect($this->getJson("/api/v1/logs/{$id}")->assertOk()->json('data.metadata'))->toBe($expected);

    $archivedId = $this->postJson("/api/v1/logs/{$id}/archive")->assertCreated()->json('data.archived_log_id');
    $this->getJson('/api/v1/archived-logs')->assertOk()->assertJsonCount(1, 'data');
    expect($this->getJson("/api/v1/archived-logs/{$archivedId}")->assertOk()->json('data.metadata'))->toBe($expected);
})->with([
    'los que se admiten' => fn () => [31, json_decode(nestedJson(31), true)],
    'uno más' => fn () => [32, ['value' => nestedJson(32)]],
    'más de los que PHP puede escribir' => fn () => [510, ['value' => nestedJson(510)]],
    'más de los que PHP puede leer' => fn () => [600, ['value' => nestedJson(600)]],
]);

it('los niveles se cuentan igual si los metadatos llegan como JSON', function (int $levels, bool $fits) {
    $log = LogPayload::fromArray(['app' => 'app', 'message' => 'x', 'metadata' => json_decode(nestedJson($levels), true)]);

    expect($log->metadata)->toBe($fits ? json_decode(nestedJson($levels), true) : ['value' => nestedJson($levels)])
        ->and($log->adjusted)->toBe($fits ? [] : ['metadata']);
})->with([[31, true], [32, false], [510, false]]);

it('un mensaje o unos metadatos enormes se guardan recortados, y se avisa', function (string $field, mixed $value, callable $stored) {
    $log = LogPayload::fromArray(['app' => 'app', 'message' => 'x', $field => $value]);
    $text = $stored($log);

    expect($log->adjusted)->toBe([$field])
        ->and(strlen($text))->toBeLessThanOrEqual(65_536)->toBeGreaterThan(65_500)
        ->and($text)->toEndWith(' bytes]')
        ->and(mb_check_encoding($text, 'UTF-8'))->toBeTrue();
})->with([
    'mensaje' => ['message', str_repeat('ñ', 100_000), fn (LogPayload $log) => $log->message],
    'metadatos como texto' => fn () => ['metadata', branchedJson(300_000), fn (LogPayload $log) => $log->metadata['value']],
    'metadatos como JSON' => fn () => ['metadata', json_decode(branchedJson(300_000), true), fn (LogPayload $log) => $log->metadata['value']],
]);

it('lo que cabe se guarda entero', function () {
    $message = str_repeat('m', LogPayload::MAX_MESSAGE_BYTES);
    $metadata = ['trace' => str_repeat('t', 60_000)];
    consumeLogMessages([['app' => 'app', 'severity' => 'high', 'message' => $message, 'metadata' => $metadata]]);

    expect($this->getJson('/api/v1/logs')->json('data.0.message'))->toBe($message)
        ->and($this->getJson('/api/v1/logs/'.DB::table('logs')->value('id'))->json('data'))->toMatchArray(compact('message', 'metadata'));
});

it('los listados no llevan los metadatos y el detalle sí', function () {
    $id = storeOldLogs(1, ['metadata' => '{"id": 1}']);
    $archivedId = storeOldLogs(1, ['metadata' => '{"id": 1}'], 'archived_logs');

    expect($this->getJson('/api/v1/logs')->json('data.0'))->not->toHaveKey('metadata')
        ->and($this->getJson("/api/v1/logs/{$id}")->json('data.metadata'))->toBe(['id' => 1])
        ->and($this->getJson('/api/v1/archived-logs')->json('data.0'))->not->toHaveKeys(['metadata', 'metadata_formatted'])
        ->and($this->getJson("/api/v1/archived-logs/{$archivedId}")->json('data'))
        ->toMatchArray(['metadata' => ['id' => 1], 'metadata_formatted' => "{\n    \"id\": 1\n}"]);
});

it('una página de 100 logs con los metadatos que más ocupan cabe de sobra en memoria', function (string $table) {
    storeOldLogs(100, ['metadata' => branchedJson(256 * 1024)], $table);

    foreach (LOG_LISTS as $url) {
        $before = memory_get_usage();
        memory_reset_peak_usage();
        $this->getJson($url)->assertOk();
        expect((memory_get_peak_usage() - $before) / 1024 / 1024)->toBeLessThan(20);
    }
})->with(['logs', 'archived_logs']);

it('lee los logs guardados antes de poner topes', function (Closure $values, Closure $expected) {
    $id = storeOldLogs(1, $values());
    $archivedId = storeOldLogs(1, $values(), 'archived_logs');

    foreach ([...LOG_LISTS, "/api/v1/logs/{$id}", "/api/v1/archived-logs/{$archivedId}"] as $url) {
        $this->get($url)->assertOk();
    }
    expect($this->getJson("/api/v1/logs/{$id}")->json('data.metadata'))->toEqual($expected())
        ->and($this->getJson("/api/v1/archived-logs/{$archivedId}")->json('data.metadata'))->toEqual($expected());
})->with([
    'muy anidados' => [fn () => ['metadata' => nestedJson(511)], fn () => ['value' => nestedJson(511)]],
    'enormes' => [
        fn () => ['metadata' => '"'.str_repeat('a', 3_000_000).'"'],
        fn () => ['value' => LogPayload::clip('"'.str_repeat('a', 3_000_000).'"', LogPayload::MAX_METADATA_BYTES)],
    ],
    'un número suelto' => [fn () => ['metadata' => '7'], fn () => ['value' => 7]],
    'sin metadatos' => [fn () => ['metadata' => 'null'], fn () => null],
]);

it('un mensaje enorme guardado antes de poner topes sale recortado en los listados y entero en el detalle', function () {
    $message = str_repeat('m', 3_000_000);
    $id = storeOldLogs(1, compact('message'));

    expect(strlen($this->getJson('/api/v1/logs')->json('data.0.message')))->toBe(LogPayload::MAX_MESSAGE_BYTES)
        ->and($this->getJson("/api/v1/logs/{$id}")->json('data.message'))->toBe($message);
});

it('archivar un log copia los metadatos tal como están guardados', function () {
    $id = storeOldLogs(1, ['metadata' => '["'.str_repeat('a', 300_000).'"]']);

    $archivedId = $this->postJson("/api/v1/logs/{$id}/archive")->assertCreated()->json('data.archived_log_id');

    expect(ArchivedLog::query()->findOrFail($archivedId)->getRawOriginal('metadata'))
        ->toBe(DB::table('logs')->where('id', $id)->value('metadata'));
});
