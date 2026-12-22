<?php

return [
    /*
    |--------------------------------------------------------------------------
    | API — missatges per al client (403, rols, etc.)
    |--------------------------------------------------------------------------
    */

    'auth' => [
        'forbidden' => 'No tens permís per a realitzar esta acció.',
    ],

    'error_codes' => [
        'forbidden' => "No tens permís per a gestionar codis d'error en esta aplicació.",
    ],

    'comments' => [
        'actor_not_in_directory' => 'El teu usuari no apareix en el directori del panell; no pots comentar.',
    ],
    'deployments' => [
        'not_configured' => 'El panell de desplegaments no té cap clau d\'agent configurada.',
        'invalid_token' => 'Clau d\'agent no vàlida.',
    ],
];
