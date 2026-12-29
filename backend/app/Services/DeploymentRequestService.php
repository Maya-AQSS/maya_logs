<?php

declare(strict_types=1);

namespace App\Services;

use App\Dtos\DeploymentVersionDto;
use App\Enums\DeploymentAction;
use App\Enums\DeploymentChangeMode;
use App\Enums\DeploymentRequestStatus;
use App\Enums\DeploymentStatus;
use App\Enums\DeploymentStepState;
use App\Http\Resources\DeploymentRequestResource;
use App\Models\DeploymentRequest;
use App\Models\DeploymentState;
use App\Models\User;
use App\Repositories\Contracts\DeploymentRepositoryInterface;
use App\Repositories\Contracts\DeploymentRequestRepositoryInterface;
use App\Services\Contracts\DeploymentRequestServiceInterface;
use App\Services\Contracts\DeploymentServiceInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Maya\Messaging\Publishers\AuditPublisher;
use Maya\Messaging\Support\MessagingConfig;

/**
 * Cambios de versión pedidos desde el panel. Aquí solo se apuntan: los recoge y los ejecuta el agente del servidor de
 * cada entorno, que vuelve a comprobarlos por su cuenta antes de tocar nada.
 */
class DeploymentRequestService implements DeploymentRequestServiceInterface
{
    private const SILENT = 'deployments.silent';

    public function __construct(
        private DeploymentRequestRepositoryInterface $requests,
        private DeploymentRepositoryInterface $deployments,
        private DeploymentServiceInterface $panel,
        private AuditPublisher $auditPublisher,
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

            $target = $this->check($service, $versions, $environment, $action, $version);
            // Lo que ya estuvo en producción se publicó en su día, aunque hoy no conste su etiqueta.
            $publishes = $environment === 'prod' && $mode === DeploymentChangeMode::Real
                && $target->prod?->state !== DeploymentStepState::Past && $target->release->missingTags() !== '';
            if ($publishes) {
                $this->checkTag($target, $tag);
            }

            $request = $this->requests->create([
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
            $this->auditAfterCommit($request, 'request', $userId, null, $request->only([
                'service', 'environment', 'action', 'version', 'tag', 'from_version', 'rehearsal',
            ]));

            return $request;
        });
    }

    public function cancel(int $id, string $userId): DeploymentRequest
    {
        return DB::transaction(function () use ($id, $userId): DeploymentRequest {
            $request = $this->requests->findForUpdate($id) ?? abort(404);
            if (! $request->status->isOpen()) {
                $this->conflict('finished');
            }
            // Ya lo había pedido alguien, y es quien consta.
            if ($request->cancel_requested_at !== null) {
                return $request;
            }

            $status = $request->status;
            $request->update([
                'cancelled_by' => $userId,
                ...($status === DeploymentRequestStatus::Pending
                    ? ['status' => DeploymentRequestStatus::Cancelled, 'finished_at' => now()]
                    : ['cancel_requested_at' => now()]),
            ]);
            $this->auditAfterCommit($request, 'cancel', $userId, ['status' => $status], [
                'status' => $request->status,
                'cancel_requested' => $request->cancel_requested_at !== null,
            ]);

            return $request;
        });
    }

    /**
     * @param  array<string, mixed>|null  $previous
     * @param  array<string, mixed>  $new
     */
    private function auditAfterCommit(DeploymentRequest $request, string $action, string $userId, ?array $previous, array $new): void
    {
        DB::afterCommit(fn () => $this->auditPublisher->publish(
            applicationSlug: MessagingConfig::appSlug(),
            entityType: 'deployment_request',
            entityId: (string) $request->id,
            action: $action,
            userId: $userId,
            previousValue: $previous,
            newValue: $new,
        ));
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
            $status = DeploymentRequestStatus::from($report['status']);
            // Se dio por fallida porque el agente calló: si vuelve, manda lo que dice.
            $cameBack = $request->status === DeploymentRequestStatus::Failed && $request->message === self::SILENT
                && (! $status->isOpen() || $this->canReopen($request));
            if ($request->status !== DeploymentRequestStatus::Running && ! $cameBack) {
                Log::warning('deployments.report_after_close', [
                    'request_id' => $request->id,
                    'status' => $request->status->value,
                    'reported' => $status->value,
                ]);
                $this->conflict('finished');
            }

            $request->fill([
                ...($cameBack ? ['message' => null] : []),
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

    /** Mientras el agente callaba se ha podido pedir otro cambio, y solo puede haber uno abierto por servicio y entorno. */
    private function canReopen(DeploymentRequest $request): bool
    {
        // El mismo bloqueo que al pedirlo.
        $this->deployments->stateForUpdate($request->service, $request->environment);

        return ! $this->requests->hasOpen($request->service, $request->environment);
    }

    /**
     * Lo mismo que ofrece la pantalla: en desarrollo, cualquier versión con su imagen hecha; en producción, la que corre
     * bien en desarrollo o una que ya estuvo en producción.
     *
     * @param  list<DeploymentVersionDto>  $versions
     */
    private function check(string $service, array $versions, string $environment, DeploymentAction $action, string $version): DeploymentVersionDto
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

        $target = $versions[$index];
        $this->checkDirection($target, $current === null ? null : $versions[$current], $current !== null && $index > $current, $action);

        if ($environment === 'dev') {
            if ($target->image->state !== DeploymentStepState::Ok) {
                $this->reject('no_image');
            }

            return $target;
        }

        if ($target->registry->state !== DeploymentStepState::Ok) {
            $this->reject('no_image');
        }
        $worksInDev = $target->dev !== null && $target->dev->current && $target->dev->state === DeploymentStepState::Ok
            && $this->isKnownToWorkInDev($service);
        if (! $worksInDev && $target->prod?->state !== DeploymentStepState::Past) {
            $this->reject('not_tested');
        }

        return $target;
    }

    /**
     * Quien pide volver atrás no puede acabar subiendo, ni al revés: cada cosa tiene su permiso. Si no se sabe cuál de las
     * dos es, hacen falta los dos.
     *
     * @param  bool  $isOlder  según la lista, que va de la más nueva a la más antigua
     */
    private function checkDirection(DeploymentVersionDto $target, ?DeploymentVersionDto $running, bool $isOlder, DeploymentAction $action): void
    {
        // Si la que corre no está entre las que informa el agente, su sitio en la lista puede ser una suposición. Y si
        // no consta ninguna, no se sabe nada: puede ser la primera o que el agente no haya podido leerla.
        $isNewer = match (true) {
            $running === null => null,
            $running->release->exists => ! $isOlder,
            default => DeploymentVersions::isNewerThanRunning($target->release, $running->release),
        };

        if ($isNewer === null) {
            foreach (DeploymentAction::cases() as $needed) {
                Gate::authorize('create', [DeploymentRequest::class, $needed]);
            }

            return;
        }

        if ($isNewer === ($action === DeploymentAction::Rollback)) {
            $this->reject('wrong_direction');
        }
    }

    /** Lo último que se supo de desarrollo no basta si su agente ha callado, ni si no pudo comprobar la salud. */
    private function isKnownToWorkInDev(string $service): bool
    {
        $dev = $this->deployments->states()->first(
            fn (DeploymentState $state): bool => $state->service === $service && $state->environment === 'dev',
        );

        return $dev !== null && ! $dev->isStale() && $dev->health === DeploymentStatus::Ok;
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
            self::SILENT,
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
