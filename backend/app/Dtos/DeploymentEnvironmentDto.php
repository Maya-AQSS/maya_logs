<?php

declare(strict_types=1);

namespace App\Dtos;

use App\Enums\DeploymentStatus;
use App\Models\DeploymentState;

final readonly class DeploymentEnvironmentDto
{
    /**
     * @param  DeploymentStatus  $status  el guardado, o `unknown` si el agente lleva demasiado sin informar
     * @param  bool  $drift  lo que corre no es la versión apuntada en IaC
     * @param  int|null  $errorsSinceDeploy  null si esta instancia no recibe los errores de ese entorno
     */
    public function __construct(
        public DeploymentState $state,
        public DeploymentStatus $status,
        public bool $stale,
        public bool $drift,
        public ?int $errorsSinceDeploy,
    ) {}
}
