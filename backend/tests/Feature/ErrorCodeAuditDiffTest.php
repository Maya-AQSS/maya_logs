<?php

declare(strict_types=1);

use App\Models\ErrorCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Maya\Messaging\Publishers\AuditPublisher;

uses(RefreshDatabase::class);

it('publica los dos valores del diff tal como están en la base de datos', function () {
    $errorCode = ErrorCode::withoutEvents(fn () => ErrorCode::forceCreate([
        'code' => 'E-1', 'name' => 'Un nombre', 'application_id' => 1,
    ]));
    $before = DB::table('error_codes')->value('updated_at');

    $diff = null;
    $this->mock(AuditPublisher::class, function ($mock) use (&$diff) {
        $mock->shouldReceive('publish')->once()->andReturnUsing(function (...$args) use (&$diff) {
            // Mockery entrega los argumentos con nombre por posición.
            $diff = ['previous' => $args[6], 'new' => $args[7]];
        });
    });

    $this->travel(1)->minutes();
    $errorCode->fresh()->update(['name' => 'Otro nombre']);

    expect($diff['previous']['updated_at'])->toBeString()->toBe($before)
        ->and($diff['new']['updated_at'])->toBeString()->not->toBe($before);
});
