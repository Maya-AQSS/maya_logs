<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Enums\DeploymentEventType;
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

    public function saveRelease(string $service, string $version, array $attributes): DeploymentRelease
    {
        return DeploymentRelease::query()->updateOrCreate(
            ['service' => $service, 'version' => $version],
            $attributes,
        );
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

    public function countSevereLogsSince(string $applicationSlug, DateTimeInterface $since): int
    {
        return Log::query()
            ->whereIn('severity', ['critical', 'high'])
            ->where('created_at', '>=', $since)
            ->whereHas('application', fn ($query) => $query->where('slug', $applicationSlug))
            ->count();
    }
}
