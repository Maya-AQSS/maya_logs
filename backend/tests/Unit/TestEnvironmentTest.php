<?php

declare(strict_types=1);

uses(Tests\TestCase::class);

it('la suite no puede hablar con un RabbitMQ de verdad', function () {
    expect(config('messaging.connection.host'))->toBe('127.0.0.1')
        ->and(config('messaging.connection.port'))->toBe(1);
});
