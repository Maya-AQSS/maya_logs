<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Stringable;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Laravel tira lo que imprimen las tareas, y en producción sus avisos solo salen por ahí. Aquí va a un
 * fichero que se reescribe cada minuto y de él al registro del pod, también si la tarea acaba bien:
 * `queue:work` sale con 0 aunque un trabajo agote sus intentos. En segundo plano no funcionaría.
 *
 * El bloqueo caduca a los 5 minutos: por defecto dura un día, y si el proceso muere a mitad la tarea
 * dejaría de ejecutarse.
 */
$everyMinute = static function (string $command): void {
    $name = strtok($command, ' ');

    Schedule::command($command)
        ->everyMinute()
        ->withoutOverlapping(5)
        ->sendOutputTo(sys_get_temp_dir().'/maya-logs-'.str_replace(':', '-', $name).'.log')
        ->onSuccess(static function (Stringable $output): void {
            file_put_contents(config('logging.channels.stderr.handler_with.stream'), (string) $output, FILE_APPEND);
        })
        ->onFailure(static function (Stringable $output) use ($name): void {
            Log::error("Scheduled task failed: {$name}", ['output' => (string) $output->trim()->limit(4000)]);
        });
};

$everyMinute('notifications:evaluate-rules');

// Los avisos y la auditoría que RabbitMQ no aceptó esperan en la cola de Laravel, y en producción el
// worker solo consume logs.ingest: sin esto no se reintentarían nunca.
$everyMinute('queue:work --stop-when-empty --max-time=50');

// Lo que agota sus intentos espera en `failed_jobs` a que alguien lo repita con `queue:retry`. Se avisa
// cada día mientras quede algo: cuando falla, RabbitMQ suele estar caído y el aviso puede no llegar.
Schedule::call(static function (): void {
    $failed = app('queue.failer')->count();

    if ($failed > 0) {
        Log::error('Failed jobs waiting for review: php artisan queue:failed', ['count' => $failed]);
    }
})->name('failed-jobs:report')->dailyAt('07:00');
