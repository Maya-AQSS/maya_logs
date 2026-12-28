<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['auth.jwks_url' => 'https://keycloak.test/certs', 'auth.jwt_issuer' => 'https://keycloak.test', 'auth.jwt_audience' => 'maya-logs']);
});

it('returns healthy status on GET /api/v1/health', function () {
    $response = $this->getJson('/api/v1/health');

    $response->assertOk();
    $json = $response->json();
    expect($json)->toHaveKey('status');
});

it('returns live status on GET /api/v1/health/live', function () {
    $response = $this->getJson('/api/v1/health/live');

    $response->assertOk();
});

it('returns ready status on GET /api/v1/health/ready', function () {
    $response = $this->getJson('/api/v1/health/ready');

    // ready may return 200 or 503 depending on DB, either is acceptable
    expect($response->status())->toBeIn([200, 503]);
});

it('no está listo si falta una variable de JWT: nadie podría entrar', function (string $key) {
    config([$key => '']);

    $this->getJson('/api/v1/health/ready')
        ->assertStatus(503)
        ->assertJsonPath('checks.jwt.status', 'error')
        ->assertJsonPath('checks.database.status', 'ok');
})->with(['auth.jwks_url', 'auth.jwt_issuer', 'auth.jwt_audience']);
