<?php

declare(strict_types=1);

use App\Http\Middleware\AuthenticateDeploymentAgent;
use Illuminate\Routing\Route;

it('solo son públicas estas rutas: todas las demás piden el token o la clave del agente de despliegue', function () {
    // También cuentan las que registra Laravel por su cuenta, fuera de api/.
    $public = collect(app('router')->getRoutes())
        ->reject(fn (Route $route): bool => array_intersect(['jwt', AuthenticateDeploymentAgent::class], $route->gatherMiddleware()) !== [])
        ->map(fn (Route $route): string => $route->uri())
        ->unique()
        ->values()
        ->all();

    expect($public)->toEqualCanonicalizing(['up', 'api/v1/health', 'api/v1/health/live', 'api/v1/health/ready']);
    $this->postJson('/api/v1/broadcasting/auth')->assertUnauthorized();
});
