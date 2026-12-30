<?php

declare(strict_types=1);

uses(Tests\TestCase::class);

it('la suite no usa los servicios de desarrollo', function () {
    expect(config('messaging.connection.host').':'.config('messaging.connection.port'))->toBe('127.0.0.1:1')
        ->and(config('database.redis.default.host').':'.config('database.redis.default.port'))->toBe('127.0.0.1:1')
        ->and(config('cache.default'))->toBe('array')
        ->and(config('queue.default'))->toBe('sync')
        // env() convierte 'null' en null; los dos significan «a ningún sitio».
        ->and(config('broadcasting.default'))->toBeIn([null, 'null'])
        ->and(config('logging.default'))->toBeIn([null, 'null']);
});
