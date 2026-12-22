<?php

/*
 * Panel de despliegues (sección «Despliegues»). maya_logs no se conecta a GitHub, a la registry ni a Kubernetes:
 * un agente en el servidor de cada entorno le envía el estado (POST /api/v1/deployments/report) y aquí solo se
 * guarda y se enseña. Cada agente tiene su clave, y la clave decide de qué entorno puede informar.
 */
return [
    /*
     * Entorno en el que corre esta instancia (dev o prod). Solo se cuentan los errores posteriores a un despliegue
     * de este entorno, que son los que esta base de datos recibe. Vacío: no se cuentan.
     */
    'environment' => env('DEPLOYMENTS_ENVIRONMENT'),

    /*
     * Claves de los agentes, por entorno (32 caracteres como mínimo). Sin ninguna, el endpoint responde 503.
     */
    'tokens' => [
        'dev' => env('DEPLOYMENTS_TOKEN_DEV'),
        'prod' => env('DEPLOYMENTS_TOKEN_PROD'),
    ],

    /*
     * Segundos sin noticias del agente tras los que un estado deja de darse por bueno.
     */
    'stale_after_seconds' => (int) env('DEPLOYMENTS_STALE_AFTER_SECONDS', 300),

    /*
     * Cambios pedidos desde el panel. Uno que nadie recoge a tiempo se da por fallido: no debe ejecutarse por sorpresa
     * cuando el servidor vuelva. Uno en marcha sin noticias, también, para que se pueda pedir otro.
     */
    'requests' => [
        'claim_within_seconds' => 120,
        'silent_after_seconds' => 600,
    ],
];
