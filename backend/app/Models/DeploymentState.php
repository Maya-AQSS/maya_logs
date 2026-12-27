<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DeploymentChangeMode;
use App\Enums\DeploymentStatus;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;

/** Lo que corre de un servicio en un entorno, según el último informe de su agente. */
#[Guarded(['id'])]
class DeploymentState extends Model
{
    protected function casts(): array
    {
        return [
            'status' => DeploymentStatus::class,
            'health' => DeploymentStatus::class,
            'deploy_status' => DeploymentStatus::class,
            'replicas_ready' => 'integer',
            'replicas_desired' => 'integer',
            'deployed_at' => 'immutable_datetime',
            'reported_at' => 'immutable_datetime',
            'details' => 'array',
        ];
    }

    /** El agente lleva demasiado sin informar: lo que hay aquí es lo último que se supo. */
    public function isStale(): bool
    {
        return $this->reported_at->addSeconds((int) config('deployments.stale_after_seconds'))->isPast();
    }

    /**
     * Si se le pueden pedir cambios al agente, y si los hace o solo los ensaya. Los de producción solo se hacen de
     * verdad desde el panel de producción, diga lo que diga el agente.
     */
    public function changeMode(): ?DeploymentChangeMode
    {
        $mode = DeploymentChangeMode::tryFrom($this->details['changes'] ?? '');
        if ($mode === null || $this->isStale()) {
            return null;
        }

        return $this->environment === 'prod' && config('deployments.environment') !== 'prod'
            ? DeploymentChangeMode::Rehearsal
            : $mode;
    }
}
