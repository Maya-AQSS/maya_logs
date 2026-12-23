<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Enums\DeploymentChangeMode;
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
        $seconds = ['nullable', 'integer', 'min:0', 'max:1000000'];
        $percent = ['nullable', 'integer', 'min:0', 'max:100'];
        $command = ['nullable', 'string', 'max:4000'];
        $steps = fn (string $stage): array => [
            "{$stage}.status" => ["required_with:{$stage}", Rule::enum(DeploymentStatus::class)],
            "{$stage}.url" => $url,
            "{$stage}.started_at" => ['nullable', 'date'],
            "{$stage}.seconds" => $seconds,
            "{$stage}.expected_seconds" => $seconds,
            "{$stage}.percent" => $percent,
            "{$stage}.steps" => ['sometimes', 'array', 'max:40'],
            "{$stage}.steps.*.name" => ['required', 'string', 'max:120'],
            "{$stage}.steps.*.status" => ['required', Rule::enum(DeploymentStatus::class)],
            "{$stage}.steps.*.started_at" => ['nullable', 'date'],
            "{$stage}.steps.*.seconds" => $seconds,
            "{$stage}.steps.*.expected_seconds" => $seconds,
        ];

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

            'services.*.history' => ['sometimes', 'array', 'max:20'],
            'services.*.history.*.version' => ['required', 'string', 'max:190'],
            'services.*.history.*.deployed_at' => ['nullable', 'date'],
            'services.*.history.*.status' => ['required', Rule::enum(DeploymentStatus::class)],
            'services.*.rollout' => ['sometimes', 'array'],
            'services.*.rollout.version' => ['required_with:services.*.rollout', 'string', 'max:190'],
            ...$steps('services.*.rollout'),
            'services.*.commands' => ['sometimes', 'array'],
            'services.*.commands.deploy' => $command,
            'services.*.commands.tag' => $command,
            'services.*.changes' => ['nullable', Rule::enum(DeploymentChangeMode::class)],

            'releases' => ['sometimes', 'array', 'max:200'],
            'releases.*.service' => $service,
            'releases.*.version' => ['required', 'string', 'max:190'],
            'releases.*.tag' => ['nullable', 'string', 'max:190'],
            'releases.*.commit' => $commit,
            'releases.*.released_at' => ['nullable', 'date'],
            'releases.*.image_status' => $status,
            'releases.*.image_url' => $url,
            'releases.*.registry_status' => $status,
            'releases.*.title' => ['nullable', 'string', 'max:200'],
            'releases.*.next_version' => ['nullable', 'string', 'max:40'],
            // Los de una imagen de Odoo: cada uno con su número y si ya tiene su etiqueta.
            'releases.*.modules' => ['sometimes', 'array', 'max:30'],
            'releases.*.modules.*.name' => ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9_]*$/'],
            'releases.*.modules.*.version' => ['required', 'string', 'max:40', 'regex:/^\d+(\.\d+)+$/'],
            'releases.*.modules.*.commit' => $commit,
            'releases.*.modules.*.published' => ['required', 'boolean'],
            'releases.*.modules.*.new' => ['required', 'boolean'],
            'releases.*.stages' => ['sometimes', 'array:image,registry,dev'],
            ...$steps('releases.*.stages.image'),
            ...$steps('releases.*.stages.registry'),
            ...$steps('releases.*.stages.dev'),
        ];
    }
}
