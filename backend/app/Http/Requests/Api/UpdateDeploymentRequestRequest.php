<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Enums\DeploymentRequestStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Cómo va una petición, según el agente que la ejecuta. La autorización es su clave (AuthenticateDeploymentAgent). */
class UpdateDeploymentRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(DeploymentRequestStatus::class)->except([DeploymentRequestStatus::Pending])],
            'message' => ['nullable', 'string', 'max:1000'],
            // Solo https: el panel lo pinta como enlace.
            'url' => ['nullable', 'string', 'max:500', 'url:https'],
            'log' => ['nullable', 'string', 'max:100000'],
        ];
    }
}
