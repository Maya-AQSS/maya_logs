<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Dtos\DeploymentStepDto;
use App\Dtos\DeploymentVersionDto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DeploymentVersionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var DeploymentVersionDto $dto */
        $dto = $this->resource;
        $release = $dto->release;

        return [
            'version' => $release->version,
            'aliases' => $dto->aliases,
            'tag' => $release->tag,
            'next_version' => $release->tag === null ? $release->next_version : null,
            'modules' => $release->modules,
            'commit' => $release->commit,
            'title' => $release->title,
            'released_at' => $release->released_at?->toIso8601String(),
            'steps' => array_map(self::step(...), $dto->steps()),
        ];
    }

    /** @return array<string, mixed>|null */
    public static function step(?DeploymentStepDto $step): ?array
    {
        return $step === null ? null : [
            'state' => $step->state->value,
            'current' => $step->current,
            'at' => $step->at?->toIso8601String(),
            'url' => $step->url,
            'message' => $step->message,
            'elapsed_seconds' => $step->elapsedSeconds,
            'expected_seconds' => $step->expectedSeconds,
            'percent' => $step->percent,
            'steps' => $step->steps,
        ];
    }
}
