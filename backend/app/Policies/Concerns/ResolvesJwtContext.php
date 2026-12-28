<?php

declare(strict_types=1);

namespace App\Policies\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Maya\Profile\Services\Contracts\UserProfileServiceInterface;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * Extrae el contexto JWT del request (perfil + subject id) para las policies.
 *
 * Asume que la clase consumidora expone `$this->request` (Request inyectado) y
 * `$this->profileService` ({@see UserProfileServiceInterface}),
 * coherente con el resto del flujo de auth (`jwt_user` lo materializa el
 * middleware de validación de token).
 */
trait ResolvesJwtContext
{
    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function jwtContext(): array
    {
        /** @var Request $request */
        $request = $this->request;

        $jwtProfile = (array) $request->attributes->get('jwt_user', []);
        $userId = (string) ($jwtProfile['id'] ?? '');

        return [$userId, $jwtProfile];
    }

    /**
     * Permisos del perfil. Si no se han podido leer, responder «sin permiso» escondería la avería.
     * El resolver lo indica en `_status` desde la 0.24 de shared-profile-laravel; con la anterior, la
     * lista llega vacía y no se distingue.
     *
     * @param  array<string, mixed>  $jwtProfile
     * @return list<string>
     *
     * @throws ServiceUnavailableHttpException
     */
    private function permissionsFor(string $userId, array $jwtProfile): array
    {
        $extra = $this->profileService->getProfile($userId, $jwtProfile)->extra;
        $permissions = $extra['permissions'] ?? null;

        if (! is_array($permissions) || ($extra['_status']['permissions'] ?? null) === 'unavailable') {
            Log::error('policies.permissions_unavailable', ['user_id' => $userId]);

            throw new ServiceUnavailableHttpException;
        }

        return $permissions;
    }
}
