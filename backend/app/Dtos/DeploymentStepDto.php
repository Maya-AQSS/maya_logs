<?php

declare(strict_types=1);

namespace App\Dtos;

use App\Enums\DeploymentStepState;
use Carbon\CarbonImmutable;

/** Un paso de una versión: la imagen, la registry o un entorno. */
final readonly class DeploymentStepDto
{
    /**
     * @param  bool  $current  es la versión que corre en ese entorno
     * @param  int|null  $elapsedSeconds  lo que tardó o, si está en marcha, lo que lleva
     * @param  int|null  $expectedSeconds  lo que tardó la última vez que fue bien; solo en marcha
     * @param  int|null  $percent  avance que ha medido el agente; si falta, sale de los dos anteriores
     * @param  list<array{name: string, status: string, seconds: int|null, expected_seconds: int|null}>  $steps
     */
    public function __construct(
        public DeploymentStepState $state,
        public bool $current = false,
        public ?CarbonImmutable $at = null,
        public ?string $url = null,
        public ?string $message = null,
        public ?int $elapsedSeconds = null,
        public ?int $expectedSeconds = null,
        public ?int $percent = null,
        public array $steps = [],
    ) {}
}
