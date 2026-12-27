<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maya\Auth\Middleware\JwtMiddleware;

uses(RefreshDatabase::class);

/*
 * El almacén `array` de la suite no serializa y oculta los objetos que en Redis vuelven como
 * __PHP_Incomplete_Class (`serializable_classes` a false en config/cache.php). Aquí sí serializa.
 */
beforeEach(function () {
    config(['cache.default' => 'array', 'cache.stores.array.serialize' => true]);
    Cache::forgetDriver('array');

    $this->withoutMiddleware(JwtMiddleware::class);

    $this->userId = (string) Str::uuid();
    User::forceCreate([
        'id' => $this->userId, 'email' => 'cache@maya.localhost', 'name' => 'Cache Test', 'first_name' => 'Cache',
        'last_name' => 'Test', 'username' => 'cachetest', 'is_active' => true,
    ]);
    $userId = $this->userId;
    $this->app['events']->listen(RouteMatched::class, function ($event) use ($userId) {
        $event->request->attributes->set('jwt_user', ['id' => $userId, 'sub' => $userId]);
    });
    grantLogsControllerPermissions();

    $appId = DB::table('applications')->insertGetId(['name' => 'Maya DMS', 'slug' => 'maya-dms', 'is_active' => true]);
    DB::table('logs')->insert([
        'application_id' => $appId, 'severity' => 'high', 'message' => 'fallo', 'resolved' => false, 'created_at' => now(),
    ]);
});

it('no admite objetos en la caché', function () {
    Cache::put('objeto', collect([1]), 60);

    expect(config('cache.serializable_classes'))->toBeFalse()
        ->and(Cache::get('objeto'))->toBeInstanceOf(__PHP_Incomplete_Class::class);
});

it('responde igual desde la caché que recién calculado', function (string $path, string $key) {
    $fresh = $this->getJson($path)->assertOk()->json();

    expect(Cache::has($key))->toBeTrue()
        ->and($this->getJson($path)->assertOk()->json())->toBe($fresh);
})->with([
    'aplicaciones' => ['/api/v1/applications', 'applications:pluck_for_filter:v3:all'],
    'aplicaciones con logs' => ['/api/v1/applications?scope=with_logs', 'applications:pluck_for_filter:v3:with_logs'],
    'dashboard' => ['/api/v1/dashboard', 'dashboard:aggregates'],
]);

it('sirve el perfil y los idiomas desde la caché', function (string $path) {
    $fresh = $this->getJson($path)->assertOk()->json();

    expect($this->getJson($path)->assertOk()->json())->toBe($fresh);
})->with(['/api/v1/me', '/api/v1/languages']);
