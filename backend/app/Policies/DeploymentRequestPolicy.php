<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\DeploymentAction;
use App\Models\DeploymentRequest;
use App\Models\User;
use App\Policies\Concerns\ResolvesJwtContext;
use Illuminate\Auth\Access\Response;
use Illuminate\Http\Request;
use Maya\Profile\Services\Contracts\UserProfileServiceInterface;

/**
 * Cambiar de versión: un permiso para subir y otro para volver atrás. Anula un cambio quien habría podido pedirlo. Los
 * permisos salen del perfil, como en {@see ErrorCodePolicy}.
 */
class DeploymentRequestPolicy
{
    use ResolvesJwtContext;

    public function __construct(
        private readonly Request $request,
        private readonly UserProfileServiceInterface $profileService,
    ) {}

    public function create(?User $user, DeploymentAction $action): Response
    {
        [$userId, $jwtProfile] = $this->jwtContext();
        $permissions = $userId === '' ? [] : ($this->profileService->getProfile($userId, $jwtProfile)->extra['permissions'] ?? []);

        return in_array($action->permission(), (array) $permissions, true)
            ? Response::allow()
            : Response::deny(__('deployments.forbidden'), 'deployments_permission_denied')->withStatus(403);
    }

    public function cancel(?User $user, DeploymentRequest $request): Response
    {
        return $this->create($user, $request->action);
    }
}
