<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\DeploymentRequest;
use DateTimeInterface;
use Illuminate\Support\Collection;

interface DeploymentRequestRepositoryInterface
{
    /** @param  array<string, mixed>  $attributes */
    public function create(array $attributes): DeploymentRequest;

    public function find(int $id): ?DeploymentRequest;

    /** Bloqueada hasta el final de la transacción en curso. */
    public function findForUpdate(int $id): ?DeploymentRequest;

    public function hasOpen(string $service, string $environment): bool;

    /** La más antigua sin recoger de un entorno, bloqueada hasta el final de la transacción en curso. */
    public function nextPendingForUpdate(string $environment): ?DeploymentRequest;

    /** @return Collection<int, DeploymentRequest> las más recientes primero, sin su registro */
    public function recent(string $service, int $limit): Collection;

    /** Da por fallidas las que nadie recogió desde una fecha y las que llevan sin noticias desde otra. */
    public function failAbandoned(DateTimeInterface $pendingSince, string $pendingMessage, DateTimeInterface $silentSince, string $silentMessage): void;
}
