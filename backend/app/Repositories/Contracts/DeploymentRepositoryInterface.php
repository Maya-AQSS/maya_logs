<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\DeploymentEvent;
use App\Models\DeploymentRelease;
use App\Models\DeploymentState;
use DateTimeInterface;
use Illuminate\Support\Collection;

interface DeploymentRepositoryInterface
{
    /** Estado guardado, bloqueado hasta el final de la transacción en curso. */
    public function stateForUpdate(string $service, string $environment): ?DeploymentState;

    /** @param  array<string, mixed>  $attributes */
    public function saveState(string $service, string $environment, array $attributes): DeploymentState;

    /**
     * Quita del panel los servicios de un entorno que su agente ya no informa. El historial se queda.
     *
     * @param  list<string>  $services
     */
    public function deleteStatesExcept(string $environment, array $services): void;

    /** @param  array<string, mixed>  $attributes */
    public function saveRelease(string $service, string $version, array $attributes): DeploymentRelease;

    public function lastEvent(string $service, string $environment): ?DeploymentEvent;

    /** @param  array<string, mixed>  $attributes */
    public function addEvent(array $attributes): DeploymentEvent;

    /** @return Collection<int, DeploymentState> */
    public function states(): Collection;

    /** @return Collection<string, DeploymentRelease> la última versión de cada servicio, por servicio */
    public function latestReleases(): Collection;

    /** @return Collection<int, DeploymentEvent> los más recientes primero */
    public function events(string $service, int $limit): Collection;

    /** Errores graves (critical y high) recibidos de una aplicación desde una fecha. */
    public function countSevereLogsSince(string $applicationSlug, DateTimeInterface $since): int;
}
