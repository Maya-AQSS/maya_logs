<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\Contracts\LogIngestionRepositoryInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Maya\Messaging\Exceptions\UnrecoverableIngestionException;

class LogIngestionService
{
    protected array $slugToId = [];

    private array $errorCodeIdCache = [];

    private array $logBuffer = [];

    private const MAX_ERROR_CODE_CACHE = 10_000;

    // Option 1 (requested): persist each consumed message immediately.
    private const DEFAULT_BATCH_SIZE = 1;

    /**
     * C6: a slug that is not in the map reloads it (an application registered in maya_auth
     * after the worker started, e.g. `odoo`), at most once per this many seconds.
     */
    private const APPLICATION_MAP_RELOAD_SECONDS = 60;

    /** Unix time of the last (re)load of the application map; null = never loaded. */
    private ?int $applicationMapLoadedAt = null;

    public function __construct(
        private readonly LogIngestionRepositoryInterface $repository,
        private readonly int $batchSize = self::DEFAULT_BATCH_SIZE,
    ) {
        if ($batchSize < 1) {
            throw new \InvalidArgumentException("batchSize must be >= 1, got {$batchSize}");
        }
    }

    public function loadApplicationMap(): void
    {
        $this->setApplicationMap($this->repository->applicationSlugToIdMap());
    }

    public function setApplicationMap(array $map): void
    {
        $this->slugToId = $map;
        $this->applicationMapLoadedAt = Carbon::now()->getTimestamp();
    }

    /**
     * Ingests a single AMQP log payload into the buffer (and flushes if the batch is full).
     *
     * Contract for callers (ConsumeLogs):
     *   - Returns normally  → message has been accepted; caller should ACK.
     *   - Throws {@see UnrecoverableIngestionException} → payload is invalid / app unknown;
     *     caller should drop (ACK) to avoid blocking the queue.
     *   - Throws {@see QueryException} → infrastructure failure; caller should NACK so
     *     the broker retries.
     *   - Throws any other {@see \Throwable} → unexpected failure; caller decides, but
     *     dropping is safest to avoid queue blockage.
     */
    public function ingest(array $payload): void
    {
        $log = LogPayload::fromArray($payload);

        $applicationId = $this->resolveApplicationId($log->app);

        try {
            $errorCodeId = $this->resolveErrorCodeId(
                code: $log->errorCode,
                applicationId: $applicationId,
                file: $log->file,
                line: $log->line,
            );
        } catch (QueryException $e) {
            Log::error('ConsumeLogs: failed to resolve error code — infrastructure error', ['error' => $e->getMessage()]);
            throw $e;
        } catch (\Throwable $e) {
            Log::error('ConsumeLogs: failed to resolve error code — unexpected error', ['error' => $e->getMessage()]);
            throw $e;
        }

        $this->logBuffer[] = [
            'error_code_id' => $errorCodeId,
            'application_id' => $applicationId,
            'severity' => $log->severity,
            'message' => $log->message,
            'file' => $log->file,
            'line' => $log->line,
            'metadata' => is_array($log->metadata)
                ? (json_encode($log->metadata, JSON_UNESCAPED_UNICODE) ?: null)
                : $log->metadata,
            'resolved' => false,
            'created_at' => $log->occurredAt !== null
                ? $this->parseTimestamp($log->occurredAt)
                : now(),
        ];

        if (count($this->logBuffer) >= $this->batchSize) {
            $this->flush();
        }
    }

    /**
     * Write all buffered log rows in a single INSERT statement.
     * Call after the AMQP consume loop ends to drain any partial batch.
     */
    public function flush(): void
    {
        if (empty($this->logBuffer)) {
            return;
        }

        try {
            $this->repository->insertLogs($this->logBuffer);
        } catch (\Throwable $e) {
            Log::error('ConsumeLogs: failed to flush log batch', [
                'count' => count($this->logBuffer),
                // Solo la primera línea: en las siguientes PostgreSQL cita la fila (DETAIL).
                'error' => strtok($e->getMessage(), "\n"),
            ]);
            throw $e;
        } finally {
            $this->logBuffer = [];
        }
    }

    /**
     * Resolves the application slug to its database ID.
     *
     * An unknown slug reloads the map first (at most once per APPLICATION_MAP_RELOAD_SECONDS),
     * so applications registered after the worker started are accepted without a restart.
     *
     * @throws UnrecoverableIngestionException if the slug is empty or not registered.
     * @throws QueryException if reloading the map fails (infrastructure: the caller retries).
     */
    private function resolveApplicationId(string $slug): int
    {
        if ($slug === '') {
            throw new UnrecoverableIngestionException('ConsumeLogs: dropping payload — empty app slug');
        }

        if (! array_key_exists($slug, $this->slugToId) && $this->applicationMapIsStale()) {
            $this->loadApplicationMap();
            Log::info('ConsumeLogs: application map reloaded for an unknown slug', [
                'slug' => $slug,
                'applications' => count($this->slugToId),
            ]);
        }

        if (! array_key_exists($slug, $this->slugToId)) {
            throw new UnrecoverableIngestionException(
                "ConsumeLogs: dropping payload — app slug '{$slug}' not registered in maya_auth"
            );
        }

        $id = (int) $this->slugToId[$slug];

        if ($id <= 0) {
            throw new UnrecoverableIngestionException(
                "ConsumeLogs: dropping payload — resolved application_id is invalid for slug '{$slug}'"
            );
        }

        return $id;
    }

    private function applicationMapIsStale(): bool
    {
        return $this->applicationMapLoadedAt === null
            || Carbon::now()->getTimestamp() - $this->applicationMapLoadedAt >= self::APPLICATION_MAP_RELOAD_SECONDS;
    }

    private function resolveErrorCodeId(?string $code, int $applicationId, ?string $file, ?int $line): ?int
    {
        if ($code === null) {
            return null;
        }

        // Null byte separator avoids collisions between codes containing ':' and numeric appIds.
        $cacheKey = $code."\0".$applicationId;
        if (isset($this->errorCodeIdCache[$cacheKey])) {
            return $this->errorCodeIdCache[$cacheKey];
        }

        $this->repository->insertErrorCodeIfMissing($code, $applicationId, $file, $line);

        $id = $this->repository->findErrorCodeId($code, $applicationId);

        if ($id === null) {
            Log::error('ConsumeLogs: could not resolve id for error code', ['code' => $code, 'applicationId' => $applicationId]);

            return null;
        }

        // Full reset when threshold reached: O(1), no hot-entry bias from partial eviction.
        if (count($this->errorCodeIdCache) >= self::MAX_ERROR_CODE_CACHE) {
            $this->errorCodeIdCache = [];
        }

        $this->errorCodeIdCache[$cacheKey] = $id;

        return $id;
    }

    private function parseTimestamp(string $value): Carbon
    {
        // strtotime() guards against Carbon::parse()'s permissiveness with relative strings
        // ("next year", "tomorrow"). Reusing the result avoids parsing the string twice.
        $unix = strtotime($value);
        if ($unix === false) {
            Log::warning('ConsumeLogs: malformed occurred_at, falling back to now()', ['value' => $value]);

            return now();
        }

        return Carbon::createFromTimestamp($unix);
    }
}
