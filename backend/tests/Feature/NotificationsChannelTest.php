<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

it('solo deja escuchar las notificaciones propias', function () {
    $channel = Broadcast::driver()->getChannels()->get('notifications.{userId}');
    $user = (new User)->forceFill(['id' => 'yo']);

    expect($channel($user, 'yo'))->toBeTrue()
        ->and($channel($user, 'otra-persona'))->toBeFalse();
});
