<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

interface LogIngestionRepositoryInterface
{
    /**
     * Application slug => id map (small, stable set; loaded at worker startup and reloaded
     * by LogIngestionService when an unknown slug arrives).
     *
     * @return array<string, int>
     */
    public function applicationSlugToIdMap(): array;

    /**
     * Id of the error code (code, application_id), creating it if missing. Safe under concurrent workers.
     */
    public function errorCodeId(string $code, int $applicationId, ?string $file, ?int $line): int;

    /**
     * Bulk insert log rows in a single statement.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function insertLogs(array $rows): void;
}
