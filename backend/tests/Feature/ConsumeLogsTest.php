<?php

declare(strict_types=1);

use App\Repositories\Contracts\LogIngestionRepositoryInterface;
use App\Repositories\Contracts\LogRepositoryInterface;
use App\Services\LogIngestionService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maya\Messaging\Exceptions\UnrecoverableIngestionException;
use Maya\Messaging\Support\AmqpConsumer;

uses(RefreshDatabase::class);

function makeIngestionService(array $slugToId = []): LogIngestionService
{
    $service = new LogIngestionService(app(LogIngestionRepositoryInterface::class));
    $service->setApplicationMap($slugToId);

    return $service;
}

// ingest() lanza UnrecoverableIngestionException para señalar "drop" — el
// ConsumeQueueCommand la captura (ACK/drop, sin requeue) y registra el warning.
it('drops payload with null app', function () {
    expect(fn () => makeIngestionService(['known' => 1])
        ->ingest(['app' => null, 'severity' => 'low', 'message' => 'test']))
        ->toThrow(UnrecoverableIngestionException::class);

    $this->assertDatabaseCount('logs', 0);
});

it('drops payload with empty app', function () {
    expect(fn () => makeIngestionService(['known' => 1])
        ->ingest(['app' => '', 'severity' => 'low', 'message' => 'test']))
        ->toThrow(UnrecoverableIngestionException::class);

    $this->assertDatabaseCount('logs', 0);
});

it('drops payload with unknown app', function () {
    DB::table('applications')->insert(['name' => 'Known', 'slug' => 'known', 'is_active' => true]);

    expect(fn () => makeIngestionService(['known' => 1])
        ->ingest(['app' => 'ghost-app', 'severity' => 'low', 'message' => 'test']))
        ->toThrow(UnrecoverableIngestionException::class);

    $this->assertDatabaseCount('logs', 0);
});

it('persists valid payload', function () {
    makeIngestionService(['my-app' => 7])
        ->ingest([
            'app'      => 'my-app',
            'severity' => 'critical',
            'message'  => 'Something broke',
        ]);

    $this->assertDatabaseHas('logs', [
        'application_id' => 7,
        'severity'       => 'critical',
        'message'        => 'Something broke',
        'resolved'       => 0,
        'error_code_id'  => null,
    ]);
});

it('persists occurred_at when valid', function () {
    $timestamp = '2026-04-15T10:30:00Z';

    makeIngestionService(['my-app' => 1])
        ->ingest([
            'app'         => 'my-app',
            'severity'    => 'low',
            'message'     => 'test',
            'occurred_at' => $timestamp,
        ]);

    $log = DB::table('logs')->first();
    $this->assertNotNull($log->created_at);
    $storedTs = Carbon::parse($log->created_at);
    $this->assertTrue(Carbon::parse($timestamp)->equalTo($storedTs));
});

it('auto-creates error code with code as name', function () {
    makeIngestionService(['my-app' => 3])
        ->ingest([
            'app'        => 'my-app',
            'severity'   => 'high',
            'message'    => 'Error',
            'error_code' => 'EC001',
            'file'       => 'src/Foo.php',
            'line'       => 42,
        ]);

    $this->assertDatabaseHas('error_codes', [
        'code'           => 'EC001',
        'application_id' => 3,
        'name'           => 'EC001',
        'file'           => 'src/Foo.php',
        'line'           => 42,
    ]);

    $ecId = DB::table('error_codes')->value('id');
    $this->assertDatabaseHas('logs', ['error_code_id' => $ecId]);
});

it('does not throw on duplicate error code', function () {
    $service = makeIngestionService(['my-app' => 5]);
    $payload = ['app' => 'my-app', 'severity' => 'low', 'message' => 'err', 'error_code' => 'DUP001'];

    $service->ingest($payload);
    $service->ingest($payload);

    $this->assertDatabaseCount('error_codes', 1);
    $this->assertDatabaseCount('logs', 2);
});

