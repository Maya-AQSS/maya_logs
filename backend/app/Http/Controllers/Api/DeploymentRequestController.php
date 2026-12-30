<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateDeploymentAgent;
use App\Http\Requests\Api\StoreDeploymentRequestRequest;
use App\Http\Requests\Api\UpdateDeploymentRequestRequest;
use App\Http\Resources\DeploymentRequestResource;
use App\Models\DeploymentRequest;
use App\Services\Contracts\DeploymentRequestServiceInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maya\Auth\Support\JwtSubject;
use Maya\Http\Concerns\RespondsWithEnvelope;

/** Cambios de versión: los pide un usuario y los ejecuta el agente del entorno. */
class DeploymentRequestController extends Controller
{
    use RespondsWithEnvelope;

    public function __construct(private DeploymentRequestServiceInterface $requests) {}

    public function index(string $service): JsonResponse
    {
        return $this->okData(DeploymentRequestResource::collection($this->requests->recent($service)));
    }

    /** Con su registro. */
    public function show(int $id): JsonResponse
    {
        return $this->okData(new DeploymentRequestResource($this->requests->find($id)));
    }

    public function store(StoreDeploymentRequestRequest $request, string $service): JsonResponse
    {
        $this->authorize('create', [DeploymentRequest::class, $request->action()]);

        return $this->created(new DeploymentRequestResource($this->requests->request(
            $service,
            $request->validated('environment'),
            $request->action(),
            $request->validated('version'),
            $request->validated('tag'),
            (string) JwtSubject::fromRequest($request),
        )));
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $this->authorize('cancel', $this->requests->find($id));

        return $this->okData(new DeploymentRequestResource($this->requests->cancel($id, (string) JwtSubject::fromRequest($request))));
    }

    /** Agente: la siguiente petición de su entorno, o nada. */
    public function claim(Request $request): JsonResponse
    {
        $next = $this->requests->claim($this->environment($request));

        return $next === null ? $this->noContent() : $this->okData(new DeploymentRequestResource($next));
    }

    /** Agente: cómo va una petición. La respuesta le dice si alguien la ha anulado. */
    public function progress(UpdateDeploymentRequestRequest $request, int $id): JsonResponse
    {
        $updated = $this->requests->progress($this->environment($request), $id, $request->validated());

        return $this->okData(['cancel_requested' => $updated->cancel_requested_at !== null]);
    }

    private function environment(Request $request): string
    {
        return (string) $request->attributes->get(AuthenticateDeploymentAgent::ENVIRONMENT_ATTRIBUTE);
    }
}
