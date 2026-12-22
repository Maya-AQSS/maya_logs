<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Dtos\DeploymentEnvironmentDto;
use App\Dtos\DeploymentServiceDto;
use App\Dtos\DeploymentVersionDto;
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
            'activity' => $this->highlight($dto->activity),
            'failure' => $this->highlight($dto->failure),
            'release' => $dto->release === null ? null : $this->release($dto->release),
            'environments' => [
                'dev' => $this->environment($dto->environments['dev'] ?? null),
                'prod' => $this->environment($dto->environments['prod'] ?? null),
            ],
        ];
    }

    /**
     * Un paso de una versión, sin el detalle de los suyos: para el estado del servicio en la lista.
     *
     * @param  array{version: DeploymentVersionDto, step: string}|null  $highlight
     * @return array<string, mixed>|null
     */
    private function highlight(?array $highlight): ?array
    {
        if ($highlight === null) {
            return null;
        }
        $step = $highlight['version']->steps()[$highlight['step']];

        return [
            'version' => $highlight['version']->release->version,
            'step' => $highlight['step'],
            'state' => $step->state->value,
            'elapsed_seconds' => $step->elapsedSeconds,
            'expected_seconds' => $step->expectedSeconds,
            'percent' => $step->percent,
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
            'commands' => $state->details['commands'] ?? null,
            'changes' => $state->changeMode()?->value,
            'reported_at' => $state->reported_at->toIso8601String(),
        ];
    }
}
