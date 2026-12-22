<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Dtos\DeploymentEnvironmentDto;
use App\Dtos\DeploymentServiceDto;
use App\Models\DeploymentRelease;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DeploymentServiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var DeploymentServiceDto $dto */
        $dto = $this->resource;

        return [
            'service' => $dto->service,
            'name' => $dto->name,
            'kind' => $dto->kind,
            'in_sync' => $dto->inSync,
            'release' => $dto->release === null ? null : $this->release($dto->release),
            'environments' => [
                'dev' => $this->environment($dto->environments['dev'] ?? null),
                'prod' => $this->environment($dto->environments['prod'] ?? null),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function release(DeploymentRelease $release): array
    {
        return [
            'version' => $release->version,
            'tag' => $release->tag,
            'commit' => $release->commit,
            'released_at' => $release->released_at?->toIso8601String(),
            'image_status' => $release->image_status->value,
            'image_url' => $release->image_url,
            'registry_status' => $release->registry_status->value,
        ];
    }

    /** @return array<string, mixed>|null */
    private function environment(?DeploymentEnvironmentDto $dto): ?array
    {
        if ($dto === null) {
            return null;
        }

        $state = $dto->state;

        return [
            'status' => $dto->status->value,
            'stale' => $dto->stale,
            'drift' => $dto->drift,
            'running_version' => $state->running_version,
            'expected_version' => $state->expected_version,
            'health' => $state->health->value,
            'deploy_status' => $state->deploy_status->value,
            'replicas_ready' => $state->replicas_ready,
            'replicas_desired' => $state->replicas_desired,
            'deployed_at' => $state->deployed_at?->toIso8601String(),
            'deployed_by' => $state->deployed_by,
            'deploy_url' => $state->deploy_url,
            'message' => $state->message,
            'errors_since_deploy' => $dto->errorsSinceDeploy,
            'components' => $state->details['components'] ?? [],
            'modules' => $state->details['modules'] ?? [],
            'reported_at' => $state->reported_at->toIso8601String(),
        ];
    }
}
