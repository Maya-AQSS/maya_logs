<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DeploymentEventType;
use Illuminate\Database\Eloquent\Model;

/** Historial de despliegues: cambios de versión, fallos y recuperaciones. */
class DeploymentEvent extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'type' => DeploymentEventType::class,
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
