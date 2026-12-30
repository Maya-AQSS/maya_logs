<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function scheduledTask(string $name): Event
{
    return collect(app(Schedule::class)->events())
        ->sole(fn (Event $e): bool => $e->description === $name || str_contains((string) $e->command, "'artisan' {$name}"));
}

it('las tareas de cada minuto existen, no se solapan y no dejan el bloqueo un día entero', function (string $name) {
    $task = scheduledTask($name);

    expect(array_keys(app(Kernel::class)->all()))->toContain($name)
        ->and($task->expression)->toBe('* * * * *')
        ->and($task->withoutOverlapping)->toBeTrue()
        ->and($task->expiresAt)->toBe(5)
        // En segundo plano su salida no se podría recoger.
        ->and($task->runInBackground)->toBeFalse();
})->with(['notifications:evaluate-rules', 'queue:work']);

it('lo que imprime una tarea llega al registro del pod', function (string $name, int $exitCode) {
    Log::spy();
    $podLog = tempnam(sys_get_temp_dir(), 'pod');
    config(['logging.channels.stderr.handler_with.stream' => $podLog]);
    $task = scheduledTask($name);
    file_put_contents($task->output, "un aviso\n");

    $task->finish($this->app, $exitCode);

    if ($exitCode === 0) {
        expect(file_get_contents($podLog))->toBe("un aviso\n");
        Log::shouldNotHaveReceived('error');
    } else {
        Log::shouldHaveReceived('error')->once()->with("Scheduled task failed: {$name}", ['output' => 'un aviso']);
    }
    unlink($task->output);
    unlink($podLog);
})->with(['notifications:evaluate-rules', 'queue:work'])->with(['si acaba bien' => 0, 'si falla' => 1]);

it('avisa cada día de los trabajos que agotaron sus intentos', function () {
    $report = scheduledTask('failed-jobs:report');
    expect($report->expression)->toBe('0 7 * * *');

    Log::spy();
    $report->run($this->app);
    Log::shouldNotHaveReceived('error');

    app('queue.failer')->log('redis', 'default', json_encode(['uuid' => (string) Str::uuid()]), new RuntimeException('sin RabbitMQ'));
    $report->run($this->app);
    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => $context === ['count' => 1]);
});
