<?php

declare(strict_types=1);

namespace App\Dtos;

use App\Models\DeploymentRelease;

/**
 * Una versión de un servicio con su recorrido. Un commit de `main` y su etiqueta son la misma: manda la etiquetada y las
 * otras quedan en `aliases`.
 */
final readonly class DeploymentVersionDto
{
    /**
     * @param  list<string>  $aliases
     * @param  DeploymentStepDto|null  $dev  null si nadie informa de ese entorno
     */
    public function __construct(
        public DeploymentRelease $release,
        public array $aliases,
        public DeploymentStepDto $image,
        public DeploymentStepDto $registry,
        public ?DeploymentStepDto $dev,
        public ?DeploymentStepDto $prod,
    ) {}

    /** @return array<string, DeploymentStepDto|null> en el orden en que ocurren */
    public function steps(): array
    {
        return ['image' => $this->image, 'registry' => $this->registry, 'dev' => $this->dev, 'prod' => $this->prod];
    }
}