it('sets error_code_id to null when no code provided', function () {
    makeIngestionService(['my-app' => 2])
        ->ingest(['app' => 'my-app', 'severity' => 'low', 'message' => 'no code']);

    $this->assertDatabaseCount('error_codes', 0);
    $this->assertDatabaseHas('logs', ['error_code_id' => null]);
});

it('falls back to now without crashing on malformed timestamp', function () {
    Log::shouldReceive('warning')->once()->withArgs(fn (string $m, array $ctx = []) => isset($ctx['value']) && $ctx['value'] === 'not-a-date');

    makeIngestionService(['my-app' => 1])
        ->ingest([
            'app'         => 'my-app',
            'severity'    => 'low',
            'message'     => 'test',
            'occurred_at' => 'not-a-date',
        ]);

    $this->assertDatabaseCount('logs', 1);
});

it('stores metadata array as json', function () {
    makeIngestionService(['my-app' => 1])
        ->ingest([
            'app'      => 'my-app',
            'severity' => 'low',
            'message'  => 'test',
            'metadata' => ['key' => 'value', 'num' => 42],
        ]);

    $stored = DB::table('logs')->value('metadata');
    $this->assertJson($stored);
    $this->assertSame(['key' => 'value', 'num' => 42], json_decode($stored, true));
});

it('stores null metadata as null', function () {
    makeIngestionService(['my-app' => 1])
        ->ingest(['app' => 'my-app', 'severity' => 'low', 'message' => 'test']);

    $this->assertNull(DB::table('logs')->value('metadata'));
});

it('defaults severity to other when missing', function () {
    makeIngestionService(['my-app' => 1])
        ->ingest(['app' => 'my-app', 'message' => 'no severity']);

    $this->assertDatabaseHas('logs', ['severity' => 'other']);
});

it('drops payload when app has zero id', function () {
    expect(fn () => makeIngestionService(['zero-app' => 0])
        ->ingest(['app' => 'zero-app', 'severity' => 'low', 'message' => 'test']))
        ->toThrow(UnrecoverableIngestionException::class);

    $this->assertDatabaseCount('logs', 0);
});

it('drops payload when app has negative id', function () {
    expect(fn () => makeIngestionService(['neg-app' => -1])
        ->ingest(['app' => 'neg-app', 'severity' => 'low', 'message' => 'test']))
        ->toThrow(UnrecoverableIngestionException::class);

    $this->assertDatabaseCount('logs', 0);
});

it('reuses the error code of repeated logs', function () {
    $service = makeIngestionService(['my-app' => 1]);
    $payload = ['app' => 'my-app', 'severity' => 'low', 'message' => 'x', 'error_code' => 'REPEATED'];

    $service->ingest($payload);
    $service->ingest($payload);
    $service->ingest($payload);

    $this->assertDatabaseCount('error_codes', 1);
    $this->assertDatabaseCount('logs', 3);

    $ecId = DB::table('error_codes')->value('id');
    $this->assertSame(3, DB::table('logs')->where('error_code_id', $ecId)->count());
});

// ─── Un log válido no se pierde y uno mal formado no detiene a los demás ─────

/** Aplicación registrada con el slug `app`, como la ve el worker al arrancar. */
function registerApp(string $slug = 'app'): int
{
    return DB::table('applications')->insertGetId(['name' => $slug, 'slug' => $slug, 'is_active' => true]);
}

