<?php

declare(strict_types=1);

namespace App\Casts;

use App\Services\LogPayload;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * La `metadata` de un log o de un archivado.
 *
 * La ingesta la acota, pero puede haber filas anteriores: lo que no se podría devolver, por tamaño o
 * por niveles, se lee como texto recortado en vez de dejar sin respuesta a quien lo pide.
 *
 * @implements CastsAttributes<array<array-key, mixed>|string|null, array<array-key, mixed>|null>
 */
final class LogMetadata implements CastsAttributes
{
    /** Más que en la ingesta: PostgreSQL devuelve el jsonb con espacios y sin abreviar los números. */
    private const int MAX_BYTES = 4 * LogPayload::MAX_METADATA_BYTES;

    public function get(Model $model, string $key, mixed $value, array $attributes): array|string|null
    {
        if ($value === null) {
            return null;
        }

        if (strlen($value) <= self::MAX_BYTES) {
            $metadata = json_decode($value, true, LogPayload::MAX_METADATA_DEPTH);

            if (json_last_error() === JSON_ERROR_NONE) {
                return is_int($metadata) || is_float($metadata) || is_bool($metadata) ? ['value' => $metadata] : $metadata;
            }
        }

        return ['value' => LogPayload::clip($value, LogPayload::MAX_METADATA_BYTES)];
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : json_encode($value, JSON_THROW_ON_ERROR);
    }
}
