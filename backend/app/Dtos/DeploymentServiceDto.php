<?php

declare(strict_types=1);

namespace App\Dtos;

use App\Models\DeploymentRelease;

/** Un servicio en el panel: su última versión y lo que corre en cada entorno. */
final readonly class DeploymentServiceDto
{
    /**
     * @param  array<string, DeploymentEnvironmentDto>  $environments  por entorno (dev, prod)
     * @param  bool|null  $inSync  si los dos entornos corren la misma versión; null si falta alguno
     */
    public function __construct(
        public string $service,
        public string $name,
        public string $kind,
        public ?DeploymentRelease $release,
        public array $environments,
        public ?bool $inSync,
    ) {}
}
