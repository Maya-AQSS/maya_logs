<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DeploymentStatus;
use Illuminate\Database\Eloquent\Model;

/** Lo que corre de un servicio en un entorno, según el último informe de su agente. */
class DeploymentState extends Model
{
    protected $guarded = ['id'];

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
}
