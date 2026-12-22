<?php

declare(strict_types=1);

namespace App\Enums;

/** Qué se le pide a un entorno: una versión más nueva que la que corre o volver a una anterior. */
enum DeploymentAction: string
{
    case Deploy = 'deploy';
    case Rollback = 'rollback';

    /** Slug del permiso en maya_authorization. */
    public function permission(): string
    {
        return match ($this) {
            self::Deploy => 'deployments.promote',
            self::Rollback => 'deployments.rollback',
        };
    }
}
