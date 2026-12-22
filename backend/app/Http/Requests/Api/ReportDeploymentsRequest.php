<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Enums\DeploymentStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Informe de un agente. La autorización es su clave (AuthenticateDeploymentAgent). */
class ReportDeploymentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $service = ['required', 'string', 'max:60', 'regex:/^[a-z0-9][a-z0-9-]*$/'];
        $status = ['sometimes', Rule::enum(DeploymentStatus::class)];
        $commit = ['nullable', 'string', 'regex:/^[0-9a-f]{7,40}$/'];
        // Solo https: el panel los pinta como enlaces.
        $url = ['nullable', 'string', 'max:500', 'url:https'];
        $replicas = ['required', 'integer', 'min:0', 'max:1000'];

        return [
            'services' => ['required_without:releases', 'array', 'max:50'],
            'services.*.service' => [...$service, 'distinct'],
            'services.*.name' => ['nullable', 'string', 'max:120'],
            'services.*.kind' => ['required', 'string', 'in:app,odoo,platform'],
            'services.*.running_version' => ['nullable', 'string', 'max:190'],
            'services.*.expected_version' => ['nullable', 'string', 'max:190'],
            'services.*.health' => $status,
            'services.*.deploy_status' => $status,
            'services.*.replicas_ready' => $replicas,
            'services.*.replicas_desired' => $replicas,
            'services.*.deployed_at' => ['nullable', 'date'],
            'services.*.deployed_by' => ['nullable', 'string', 'max:120'],
            'services.*.deploy_url' => $url,
            'services.*.message' => ['nullable', 'string', 'max:1000'],
            'services.*.components' => ['sometimes', 'array', 'max:20'],
            'services.*.components.*.name' => ['required', 'string', 'max:120'],
            'services.*.components.*.version' => ['nullable', 'string', 'max:190'],
            'services.*.components.*.ready' => $replicas,
            'services.*.components.*.desired' => $replicas,
            'services.*.modules' => ['sometimes', 'array', 'max:30'],
            'services.*.modules.*.name' => ['required', 'string', 'max:120'],
            'services.*.modules.*.ref' => ['nullable', 'string', 'max:190'],
            'services.*.modules.*.commit' => $commit,

            'releases' => ['sometimes', 'array', 'max:100'],
            'releases.*.service' => $service,
            'releases.*.version' => ['required', 'string', 'max:190'],
            'releases.*.tag' => ['nullable', 'string', 'max:190'],
            'releases.*.commit' => $commit,
            'releases.*.released_at' => ['nullable', 'date'],
            'releases.*.image_status' => $status,
            'releases.*.image_url' => $url,
            'releases.*.registry_status' => $status,
        ];
    }
}
