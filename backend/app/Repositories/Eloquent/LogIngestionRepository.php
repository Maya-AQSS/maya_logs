<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Models\Application;
use App\Models\ErrorCode;
use App\Repositories\Contracts\LogIngestionRepositoryInterface;
use Illuminate\Support\Facades\DB;

class LogIngestionRepository implements LogIngestionRepositoryInterface
{
    public function applicationSlugToIdMap(): array
    {
        return Application::query()->pluck('id', 'slug')->all();
    }

    public function errorCodeId(string $code, int $applicationId, ?string $file, ?int $line): int
    {
        // firstOrCreate se apoya en el índice único (code, application_id): si otro worker lo crea a
        // la vez, devuelve el suyo.
        return ErrorCode::query()->firstOrCreate(
            [
                'code' => $code,
                'application_id' => $applicationId,
            ],
            [
                'name' => $code,
                'file' => $file,
                'line' => $line,
            ]
        )->id;
    }

    public function insertLogs(array $rows): void
    {
        if ($rows === []) {
            return;
        }

        // Bypasses the model's read-only guard (saving => false). Only the worker writes via this path.
        // Using raw DB::table insert is necessary here because Log model disables all write operations
        // to enforce read-only semantics. The worker is the only authorized path that can write logs.
        DB::table('logs')->insert($rows);
    }
}
