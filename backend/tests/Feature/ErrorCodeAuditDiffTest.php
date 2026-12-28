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

it('audita el alta y el borrado con sus comentarios a nombre de quien los hace', function () {
    $actor = 'persona-que-no-esta-en-users';
    request()->attributes->set('jwt_user', ['id' => $actor]);
    $audits = recordAudits();

    $errorCode = ErrorCode::create(['code' => 'E-1', 'name' => 'Un nombre', 'application_id' => 1]);
    foreach (['uno', 'dos'] as $content) {
        DB::table('comments')->insert(['commentable_type' => ErrorCode::class, 'commentable_id' => $errorCode->id, 'user_id' => 'autora', 'content' => $content]);
    }
    $errorCode->delete();

    $this->assertDatabaseCount('comments', 0);
    expect(array_map(fn (array $a) => [$a['entity'], $a['action'], $a['user'], $a['previous']['content'] ?? null], (array) $audits))->toBe([
        ['error_code', 'created', $actor, null],
        ['comment', 'deleted', $actor, 'uno'],
        ['comment', 'deleted', $actor, 'dos'],
        ['error_code', 'deleted', $actor, null],
    ]);
});

it('el alta de un código desde el worker queda a nombre del sistema', function () {
    $audits = recordAudits();

    ErrorCode::create(['code' => 'E-1', 'name' => 'E-1', 'application_id' => 1]);

    expect($audits[0]['user'])->toBe('system');
});
