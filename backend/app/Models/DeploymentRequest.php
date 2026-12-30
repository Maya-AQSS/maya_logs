<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DeploymentAction;
use App\Enums\DeploymentRequestStatus;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;

/** Un cambio de versión pedido desde el panel. Quién lo pidió, y quién lo anuló, quedan siempre guardados. */
#[Guarded(['id'])]
class DeploymentRequest extends Model
{
    protected function casts(): array
    {
        return [
            'action' => DeploymentAction::class,
            'status' => DeploymentRequestStatus::class,
            'rehearsal' => 'boolean',
            'cancel_requested_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
        ];
    }
}
