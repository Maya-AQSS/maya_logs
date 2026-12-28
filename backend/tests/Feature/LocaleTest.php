<?php

declare(strict_types=1);

it('responde en el idioma del navegador', function (string $header, string $locale) {
    $this->getJson('/api/v1/health/live', ['Accept-Language' => $header])->assertOk();

    expect(app()->getLocale())->toBe($locale);
})->with([
    'valenciano, como lo pide un navegador' => ['ca-ES,ca;q=0.9,es;q=0.8', 'va'],
    'valenciano, como lo llama la app' => ['va', 'va'],
    'inglés' => ['en-US,en;q=0.9', 'en'],
    'castellano antes que valenciano' => ['es-ES,ca;q=0.5', 'es'],
    'otro idioma' => ['fr', 'es'],
]);
