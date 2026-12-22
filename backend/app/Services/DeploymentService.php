<?php

declare(strict_types=1);

namespace App\Services;

use App\Dtos\DeploymentEnvironmentDto;
use App\Dtos\DeploymentServiceDto;
use App\Enums\DeploymentEventType;
use App\Enums\DeploymentStatus;
use App\Models\DeploymentState;
use App\Repositories\Contracts\DeploymentRepositoryInterface;
use App\Services\Contracts\DeploymentServiceInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DeploymentService implements DeploymentServiceInterface
{
    public function __construct(private DeploymentRepositoryInterface $deployments) {}

    public function record(string $environment, array $report): void
    {
        $now = CarbonImmutable::now();
        $services = $report['services'] ?? [];

        DB::transaction(function () use ($environment, $services, $report, $now): void {
            foreach ($services as $service) {
                $this->recordState($environment, $service, $now);
            }

            // El agente informa siempre de todos sus servicios: el que falta se ha retirado.
            if ($services !== []) {
                $this->deployments->deleteStatesExcept($environment, array_column($services, 'service'));
            }

            foreach ($report['releases'] ?? [] as $release) {
                $this->deployments->saveRelease($release['service'], $release['version'], [
                    'tag' => $release['tag'] ?? null,
                    'commit' => $release['commit'] ?? null,
                    'released_at' => $this->date($release['released_at'] ?? null),
                    'image_status' => $release['image_status'] ?? DeploymentStatus::Unknown->value,
                    'image_url' => $release['image_url'] ?? null,
                    'registry_status' => $release['registry_status'] ?? DeploymentStatus::Unknown->value,
                    'reported_at' => $now,
                ]);
            }
        });
    }

    public function overview(): array
    {
        $releases = $this->deployments->latestReleases();

        return $this->deployments->states()
            ->groupBy('service')
            ->map(function (Collection $rows, string $service) use ($releases): DeploymentServiceDto {
                /** @var DeploymentState $first */
                $first = $rows->first();
                $environments = $rows
                    ->keyBy('environment')
                    ->map(fn (DeploymentState $state): DeploymentEnvironmentDto => $this->environment($state))
                    ->all();

                return new DeploymentServiceDto(
                    service: $service,
                    name: $first->name,
                    kind: $first->kind,
                    release: $releases->get($service),
                    environments: $environments,
                    inSync: $this->inSync($environments),
                );
            })
            ->values()
            ->all();
    }

    public function history(string $service, int $limit = 50): Collection
    {
        return $this->deployments->events($service, $limit);
    }

    /** @param  array<string, mixed>  $report */
    private function recordState(string $environment, array $report, CarbonImmutable $now): void
    {
        $service = $report['service'];
        $previous = $this->deployments->stateForUpdate($service, $environment);

        $health = DeploymentStatus::from($report['health'] ?? DeploymentStatus::Unknown->value);
        $deploy = DeploymentStatus::from($report['deploy_status'] ?? DeploymentStatus::Unknown->value);

        $state = $this->deployments->saveState($service, $environment, [
            'name' => $report['name'] ?? $service,
            'kind' => $report['kind'],
            'running_version' => $report['running_version'] ?? null,
            'expected_version' => $report['expected_version'] ?? null,
            'status' => DeploymentStatus::fromReport(
                $deploy,
                $health,
                $report['running_version'] ?? null,
                (int) $report['replicas_ready'],
                (int) $report['replicas_desired'],
            ),
            'health' => $health,
            'deploy_status' => $deploy,
            'replicas_ready' => (int) $report['replicas_ready'],
            'replicas_desired' => (int) $report['replicas_desired'],
            'deployed_at' => $this->date($report['deployed_at'] ?? null),
            'deployed_by' => $report['deployed_by'] ?? null,
            'deploy_url' => $report['deploy_url'] ?? null,
            'message' => $report['message'] ?? null,
            'details' => [
                'components' => $report['components'] ?? [],
                'modules' => $report['modules'] ?? [],
            ],
            'reported_at' => $now,
        ]);

        $this->recordEvents($previous?->running_version, $state, $now);
    }

    /**
     * Un cambio de versión, un fallo o una recuperación dejan una línea en el historial. Los fallos se comparan con
     * el último evento, no con el estado anterior: así, fallo → en marcha → bien también cuenta como recuperación,
     * y un fallo que dura no se repite en cada informe.
     */
    private function recordEvents(?string $previousVersion, DeploymentState $state, CarbonImmutable $now): void
    {
        $lastWasFailure = $this->deployments
            ->lastEvent($state->service, $state->environment)?->type === DeploymentEventType::Failed;
        $versionChanged = $state->running_version !== null && $state->running_version !== $previousVersion;

        if ($versionChanged) {
            $this->addEvent($state, DeploymentEventType::Deployed, $previousVersion, $state->deployed_at ?? $now);
        }

        if ($state->status === DeploymentStatus::Failed && ($versionChanged || ! $lastWasFailure)) {
            $this->addEvent($state, DeploymentEventType::Failed, null, $now);
        }

        if ($state->status === DeploymentStatus::Ok && $lastWasFailure && ! $versionChanged) {
            $this->addEvent($state, DeploymentEventType::Recovered, null, $now);
        }
    }

    private function addEvent(
        DeploymentState $state,
        DeploymentEventType $type,
        ?string $fromVersion,
        CarbonImmutable $occurredAt,
    ): void {
        $this->deployments->addEvent([
            'service' => $state->service,
            'environment' => $state->environment,
            'type' => $type,
            'from_version' => $fromVersion,
            'to_version' => $state->running_version,
            'url' => $state->deploy_url,
            'message' => $type === DeploymentEventType::Failed ? $state->message : null,
            'occurred_at' => $occurredAt,
        ]);
    }

    private function environment(DeploymentState $state): DeploymentEnvironmentDto
    {
        $stale = $state->reported_at->addSeconds((int) config('deployments.stale_after_seconds'))->isPast();
        $countsErrors = $state->environment === config('deployments.environment') && $state->deployed_at !== null;

        return new DeploymentEnvironmentDto(
            state: $state,
            status: $stale ? DeploymentStatus::Unknown : $state->status,
            stale: $stale,
            drift: $state->expected_version !== null
                && $state->running_version !== null
                && $state->expected_version !== $state->running_version,
            errorsSinceDeploy: $countsErrors
                ? $this->deployments->countSevereLogsSince($state->service, $state->deployed_at)
                : null,
        );
    }

    /** @param  array<string, DeploymentEnvironmentDto>  $environments */
    private function inSync(array $environments): ?bool
    {
        $dev = ($environments['dev'] ?? null)?->state->running_version;
        $prod = ($environments['prod'] ?? null)?->state->running_version;

        return $dev === null || $prod === null ? null : $dev === $prod;
    }

    private function date(?string $value): ?CarbonImmutable
    {
        // En la zona de la app: Eloquent guarda la hora sin su desfase.
        return $value === null ? null : CarbonImmutable::parse($value)->setTimezone(config('app.timezone'));
    }
}