it('un log con un campo mal formado se guarda y se confirma', function (array $campo, array $guardado) {
    registerApp();

    $r = consumeLogMessages([['app' => 'app', 'severity' => 'low', 'message' => 'x', ...$campo]]);

    expect($r)->toBe(['ack' => 1, 'requeue' => 0, 'dlq' => 0]);
    $this->assertDatabaseHas('logs', $guardado);
})->with([
    'gravedad desconocida' => [['severity' => 'warning'], ['severity' => 'other']],
    'gravedad en mayúsculas' => [['severity' => 'HIGH'], ['severity' => 'high']],
    'fichero largo' => [['file' => str_repeat('d', 300).'/Foo.php'], ['file' => '…'.str_repeat('d', 246).'/Foo.php']],
    'línea fuera de rango' => [['line' => 3_000_000_000], ['line' => null]],
    'línea que no es un número' => [['line' => 'doce'], ['line' => null]],
    'código largo' => [['error_code' => str_repeat('c', 300)], ['message' => 'x']],
    'NUL en el mensaje' => [['message' => "antes\0después"], ['message' => 'antesdespués']],
    'mensaje como lista' => [['message' => ['a', 'ñ']], ['message' => '["a","ñ"]']],
    'código, fichero y fecha como lista' => [['error_code' => ['a'], 'file' => ['b'], 'occurred_at' => ['c']], ['file' => '["b"]']],
]);

it('los metadatos se guardan siempre como un objeto o una lista', function (mixed $metadata, mixed $guardado) {
    registerApp();

    $r = consumeLogMessages([['app' => 'app', 'severity' => 'low', 'message' => 'x', 'metadata' => $metadata]]);

    expect($r['ack'])->toBe(1)
        ->and(json_decode((string) DB::table('logs')->value('metadata'), true))->toBe($guardado);
})->with([
    'texto que no es JSON' => ['hola', ['value' => 'hola']],
    'texto con JSON' => ['{"a":1}', ['a' => 1]],
    'texto vacío' => ['', null],
    'número' => [5, ['value' => 5]],
    'NUL en claves y valores' => [["k\0" => ["a\0b"]], ['k' => ['ab']]],
]);

it('avisa de lo que no guarda tal como llegó', function (string $cuerpo, string $aviso) {
    registerApp();
    $avisos = [];
    Log::listen(function (MessageLogged $log) use (&$avisos): void {
        $avisos[] = $log->message.' '.json_encode($log->context);
    });

    expect(consumeLogMessages([$cuerpo])['ack'])->toBe(1)
        ->and($avisos)->toHaveCount(1)
        ->and($avisos[0])->toContain($aviso);
    $this->assertDatabaseCount('logs', 1);
})->with([
    'sin mensaje' => ['{"app":"app"}', '"fields":["message"]'],
    'línea que no es un número' => ['{"app":"app","message":"x","line":"doce"}', '"fields":["line"]'],
    'metadatos que JSON no admite' => ['{"app":"app","message":"x","metadata":{"alumno":7,"ratio":1e999}}', 'metadata could not be fully encoded'],
]);

it('occurred_at solo admite una fecha concreta y que haya pasado', function (string $valor) {
    $this->travelTo('2026-12-20 15:00:00');

    makeIngestionService(['my-app' => 1])
        ->ingest(['app' => 'my-app', 'severity' => 'low', 'message' => 'x', 'occurred_at' => $valor]);

    expect(Carbon::parse(DB::table('logs')->value('created_at'))->equalTo(now()))->toBeTrue();
})->with(['next year', '2099-01-01T00:00:00Z', '0000-00-00', '2026-12-20T15:05:01Z']);

it('conserva la fecha de un reloj algo adelantado y anota la de llegada', function () {
    $this->travelTo('2026-12-20 15:00:00');

    makeIngestionService(['my-app' => 1])
        ->ingest(['app' => 'my-app', 'severity' => 'low', 'message' => 'x', 'occurred_at' => '2026-12-20T15:05:00Z']);

    $log = DB::table('logs')->first();
    expect(Carbon::parse($log->created_at)->toDateTimeString())->toBe('2026-12-20 15:05:00')
        ->and(Carbon::parse($log->received_at)->toDateTimeString())->toBe('2026-12-20 15:00:00');
});

