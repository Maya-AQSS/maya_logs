<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Evaluate scheduled notification rules every minute. El bloqueo caduca a los 5 minutos: por defecto
// dura un día, y si el proceso muere a mitad las reglas dejarían de evaluarse.
Schedule::command('notifications:evaluate-rules')
    ->everyMinute()
    ->withoutOverlapping(5);

// Los avisos y la auditoría que RabbitMQ no aceptó esperan en la cola de Laravel, y en producción el
// worker solo consume logs.ingest: sin esto no se reintentarían nunca.
Schedule::command('queue:work --stop-when-empty --max-time=50')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->runInBackground();
