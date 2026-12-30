<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\DeploymentEvent;
use App\Models\DeploymentRelease;
use App\Models\DeploymentState;
use Carbon\CarbonImmutable;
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

    /**
     * Crea o actualiza, por servicio y versión.
     *
     * @param  list<array<string, mixed>>  $releases
     */
    public function saveReleases(array $releases): void;

    /**
     * Quita las versiones de un servicio que el agente ya no ve: se han borrado de la registry. El historial se queda.
     *
     * @param  list<string>  $versions
     */
    public function deleteReleasesExcept(string $service, array $versions): void;

    public function lastEvent(string $service, string $environment): ?DeploymentEvent;

    /** @param  array<string, mixed>  $attributes */
    public function addEvent(array $attributes): DeploymentEvent;

    /** @return Collection<int, DeploymentState> */
    public function states(): Collection;

    /** @return Collection<int, DeploymentRelease> de todos los servicios o de uno, la más nueva primero */
    public function releases(?string $service = null): Collection;

    /**
     * La última vez que se puso cada versión, según el historial.
     *
     * @return array<string, array<string, array<string, CarbonImmutable>>> por servicio, entorno y versión
     */
    public function lastDeployments(?string $service = null): array;

    /** @return Collection<int, DeploymentEvent> los más recientes primero */
    public function events(string $service, int $limit): Collection;

    /** Errores graves (critical y high) recibidos de una aplicación desde una fecha. Null si no está registrada. */
    public function countSevereLogsSince(string $applicationSlug, DateTimeInterface $since): ?int;
}
