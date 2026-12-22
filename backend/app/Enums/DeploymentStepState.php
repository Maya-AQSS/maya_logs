<?php

declare(strict_types=1);

namespace App\Enums;

/** Por dónde va una versión en uno de sus pasos (imagen, registry, desarrollo o producción). */
enum DeploymentStepState: string
{
    case Ok = 'ok';
    case Running = 'running';
    case Waiting = 'waiting';
    case Failed = 'failed';
    /** Corrió en ese entorno y ahora corre otra. */
    case Past = 'past';
    /** No ha llegado a este paso, o no se sabe. */
    case None = 'none';

    public static function fromStatus(DeploymentStatus $status): self
    {
        return $status === DeploymentStatus::Unknown ? self::None : self::from($status->value);
    }

    public function inProgress(): bool
    {
        return $this === self::Running || $this === self::Waiting;
    }
}
