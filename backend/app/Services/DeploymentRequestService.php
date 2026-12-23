<?php

declare(strict_types=1);

namespace App\Services;

use App\Dtos\DeploymentVersionDto;
use App\Enums\DeploymentAction;
use App\Enums\DeploymentChangeMode;
use App\Enums\DeploymentRequestStatus;
use App\Enums\DeploymentStepState;
use App\Http\Resources\DeploymentRequestResource;
use App\Models\DeploymentRequest;
use App\Models\User;
use App\Repositories\Contracts\DeploymentRepositoryInterface;
use App\Repositories\Contracts\DeploymentRequestRepositoryInterface;
use App\Services\Contracts\DeploymentRequestServiceInterface;
use App\Services\Contracts\DeploymentServiceInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cambios de versión pedidos desde el panel. Aquí solo se apuntan: los recoge y los ejecuta el agente del servidor de
 * cada entorno, que vuelve a comprobarlos por su cuenta antes de tocar nada.
 */
class DeploymentRequestService implements DeploymentRequestServiceInterface
{
    public function __construct(
        private DeploymentRequestRepositoryInterface $requests,
        private DeploymentRepositoryInterface $deployments,
        private DeploymentServiceInterface $panel,
    ) {}

    public function request(string $service, string $environment, DeploymentAction $action, string $version, ?string $tag, string $userId): DeploymentRequest
    {
        $this->failAbandoned();

        return DB::transaction(function () use ($service, $environment, $action, $version, $tag, $userId): DeploymentRequest {
            // El bloqueo del estado hace esperar a otra petición simultánea del mismo servicio y entorno.
            $state = $this->deployments->stateForUpdate($service, $environment) ?? abort(404);
            $mode = $state->changeMode() ?? $this->conflict('changes_off');
            $versions = $this->panel->versions($service);

            $busy = $this->requests->hasOpen($service, $environment)
                || collect($versions)->contains(fn (DeploymentVersionDto $v): bool => $v->steps()[$environment]?->state === DeploymentStepState::Running);
            if ($busy) {
                $this->conflict('busy');
            }

            $target = $this->check($versions, $environment, $action, $version);
            // Lo que ya estuvo en producción se publicó en su día, aunque hoy no conste su etiqueta.
            $publishes = $environment === 'prod' && $mode === DeploymentChangeMode::Real
                && $target->prod?->state !== DeploymentStepState::Past && $target->release->missingTags() !== '';
            if ($publishes) {
                $this->checkTag($target, $tag);
            }

            return $this->requests->create([
                'service' => $service,
                'environment' => $environment,
                'action' => $action,
                'version' => $version,
                'tag' => $publishes ? $tag : null,
                'from_version' => $state->running_version,
                'rehearsal' => $mode === DeploymentChangeMode::Rehearsal,
                'status' => DeploymentRequestStatus::Pending,
                'requested_by' => $userId,
                'requested_by_name' => User::query()->whereKey($userId)->value('name'),
            ]);
        });
    }

    public function cancel(int $id): DeploymentRequest
    {
        return DB::transaction(function () use ($id): DeploymentRequest {
            $request = $this->requests->findForUpdate($id) ?? abort(404);
            if (! $request->status->isOpen()) {
                $this->conflict('finished');
            }

            $request->update($request->status === DeploymentRequestStatus::Pending
                ? ['status' => DeploymentRequestStatus::Cancelled, 'finished_at' => now()]
                : ['cancel_requested_at' => $request->cancel_requested_at ?? now()]);

            return $request;
        });
    }

    public function find(int $id): DeploymentRequest
    {
        return $this->requests->find($id) ?? abort(404);
    }

    public function recent(string $service, int $limit = 10): Collection
    {
        $this->failAbandoned();

        return $this->requests->recent($service, $limit);
    }

    public function claim(string $environment): ?DeploymentRequest
    {
        $this->failAbandoned();

        return DB::transaction(function () use ($environment): ?DeploymentRequest {
            $request = $this->requests->nextPendingForUpdate($environment);
            $request?->update(['status' => DeploymentRequestStatus::Running, 'started_at' => now()]);

            return $request;
        });
    }

    public function progress(string $environment, int $id, array $report): DeploymentRequest
    {
        return DB::transaction(function () use ($environment, $id, $report): DeploymentRequest {
            $request = $this->requests->findForUpdate($id);
            if ($request === null || $request->environment !== $environment) {
                abort(404);
            }
            if ($request->status !== DeploymentRequestStatus::Running) {
                $this->conflict('finished');
            }

            $status = DeploymentRequestStatus::from($report['status']);
            $request->fill([
                ...array_intersect_key($report, array_flip(['message', 'url', 'log'])),
                'status' => $status,
                'finished_at' => $status->isOpen() ? null : now(),
            ]);
            // Aunque no cambie nada: la fecha dice que el agente sigue ahí.
            $request->updated_at = now();
            $request->save();

            return $request;
        });
    }

    /**
     * Lo mismo que ofrece la pantalla: en desarrollo, cualquier versión con su imagen hecha; en producción, la que corre
     * bien en desarrollo o una que ya estuvo en producción.
     *
     * @param  list<DeploymentVersionDto>  $versions
     */
    private function check(array $versions, string $environment, DeploymentAction $action, string $version): DeploymentVersionDto
    {
        $index = $current = null;
        foreach ($versions as $i => $candidate) {
            if ($candidate->release->version === $version) {
                $index = $i;
            }
            if ($candidate->steps()[$environment]?->current) {
                $current = $i;
            }
        }
        if ($index === null) {
            $this->reject('unknown_version');
        }
        if ($index === $current) {
            $this->reject('already_running');
        }
        // La lista va de la más nueva a la más antigua. Quien pide volver atrás no puede acabar subiendo, ni al revés.
        if (($current !== null && $index > $current) !== ($action === DeploymentAction::Rollback)) {
            $this->reject('wrong_direction');
        }

        $target = $versions[$index];
        if ($environment === 'dev') {
            if ($target->image->state !== DeploymentStepState::Ok) {
                $this->reject('no_image');
            }

            return $target;
        }

        if ($target->registry->state !== DeploymentStepState::Ok) {
            $this->reject('no_image');
        }
        $worksInDev = $target->dev !== null && $target->dev->current && $target->dev->state === DeploymentStepState::Ok;
        if (! $worksInDev && $target->prod?->state !== DeploymentStepState::Past) {
            $this->reject('not_tested');
        }

        return $target;
    }

    /** El número que se publica es el que ha visto quien lo pide: si entretanto le toca otro, tiene que volver a mirarlo. */
    private function checkTag(DeploymentVersionDto $target, ?string $tag): void
    {
        $missing = $target->release->missingTags();
        if ($missing === null) {
            $this->reject('no_tag');
        }
        if ($tag !== $missing) {
            $this->reject('tag_changed');
        }
    }

    /** El motivo se guarda como clave de traducción: lo traduce {@see DeploymentRequestResource} para quien mira. */
    private function failAbandoned(): void
    {
        $this->requests->failAbandoned(
            now()->subSeconds((int) config('deployments.requests.claim_within_seconds')),
            'deployments.not_claimed',
            now()->subSeconds((int) config('deployments.requests.silent_after_seconds')),
            'deployments.silent',
        );
    }

    private function conflict(string $reason): never
    {
        abort(409, __("deployments.{$reason}"));
    }

    private function reject(string $reason): never
    {
        throw ValidationException::withMessages(['version' => __("deployments.{$reason}")]);
    }
}
