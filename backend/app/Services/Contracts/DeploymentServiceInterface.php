<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Dtos\DeploymentServiceDto;
use App\Models\DeploymentEvent;
use Illuminate\Support\Collection;

interface DeploymentServiceInterface
{
    /**
     * Guarda el informe de un agente. El entorno sale de su clave, no del informe.
     *
     * @param  array{services?: list<array<string, mixed>>, releases?: list<array<string, mixed>>}  $report
     */
    public function record(string $environment, array $report): void;

    /** @return list<DeploymentServiceDto> */
    public function overview(): array;

    /** @return Collection<int, DeploymentEvent> */
    public function history(string $service, int $limit = 50): Collection;
}
