<?php

return [
    /*
    |--------------------------------------------------------------------------
    | API — mensajes para el cliente (403, roles, etc.)
    |--------------------------------------------------------------------------
    */

    'auth' => [
        'forbidden' => 'No tienes permiso para realizar esta acción.',
    ],

    'error_codes' => [
        'forbidden' => 'No tienes permiso para gestionar códigos de error en esta aplicación.',
    ],

    'comments' => [
        'actor_not_in_directory' => 'Tu usuario no aparece en el directorio del panel; no puedes comentar.',
    ],
    'deployments' => [
        'not_configured' => 'El panel de despliegues no tiene ninguna clave de agente configurada.',
        'invalid_token' => 'Clave de agente no válida.',
    ],
];
