<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\DeploymentEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DeploymentEvent */
class DeploymentEventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'environment' => $this->environment,
            'type' => $this->type->value,
            'from_version' => $this->from_version,
            'to_version' => $this->to_version,
            'url' => $this->url,
            'message' => $this->message,
            'occurred_at' => $this->occurred_at->toIso8601String(),
        ];
    }
}