it('un log con fecha futura no tapa a los nuevos', function () {
    $this->travelTo('2026-12-20 15:00:00');
    $service = makeIngestionService(['my-app' => 1]);
    $service->ingest(['app' => 'my-app', 'message' => 'del futuro', 'occurred_at' => '2026-12-21T14:00:00Z']);
    $this->travel(1)->minutes();
    $service->ingest(['app' => 'my-app', 'message' => 'nuevo', 'occurred_at' => now()->toIso8601String()]);

    expect(app(LogRepositoryInterface::class)->latestForStream(1)->sole()->message)->toBe('nuevo');
});

it('guarda los logs de una aplicación recién dada de alta', function () {
    registerApp();

    $r = consumeLogMessages(
        [['app' => 'nueva', 'severity' => 'high', 'message' => 'primer error']],
        fn () => registerApp('nueva'),
    );

    expect($r['ack'])->toBe(1);
    $this->assertDatabaseHas('logs', ['message' => 'primer error']);
});

it('sin ninguna aplicación en maya_auth los logs siguen en la cola', function () {
    expect(consumeLogMessages([['app' => 'app', 'severity' => 'high', 'message' => 'x']])['ack'])->toBe(0);
});

it('los logs de un código borrado o renombrado no se pierden ni cambian de código', function (Closure $cambio) {
    registerApp();
    $log = ['app' => 'app', 'severity' => 'low', 'message' => 'x', 'error_code' => 'E1'];

    $r = consumeLogMessages([$log, [...$log, 'message' => 'y']], fn (int $i) => $i === 1 && $cambio());

    expect($r['ack'])->toBe(2);
    $codigo = DB::table('logs')->join('error_codes', 'error_codes.id', '=', 'logs.error_code_id')
        ->where('message', 'y')->whereColumn('error_codes.application_id', 'logs.application_id')->value('code');
    expect($codigo)->toBe('E1');
})->with([
    'borrado' => [fn () => DB::table('error_codes')->delete()],
    'renombrado' => [fn () => DB::table('error_codes')->update(['code' => 'E2'])],
    'movido a otra aplicación' => [fn () => DB::table('error_codes')->update(['application_id' => 99])],
]);

it('si borran el código justo antes de guardar, lo vuelve a crear una vez', function () {
    $borrado = new class('') extends PDOException
    {
        protected $code = '23503';
    };
    $repo = Mockery::mock(LogIngestionRepositoryInterface::class);
    $repo->shouldReceive('errorCodeId')->twice()->andReturn(1, 2);
    $repo->shouldReceive('insertLogs')->once()->withArgs(fn (array $rows) => $rows[0]['error_code_id'] === 1)
        ->andThrow(new QueryException('pgsql', 'insert', [], $borrado));
    $repo->shouldReceive('insertLogs')->once()->withArgs(fn (array $rows) => $rows[0]['error_code_id'] === 2);
    $service = new LogIngestionService($repo);
    $service->setApplicationMap(['app' => 1]);

    $service->ingest(['app' => 'app', 'message' => 'x', 'error_code' => 'E1']);
});

it('un fallo que no es de la base de datos tampoco confirma el mensaje', function () {
    registerApp();
    $real = app(LogIngestionRepositoryInterface::class);
    $repo = $this->mock(LogIngestionRepositoryInterface::class);
    $repo->shouldReceive('applicationSlugToIdMap')->andReturnUsing($real->applicationSlugToIdMap(...));
    $repo->shouldReceive('insertLogs')->andThrow(new RuntimeException("disco lleno\nDETAIL: alumna 00000000T"));
    $this->app->forgetInstance(LogIngestionService::class);
    $avisos = '';
    Log::listen(function (MessageLogged $log) use (&$avisos): void {
        $avisos .= $log->message.json_encode($log->context);
    });

    expect(consumeLogMessages([['app' => 'app', 'message' => 'x']])['ack'])->toBe(0)
        ->and($avisos)->toContain('disco lleno')->not->toContain('00000000T');
});

it('logs:consume lee de su cola', function () {
    $this->mock(AmqpConsumer::class)->shouldReceive('consume')->once()->withArgs(fn (string $cola) => $cola === 'logs.ingest');

    $this->artisan('logs:consume')->assertSuccessful();
});
