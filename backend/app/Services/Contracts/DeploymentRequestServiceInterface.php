<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Enums\DeploymentAction;
use App\Models\DeploymentRequest;
use Illuminate\Support\Collection;

interface DeploymentRequestServiceInterface
{
    /**
     * Apunta un cambio de versión, si se puede hacer, para que lo recoja el agente del entorno.
     *
     * @param  string|null  $tag  la etiqueta que se le pondrá al subirla a producción, si aún no la tiene
     */
    public function request(string $service, string $environment, DeploymentAction $action, string $version, ?string $tag, string $userId): DeploymentRequest;

    /** Anula la que nadie ha recogido o avisa al agente de la que está en marcha. Queda quién lo pidió. */
    public function cancel(int $id, string $userId): DeploymentRequest;

    /** Con su registro. */
    public function find(int $id): DeploymentRequest;

    /** @return Collection<int, DeploymentRequest> las más recientes primero, sin su registro */
    public function recent(string $service, int $limit = 10): Collection;

    /** La siguiente petición de un entorno, que pasa a estar en marcha. */
    public function claim(string $environment): ?DeploymentRequest;

    /**
     * Lo que cuenta el agente de una petición suya que está en marcha.
     *
     * @param  array{status: string, message?: string|null, url?: string|null, log?: string|null}  $report
     */
    public function progress(string $environment, int $id, array $report): DeploymentRequest;
}
