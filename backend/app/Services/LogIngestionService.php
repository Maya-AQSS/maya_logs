<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\LogNotStoredException;
use App\Repositories\Contracts\LogIngestionRepositoryInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Maya\Messaging\Exceptions\UnrecoverableIngestionException;

/**
 * Guarda los logs que llegan por RabbitMQ.
 *
 * Un log válido no se pierde nunca y uno mal formado no detiene a los demás: cada log se guarda
 * antes de confirmar su mensaje, y {@see LogPayload} ajusta lo que la base de datos rechazaría.
 */
class LogIngestionService
{
    private const FOREIGN_KEY_VIOLATION = '23503';

    /** Lo que se perdona a un reloj adelantado. Un log fechado más tarde taparía a los nuevos hasta su hora. */
    private const MAX_FUTURE_SECONDS = 300;

    /** @var array<string, int> */
    private array $slugToId = [];

    public function __construct(
        private readonly LogIngestionRepositoryInterface $repository,
    ) {}

    public function loadApplicationMap(): void
    {
        $this->setApplicationMap($this->repository->applicationSlugToIdMap());
    }

    public function setApplicationMap(array $map): void
    {
        $this->slugToId = $map;
    }

    /**
     * Ingests a single AMQP log payload.
     *
     * Contract for callers (ConsumeLogs):
     *   - Returns normally  → the log is stored; caller should ACK.
     *   - Throws {@see UnrecoverableIngestionException} → app empty or unknown; caller should
     *     drop (ACK) the message.
     *   - Throws {@see LogNotStoredException} → any other failure; the message must stay in
     *     RabbitMQ (retry or DLQ). It never carries the log contents.
     */
    public function ingest(array $payload): void
    {
        try {
            $this->store(LogPayload::fromArray($payload));
        } catch (UnrecoverableIngestionException|LogNotStoredException $e) {
            throw $e;
        } catch (QueryException $e) {
            throw LogNotStoredException::fromQuery($e);
        } catch (\Throwable $e) {
            throw LogNotStoredException::fromUnexpected($e);
        }
    }

    private function store(LogPayload $log): void
    {
        $applicationId = $this->resolveApplicationId($log->app);

        if ($log->adjusted !== []) {
            Log::warning('ConsumeLogs: log with malformed fields, storing it adjusted', [
                'app' => $log->app,
                'fields' => $log->adjusted,
            ]);
        }

        $row = [
            'application_id' => $applicationId,
            'severity' => $log->severity,
            'message' => $log->message,
            'file' => $log->file,
            'line' => $log->line,
            'metadata' => $this->encodeMetadata($log),
            'resolved' => false,
            'created_at' => $log->occurredAt !== null
                ? $this->parseTimestamp($log->occurredAt)
                : now(),
            'received_at' => now(),
        ];

        // El id del código de error se busca en cada log: desde la API se puede renombrar, mover de
        // aplicación o borrar. Si lo borran justo antes del INSERT, se vuelve a crear una vez.
        retry(
            2,
            fn () => $this->repository->insertLogs([[
                'error_code_id' => $log->errorCode !== null
                    ? $this->repository->errorCodeId($log->errorCode, $applicationId, $log->file, $log->line)
                    : null,
                ...$row,
            ]]),
            when: fn (\Throwable $e): bool => $e instanceof QueryException
                && (string) $e->getCode() === self::FOREIGN_KEY_VIOLATION,
        );
    }

    /**
     * Resolves the application slug to its database ID.
     *
     * An unknown slug reloads the map before giving up, so the logs of an application registered
     * after the worker started are accepted from the first one.
     *
     * @throws UnrecoverableIngestionException if the slug is empty or not registered.
     * @throws LogNotStoredException if there are no applications at all.
     * @throws QueryException if reloading the map fails.
     */
    private function resolveApplicationId(string $slug): int
    {
        if ($slug === '') {
            throw new UnrecoverableIngestionException('ConsumeLogs: dropping payload — empty app slug');
        }

        if (! array_key_exists($slug, $this->slugToId)) {
            $this->loadApplicationMap();
        }

        // Sin ninguna aplicación, lo que falla es la vista de maya_auth, no este log.
        if ($this->slugToId === []) {
            throw LogNotStoredException::because('ConsumeLogs: maya_auth returned no applications');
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

    private function encodeMetadata(LogPayload $log): ?string
    {
        if ($log->metadata === null) {
            return null;
        }

        $json = json_encode($log->metadata, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);

        if (json_last_error() !== JSON_ERROR_NONE) {
            Log::warning('ConsumeLogs: metadata could not be fully encoded', [
                'app' => $log->app,
                'error' => json_last_error_msg(),
            ]);
        }

        return $json === false ? null : $json;
    }

    private function parseTimestamp(string $value): Carbon
    {
        // strtotime() acepta también fechas relativas («next year»): se exige que empiece por el día.
        $unix = preg_match('/^\d{4}-\d{2}-\d{2}/', $value) === 1 ? strtotime($value) : false;

        if ($unix === false || $unix <= 0 || $unix > now()->getTimestamp() + self::MAX_FUTURE_SECONDS) {
            Log::warning('ConsumeLogs: malformed occurred_at, falling back to now()', ['value' => mb_substr($value, 0, 64)]);

            return now();
        }

        return Carbon::createFromTimestamp($unix);
    }
}
