<?php

declare(strict_types=1);

use App\Exceptions\LogNotStoredException;
use App\Repositories\Contracts\LogIngestionRepositoryInterface;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

it('el error al guardar un log no lleva su contenido', function () {
    Schema::drop('logs');

    expect(fn () => app(LogIngestionRepositoryInterface::class)->insertLogs([
        ['message' => 'alumna 00000000T', 'severity' => 'high'],
    ]))->toThrow(function (QueryException $e) {
        expect($e->getMessage())->toContain('logs')->not->toContain('00000000T');
    });
});

it('ningún aviso del consumidor cita la fila que PostgreSQL rechaza', function () {
    DB::table('applications')->insert(['name' => 'App', 'slug' => 'app', 'is_active' => true]);
    DB::statement("ALTER TABLE logs ADD CONSTRAINT logs_prueba_check CHECK (message NOT LIKE 'alumna%')");
    $avisos = [];
    Log::listen(function (MessageLogged $aviso) use (&$avisos): void {
        $avisos[] = $aviso->message.' '.json_encode($aviso->context, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    });

    $r = consumeLogMessages([['app' => 'app', 'severity' => 'high', 'message' => 'alumna 00000000T']]);

    expect($r['ack'])->toBe(0)
        ->and(implode("\n", $avisos))->toContain('logs_prueba_check')->not->toContain('00000000T');
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'Solo PostgreSQL cita la fila en el error.');

it('el error se puede reintentar y conserva el código, sin el dato', function (string $mensaje, string $codigo) {
    $pdo = new class($mensaje, $codigo) extends PDOException
    {
        public function __construct(string $mensaje, string $codigo)
        {
            parent::__construct($mensaje);
            $this->code = $codigo;
        }
    };

    $e = LogNotStoredException::fromQuery(new QueryException('pgsql', 'insert into logs values (?)', ['00000000T'], $pdo));

    expect($e)->toBeInstanceOf(QueryException::class)
        ->and($e->getCode())->toBe($codigo)
        ->and((string) $e)->toContain($codigo)->not->toContain('00000000T');
})->with([
    'la fila en DETAIL' => ["SQLSTATE[23514]: Check violation: 7 ERROR:  viola logs_check\nDETAIL:  Failing row contains (00000000T).", '23514'],
    'el valor en la primera línea' => ['SQLSTATE[22P02]: Invalid text representation: 7 ERROR:  invalid input syntax for type json: "00000000T"', '22P02'],
]);
