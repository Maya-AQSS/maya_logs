<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DeploymentStatus;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;

/** Una versión publicada de un servicio: su etiqueta, su imagen y si está en la registry interna. */
#[Guarded(['id'])]
class DeploymentRelease extends Model
{
    protected function casts(): array
    {
        return [
            'image_status' => DeploymentStatus::class,
            'registry_status' => DeploymentStatus::class,
            'released_at' => 'immutable_datetime',
            'reported_at' => 'immutable_datetime',
            'stages' => 'array',
            'modules' => 'array',
        ];
    }

    /**
     * Lo que hay que etiquetar para publicarla, como lo enseña el panel: `v1.1.0` en una app; en Odoo, una por cada
     * módulo sin publicar (`maya_booking v19.0.1.1.0, maya_core v19.0.1.2.1`). Vacío si no falta ninguna y null si no se sabe.
     */
    public function missingTags(): ?string
    {
        if ($this->tag !== null) {
            return '';
        }
        if ($this->modules === null) {
            return $this->next_version === null ? null : "v{$this->next_version}";
        }

        return collect($this->modules)
            ->reject(fn (array $module): bool => $module['published'])
            ->sortBy('name')
            ->map(fn (array $module): string => "{$module['name']} v{$module['version']}")
            ->implode(', ');
    }
}
