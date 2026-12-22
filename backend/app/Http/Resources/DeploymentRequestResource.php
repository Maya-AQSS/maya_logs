<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\DeploymentRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Date;

/** @mixin DeploymentRequest */
class DeploymentRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'service' => $this->service,
            'environment' => $this->environment,
            'action' => $this->action->value,
            'version' => $this->version,
            'tag' => $this->tag,
            'from_version' => $this->from_version,
            'rehearsal' => $this->rehearsal,
            'status' => $this->status->value,
            'requested_by' => $this->requested_by_name,
            'message' => str_starts_with((string) $this->message, 'deployments.') ? __($this->message) : $this->message,
            'url' => $this->url,
            'cancel_requested' => $this->cancel_requested_at !== null,
            'created_at' => $this->created_at->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(),
            'elapsed_seconds' => (int) $this->created_at->diffInSeconds($this->finished_at ?? Date::now()),
            // Solo al pedir una: en la lista no se lee de la base de datos.
            'log' => $this->when(array_key_exists('log', $this->resource->getAttributes()), fn () => $this->log),
        ];
    }
}
