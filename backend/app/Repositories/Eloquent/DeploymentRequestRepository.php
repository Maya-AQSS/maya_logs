<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Enums\DeploymentRequestStatus;
use App\Models\DeploymentRequest;
use App\Repositories\Contracts\DeploymentRequestRepositoryInterface;
use DateTimeInterface;
use Illuminate\Support\Collection;

class DeploymentRequestRepository implements DeploymentRequestRepositoryInterface
{
    public function create(array $attributes): DeploymentRequest
    {
        return DeploymentRequest::query()->create($attributes);
    }

    public function find(int $id): ?DeploymentRequest
    {
        return DeploymentRequest::query()->find($id);
    }

    public function findForUpdate(int $id): ?DeploymentRequest
    {
        return DeploymentRequest::query()->lockForUpdate()->find($id);
    }

    public function hasOpen(string $service, string $environment): bool
    {
        return DeploymentRequest::query()
            ->where('service', $service)
            ->where('environment', $environment)
            ->whereIn('status', DeploymentRequestStatus::open())
            ->exists();
    }

    public function nextPendingForUpdate(string $environment): ?DeploymentRequest
    {
        return DeploymentRequest::query()
            ->where('environment', $environment)
            ->where('status', DeploymentRequestStatus::Pending)
            ->oldest('id')
            ->lockForUpdate()
            ->first();
    }

    public function recent(string $service, int $limit): Collection
    {
        return DeploymentRequest::query()
            ->select([
                'id', 'service', 'environment', 'action', 'version', 'from_version', 'rehearsal', 'status', 'requested_by',
                'requested_by_name', 'message', 'url', 'cancel_requested_at', 'started_at', 'finished_at', 'created_at',
            ])
            ->where('service', $service)
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    public function failAbandoned(DateTimeInterface $pendingSince, string $pendingMessage, DateTimeInterface $silentSince, string $silentMessage): void
    {
        $fail = fn (DeploymentRequestStatus $status, string $column, DateTimeInterface $since, string $message) => DeploymentRequest::query()
            ->where('status', $status)
            ->where($column, '<', $since)
            ->update(['status' => DeploymentRequestStatus::Failed, 'message' => $message, 'finished_at' => now()]);

        $fail(DeploymentRequestStatus::Pending, 'created_at', $pendingSince, $pendingMessage);
        $fail(DeploymentRequestStatus::Running, 'updated_at', $silentSince, $silentMessage);
    }
}
