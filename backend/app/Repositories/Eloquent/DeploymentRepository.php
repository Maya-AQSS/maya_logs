<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Enums\DeploymentEventType;
use App\Models\Application;
use App\Models\DeploymentEvent;
use App\Models\DeploymentRelease;
use App\Models\DeploymentState;
use App\Models\Log;
use App\Repositories\Contracts\DeploymentRepositoryInterface;
use DateTimeInterface;
use Illuminate\Support\Collection;

class DeploymentRepository implements DeploymentRepositoryInterface
{
    public function stateForUpdate(string $service, string $environment): ?DeploymentState
    {
        return DeploymentState::query()
            ->where('service', $service)
            ->where('environment', $environment)
            ->lockForUpdate()
            ->first();
    }

    public function saveState(string $service, string $environment, array $attributes): DeploymentState
    {
        return DeploymentState::query()->updateOrCreate(
            ['service' => $service, 'environment' => $environment],
            $attributes,
        );
    }

    public function deleteStatesExcept(string $environment, array $services): void
    {
        DeploymentState::query()
            ->where('environment', $environment)
            ->whereNotIn('service', $services)
            ->delete();
    }

    public function saveReleases(array $releases): void
    {
        // upsert() no pasa por los casts del modelo ni admite dos veces la misma fila.
        $rows = collect($releases)
            ->keyBy(fn (array $release): string => $release['service'].' '.$release['version'])
            ->map(fn (array $release): array => (new DeploymentRelease($release))->getAttributes())
            ->values()
            ->all();

        DeploymentRelease::query()->upsert($rows, ['service', 'version']);
    }

    public function deleteReleasesExcept(string $service, array $versions): void
    {
        DeploymentRelease::query()
            ->where('service', $service)
            ->whereNotIn('version', $versions)
            ->delete();
    }

    public function lastEvent(string $service, string $environment): ?DeploymentEvent
    {
        return DeploymentEvent::query()
            ->where('service', $service)
            ->where('environment', $environment)
            ->latest('id')
            ->first();
    }

    public function addEvent(array $attributes): DeploymentEvent
    {
        return DeploymentEvent::query()->create($attributes);
    }

    public function states(): Collection
    {
        return DeploymentState::query()->orderBy('kind')->orderBy('name')->get();
    }

    public function releases(?string $service = null): Collection
    {
        // Las que no tienen fecha, al final.
        return DeploymentRelease::query()
            ->when($service, fn ($query) => $query->where('service', $service))
            ->get()
            ->sortByDesc(fn (DeploymentRelease $release): array => [
                $release->released_at?->getTimestamp() ?? 0,
                $release->id,
            ])
            ->values();
    }

    public function lastDeployments(?string $service = null): array
    {
        $last = [];
        DeploymentEvent::query()
            ->when($service, fn ($query) => $query->where('service', $service))
            ->where('type', DeploymentEventType::Deployed)
            ->whereNotNull('to_version')
            ->orderBy('occurred_at')
            ->get(['service', 'environment', 'to_version', 'occurred_at'])
            ->each(function (DeploymentEvent $event) use (&$last): void {
                $last[$event->service][$event->environment][$event->to_version] = $event->occurred_at;
            });

        return $last;
    }

    public function events(string $service, int $limit): Collection
    {
        return DeploymentEvent::query()
            ->where('service', $service)
            ->latest('occurred_at')
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    public function countSevereLogsSince(string $applicationSlug, DateTimeInterface $since): ?int
    {
        $applicationId = Application::query()->where('slug', $applicationSlug)->value('id');

        return $applicationId === null ? null : Log::query()
            ->where('application_id', $applicationId)
            ->whereIn('severity', ['critical', 'high'])
            ->where('created_at', '>=', $since)
            ->count();
    }
}
