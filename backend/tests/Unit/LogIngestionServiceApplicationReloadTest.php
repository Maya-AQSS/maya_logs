<?php

declare(strict_types=1);

use App\Repositories\Contracts\LogIngestionRepositoryInterface;
use App\Services\LogIngestionService;
use Maya\Messaging\Exceptions\UnrecoverableIngestionException;
use Tests\TestCase;

uses(TestCase::class);

/**
 * C6 (plan de plataforma): el worker carga la lista de aplicaciones al arrancar
 * (ConsumeLogs::handle). Una aplicación dada de alta después (p. ej. `odoo`) se reconoce sin
 * reiniciar el worker: al llegar un slug desconocido se recarga la lista antes de descartarlo.
 */
function fakeIngestionRepository(array $map): LogIngestionRepositoryInterface
{
    return new class($map) implements LogIngestionRepositoryInterface
    {
        public int $mapLoads = 0;

        /** @var list<array<string, mixed>> */
        public array $rows = [];

        public function __construct(public array $map) {}

        public function applicationSlugToIdMap(): array
        {
            $this->mapLoads++;

            return $this->map;
        }

        public function errorCodeId(string $code, int $applicationId, ?string $file, ?int $line): int
        {
            return 1;
        }

        public function insertLogs(array $rows): void
        {
            array_push($this->rows, ...$rows);
        }
    };
}

function odooLog(): array
{
    return ['app' => 'odoo', 'severity' => 'high', 'message' => 'Fallo en Odoo'];
}

beforeEach(function () {
    $this->repo = fakeIngestionRepository(['maya-logs' => 4]);
    $this->service = new LogIngestionService($this->repo);
    $this->service->loadApplicationMap();
});

it('recarga la lista al llegar un slug desconocido y acepta el log', function () {
    $this->repo->map['odoo'] = 6;

    $this->service->ingest(odooLog());

    expect($this->repo->mapLoads)->toBe(2)
        ->and($this->repo->rows)->toHaveCount(1)
        ->and($this->repo->rows[0]['application_id'])->toBe(6);
});

it('acepta la aplicación aunque la lista se acabe de recargar por otro slug', function () {
    expect(fn () => $this->service->ingest(['app' => 'ghost', 'severity' => 'low', 'message' => 'x']))
        ->toThrow(UnrecoverableIngestionException::class);

    $this->repo->map['odoo'] = 6;
    $this->service->ingest(odooLog());

    expect($this->repo->rows)->toHaveCount(1);
});

it('no recarga por los slugs conocidos', function () {
    $this->service->ingest(['app' => 'maya-logs', 'severity' => 'low', 'message' => 'x']);

    expect($this->repo->mapLoads)->toBe(1);
});

it('un slug vacío se descarta sin recargar', function () {
    expect(fn () => $this->service->ingest(['app' => '', 'severity' => 'low', 'message' => 'x']))
        ->toThrow(UnrecoverableIngestionException::class);
    expect($this->repo->mapLoads)->toBe(1);
});
