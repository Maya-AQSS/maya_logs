<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

beforeEach(function () {
    Redis::shouldReceive('connection->ping')->andReturn(true)->byDefault();
    config(['auth.jwks_url' => 'https://keycloak.test/certs', 'auth.jwt_issuer' => 'https://keycloak.test', 'auth.jwt_audience' => 'maya-logs']);
});

it('/health dice cómo está todo lo que usa la app', function () {
    $this->getJson('/api/v1/health')->assertOk()->assertExactJson([
        'status' => 'ok',
        'checks' => array_fill_keys(['database', 'jwt', 'redis', 'maya_auth', 'odoo', 'dashboard'], ['status' => 'ok']),
    ]);
});

it('/health avisa si falta una vista de otra app, y el pod sigue listo', function (string $view, string $check) {
    Schema::drop($view);

    $this->getJson('/api/v1/health')->assertStatus(503)->assertJsonPath("checks.{$check}", ['status' => 'error']);
    $this->getJson('/api/v1/health/ready')->assertOk();
})->with([
    'permisos' => ['user_resolved_permissions', 'maya_auth'],
    'personas' => ['users', 'odoo'],
    'reglas de aviso' => ['notification_rules', 'dashboard'],
]);

it('el detalle de un fallo va al registro una vez por minuto, y nunca a la respuesta', function () {
    Redis::shouldReceive('connection->ping')->andThrow(new RuntimeException('Connection refused [tcp://redis.interno:6379]'));
    $warnings = [];
    Log::listen(function (MessageLogged $log) use (&$warnings): void {
        $warnings[] = $log->context;
    });

    foreach (range(1, 2) as $_) {
        $this->getJson('/api/v1/health')->assertStatus(503)->assertJsonPath('checks.redis', ['status' => 'error']);
    }

    // La 0.24 de shared-http-laravel añade su propio aviso, sin detalle.
    expect(array_values(array_filter($warnings, fn (array $context): bool => $context['detail'] !== null)))
        ->toBe([['check' => 'redis', 'detail' => 'Connection refused [tcp://redis.interno:6379]']]);
});

it('returns live status on GET /api/v1/health/live', function () {
    $response = $this->getJson('/api/v1/health/live');

    $response->assertOk();
});

it('returns ready status on GET /api/v1/health/ready', function () {
    $this->getJson('/api/v1/health/ready')->assertOk()
        ->assertExactJson(['status' => 'ok', 'checks' => ['database' => ['status' => 'ok'], 'jwt' => ['status' => 'ok']]]);
});

it('no está listo si falta una variable de JWT: nadie podría entrar', function (string $key) {
    config([$key => '']);

    $this->getJson('/api/v1/health/ready')
        ->assertStatus(503)
        ->assertJsonPath('checks.jwt', ['status' => 'error'])
        ->assertJsonPath('checks.database.status', 'ok');
})->with(['auth.jwks_url', 'auth.jwt_issuer', 'auth.jwt_audience']);
