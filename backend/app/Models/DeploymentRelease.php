<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DeploymentStatus;
use Illuminate\Database\Eloquent\Model;

/** Una versión publicada de un servicio: su etiqueta, su imagen y si está en la registry interna. */
class DeploymentRelease extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'image_status' => DeploymentStatus::class,
            'registry_status' => DeploymentStatus::class,
            'released_at' => 'immutable_datetime',
            'reported_at' => 'immutable_datetime',
            'stages' => 'array',
        ];
    }
}
