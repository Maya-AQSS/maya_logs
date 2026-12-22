<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateDeploymentAgent;
use App\Http\Requests\Api\ReportDeploymentsRequest;
use App\Http\Resources\DeploymentEventResource;
use App\Http\Resources\DeploymentServiceResource;
use App\Http\Resources\DeploymentVersionResource;
use App\Services\Contracts\DeploymentServiceInterface;
use Illuminate\Http\JsonResponse;
use Maya\Http\Concerns\RespondsWithEnvelope;

class DeploymentController extends Controller
{
    use RespondsWithEnvelope;

    public function __construct(private DeploymentServiceInterface $deployments) {}

    /** Panel: cada servicio, con su última versión y lo que corre en cada entorno. */
    public function index(): JsonResponse
    {
        return $this->okData(DeploymentServiceResource::collection($this->deployments->overview()));
    }

    /** Las versiones de un servicio, la más nueva primero, con los pasos de cada una. */
    public function versions(string $service): JsonResponse
    {
        return $this->okData(DeploymentVersionResource::collection($this->deployments->versions($service)));
    }

    /** Historial de un servicio en los dos entornos. */
    public function events(string $service): JsonResponse
    {
        return $this->okData(DeploymentEventResource::collection($this->deployments->history($service)));
    }

    /** Informe del agente de un entorno. */
    public function report(ReportDeploymentsRequest $request): JsonResponse
    {
        $this->deployments->record(
            (string) $request->attributes->get(AuthenticateDeploymentAgent::ENVIRONMENT_ATTRIBUTE),
            $request->validated(),
        );

        return $this->noContent();
    }
}
