<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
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
        /** @var array<string, string> $tokens */
        $tokens = array_filter(
            (array) config('deployments.tokens'),
            static fn (mixed $token): bool => is_string($token) && strlen($token) >= self::MIN_TOKEN_LENGTH,
        );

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
            return response()->json(['message' => __('api.deployments.invalid_token')], 401);
        }

        $request->attributes->set(self::ENVIRONMENT_ATTRIBUTE, $environment);

        return $next($request);
    }
}
