<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Entrada de los agentes de despliegue: una clave fija por entorno (config/deployments.php), en el Bearer.
 * La clave decide el entorno: con la de desarrollo no se puede informar de producción.
 */
class AuthenticateDeploymentAgent
{
    public const ENVIRONMENT_ATTRIBUTE = 'deployment_environment';

    private const MIN_TOKEN_LENGTH = 32;

    public function handle(Request $request, Closure $next): Response
    {
        $configured = array_filter((array) config('deployments.tokens'));
        /** @var array<string, string> $tokens */
        $tokens = array_filter(
            $configured,
            static fn (mixed $token): bool => is_string($token) && strlen($token) >= self::MIN_TOKEN_LENGTH,
        );
        $ignored = array_keys(array_diff_key($configured, $tokens));

        // Una vez por hora: los agentes llaman cada pocos segundos.
        if ($ignored !== [] && Cache::add('deployments:short_tokens:'.implode(',', $ignored), true, now()->addHour())) {
            Log::warning('deployments.token_too_short', ['environments' => $ignored, 'min_length' => self::MIN_TOKEN_LENGTH]);
        }

        if ($tokens === []) {
            return response()->json(['message' => __('api.deployments.not_configured')], 503);
        }

        $given = (string) $request->bearerToken();
        $environment = null;
        foreach ($tokens as $name => $token) {
            // Sin salir del bucle al acertar: el tiempo no dice qué clave es.
            if (hash_equals($token, $given)) {
                $environment = $name;
            }
        }

        if ($environment === null) {
            // Alguien prueba claves o a un agente le han cambiado la suya. Una vez por minuto y dirección.
            if (Cache::add('deployments:invalid_token:'.$request->ip(), true, now()->addMinute())) {
                Log::warning('deployments.invalid_token', ['ip' => $request->ip(), 'path' => $request->path()]);
            }

            return response()->json(['message' => __('api.deployments.invalid_token')], 401);
        }

        $request->attributes->set(self::ENVIRONMENT_ATTRIBUTE, $environment);

        return $next($request);
    }
}
