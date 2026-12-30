<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Concerns;

use Maya\Http\Filters\DateRangeFilter;

/**
 * Pasa `date_from` y `date_to` a UTC tras validar; un «hasta» sin hora incluye el día entero.
 *
 * Los valores normalizados se leen con {@see dateRangeLimit()}: `validated()` devuelve los que
 * envió el cliente.
 */
trait NormalizesDateRange
{
    protected function passedValidation(): void
    {
        [$from, $to] = DateRangeFilter::normalize(
            $this->input('date_from'),
            $this->input('date_to'),
            'date_from',
            'date_to',
        );

        $this->merge(['date_from' => $from, 'date_to' => $to]);
    }

    private function dateRangeLimit(string $field): ?string
    {
        $value = $this->input($field);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
