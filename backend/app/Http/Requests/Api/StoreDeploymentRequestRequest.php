<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Enums\DeploymentAction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Pedir un cambio de versión. El permiso depende de `action` y lo comprueba DeploymentRequestPolicy. */
class StoreDeploymentRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'environment' => ['required', 'string', 'in:dev,prod'],
            'action' => ['required', Rule::enum(DeploymentAction::class)],
            'version' => ['required', 'string', 'max:190'],
        ];
    }

    public function action(): DeploymentAction
    {
        return DeploymentAction::from($this->validated('action'));
    }
}
