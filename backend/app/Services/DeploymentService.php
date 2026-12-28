<?php

declare(strict_types=1);

namespace App\Services;

use App\Dtos\DeploymentEnvironmentDto;
use App\Dtos\DeploymentServiceDto;
use App\Dtos\DeploymentVersionDto;
use App\Enums\DeploymentEventType;
use App\Enums\DeploymentStatus;
use App\Enums\DeploymentStepState;
use App\Models\DeploymentState;
use App\Repositories\Contracts\DeploymentRepositoryInterface;
use App\Services\Contracts\DeploymentServiceInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DeploymentService implements DeploymentServiceInterface
{
    public function __construct(
        private DeploymentRepositoryInterface $deployments,
        private DeploymentVersions $versions,
    ) {}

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

            $releases = $report['releases'] ?? [];
            $this->deployments->saveReleases(array_map(fn (array $release): array => [
                'service' => $release['service'],
                'version' => $release['version'],
                'tag' => $release['tag'] ?? null,
                'commit' => $release['commit'] ?? null,
                'released_at' => $this->date($release['released_at'] ?? null),
                'image_status' => $release['image_status'] ?? DeploymentStatus::Unknown->value,
                'image_url' => $release['image_url'] ?? null,
                'registry_status' => $release['registry_status'] ?? DeploymentStatus::Unknown->value,
                'title' => $release['title'] ?? null,
                'next_version' => $release['next_version'] ?? null,
                // Una etapa vacía es una de la que no se sabe nada, igual que si no viniera.
                'stages' => array_filter($release['stages'] ?? []) ?: null,
                'modules' => $release['modules'] ?? null,
                'reported_at' => $now,
            ], $releases));
            foreach (collect($releases)->groupBy('service') as $service => $reported) {
                $this->deployments->deleteReleasesExcept((string) $service, $reported->pluck('version')->all());
            }
        });
    }

    public function overview(): array
    {
        $releases = $this->deployments->releases()->groupBy('service');
        $deployed = $this->deployments->lastDeployments();

        return $this->deployments->states()
            ->groupBy('service')
            ->map(function (Collection $rows, string $service) use ($releases, $deployed): DeploymentServiceDto {
                /** @var DeploymentState $first */
                $first = $rows->first();
                $states = $rows->keyBy('environment');
                $own = $releases->get($service, collect());
                $latest = $own->first();
                $versions = $this->versions->build($own, $states, $deployed[$service] ?? []);
                $environments = $states
                    ->map(fn (DeploymentState $state): DeploymentEnvironmentDto => $this->environment($state))
                    ->all();

                return new DeploymentServiceDto(
                    service: $service,
                    name: $first->name,
                    kind: $first->kind,
                    release: $latest,
                    environments: $environments,
                    inSync: $this->inSync($environments),
                    activity: $this->activity($versions),
                    failure: $this->failure($versions, $environments),
                );
            })
            ->values()
            ->all();
    }

    public function versions(string $service): array
    {
        return $this->versions->build(
            $this->deployments->releases($service),
            $this->deployments->states()->where('service', $service)->keyBy('environment'),
            $this->deployments->lastDeployments($service)[$service] ?? [],
        );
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
                'history' => $report['history'] ?? [],
                'rollout' => $report['rollout'] ?? null,
                'commands' => $report['commands'] ?? null,
                'changes' => $report['changes'] ?? null,
            ],
            'reported_at' => $now,
        ]);

        $this->recordEvents($previous, $state, $now);
    }

    /**
     * Un cambio de versión, un fallo o una recuperación dejan una línea en el historial. Los fallos se comparan con
     * el último evento, no con el estado anterior: así, fallo → en marcha → bien también cuenta como recuperación,
     * y un fallo que dura no se repite en cada informe.
     */
    private function recordEvents(?DeploymentState $previous, DeploymentState $state, CarbonImmutable $now): void
    {
        $last = $this->deployments->lastEvent($state->service, $state->environment);
        $lastWasFailure = $last?->type === DeploymentEventType::Failed;
        // Sin estado anterior puede ser nuevo o haber faltado en un informe: entonces manda el historial.
        $previousVersion = $previous === null ? $last?->to_version : $previous->running_version;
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
        $stale = $state->isStale();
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

    /**
     * El primer paso en marcha, de la versión más nueva a la más antigua; si solo hay alguno en espera, ese.
     *
     * @param  list<DeploymentVersionDto>  $versions
     * @return array{version: DeploymentVersionDto, step: string}|null
     */
    private function activity(array $versions): ?array
    {
        return $this->firstStep($versions, DeploymentStepState::Running)
            ?? $this->firstStep($versions, DeploymentStepState::Waiting);
    }

    /**
     * Lo que falló y sigue pendiente: la versión más nueva, si no pasó de su imagen o de la registry, o la que falló en
     * un entorno que aún está en rojo.
     *
     * @param  list<DeploymentVersionDto>  $versions
     * @param  array<string, DeploymentEnvironmentDto>  $environments
     * @return array{version: DeploymentVersionDto, step: string}|null
     */
    private function failure(array $versions, array $environments): ?array
    {
        foreach (['image', 'registry'] as $step) {
            if (($versions[0] ?? null)?->steps()[$step]->state === DeploymentStepState::Failed) {
                return ['version' => $versions[0], 'step' => $step];
            }
        }
        foreach ($environments as $name => $environment) {
            if ($environment->status !== DeploymentStatus::Failed) {
                continue;
            }
            foreach ($versions as $version) {
                if ($version->steps()[$name]?->state === DeploymentStepState::Failed) {
                    return ['version' => $version, 'step' => $name];
                }
            }
        }

        return null;
    }

    /**
     * @param  list<DeploymentVersionDto>  $versions
     * @return array{version: DeploymentVersionDto, step: string}|null
     */
    private function firstStep(array $versions, DeploymentStepState $state): ?array
    {
        foreach ($versions as $version) {
            foreach ($version->steps() as $name => $step) {
                if ($step?->state === $state) {
                    return ['version' => $version, 'step' => $name];
                }
            }
        }

        return null;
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
