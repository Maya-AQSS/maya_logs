<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DeploymentEventType;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;

/** Historial de despliegues: cambios de versión, fallos y recuperaciones. */
#[Guarded(['id'])]
#[WithoutTimestamps]
class DeploymentEvent extends Model
{
    protected function casts(): array
    {
        return [
            'type' => DeploymentEventType::class,
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
