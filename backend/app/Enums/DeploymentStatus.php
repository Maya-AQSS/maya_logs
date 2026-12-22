<?php

declare(strict_types=1);

namespace App\Enums;

/** Estado de un paso del despliegue (imagen, registry, salud o el despliegue entero). */
enum DeploymentStatus: string
{
    case Ok = 'ok';
    case Running = 'running';
    /** Le toca después de lo que está en marcha. */
    case Waiting = 'waiting';
    case Failed = 'failed';
    case Unknown = 'unknown';

    /**
     * Estado de un servicio en un entorno a partir de lo que informa su agente.
     *
     * El último despliegue manda: si falló, se ve en rojo aunque la versión anterior siga respondiendo; mientras
     * está en marcha, que falten réplicas es lo normal.
     */
    public static function fromReport(
        self $deploy,
        self $health,
        ?string $runningVersion,
        int $replicasReady,
        int $replicasDesired,
    ): self {
        return match (true) {
            $deploy === self::Failed => self::Failed,
            $deploy === self::Running => self::Running,
            $health === self::Failed => self::Failed,
            $runningVersion === null => self::Unknown,
            $replicasDesired === 0 || $replicasReady < $replicasDesired => self::Failed,
            default => self::Ok,
        };
    }
}
