<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Severity;

/**
 * Validated, normalized value object for a single inbound log message.
 * Centralizes all array-unpacking and casting logic so LogIngestionService
 * deals with typed data rather than raw AMQP payload arrays.
 *
 * Todo lo que sale de aquí cabe en la tabla `logs`: un campo mal formado se ajusta y el log se
 * guarda. Si la base de datos lo rechazara, volvería a la cola una y otra vez.
 */
readonly class LogPayload
{
    /** Columnas varchar(255) de `logs` y `error_codes`. */
    private const MAX_LENGTH = 255;

    /** Columnas integer de PostgreSQL. */
    private const MAX_INTEGER = 2_147_483_647;

    /**
     * @param  array<array-key, mixed>|null  $metadata
     * @param  list<string>  $adjusted  campos que no se guardan tal como llegaron
     */
    public function __construct(
        public string $app,
        public string $severity,
        public string $message,
        public ?string $errorCode,
        public ?string $file,
        public ?int $line,
        public ?string $occurredAt,
        public ?array $metadata,
        public array $adjusted = [],
    ) {}

    public static function fromArray(array $data): self
    {
        $severity = strtolower(trim(self::text($data['severity'] ?? null) ?? Severity::OTHER->value));
        $message = self::text($data['message'] ?? null) ?? '';
        $errorCode = self::text($data['error_code'] ?? null);
        $file = self::text($data['file'] ?? null);
        $line = filter_var($data['line'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => self::MAX_INTEGER],
        ]);

        return new self(
            app: self::text($data['app'] ?? null) ?? '',
            // La misma regla que LogPublisher: una gravedad que no existe es `other`.
            severity: (Severity::tryFrom($severity) ?? Severity::OTHER)->value,
            message: $message,
            // Normalize empty error_code to null so downstream logic stays null-only.
            errorCode: $errorCode === null || $errorCode === '' ? null : mb_substr($errorCode, 0, self::MAX_LENGTH),
            // De una ruta larga interesa el final: el nombre del fichero.
            file: self::isTooLong($file) ? '…'.mb_substr($file, 1 - self::MAX_LENGTH) : $file,
            line: $line === false ? null : $line,
            occurredAt: self::text($data['occurred_at'] ?? null),
            metadata: self::metadata($data['metadata'] ?? null),
            adjusted: array_keys(array_filter([
                'severity' => Severity::tryFrom($severity) === null,
                'message' => $message === '',
                'error_code' => self::isTooLong($errorCode),
                'file' => self::isTooLong($file),
                'line' => $line === false && isset($data['line']),
            ])),
        );
    }

    /**
     * Un valor que no es texto se guarda como JSON. PostgreSQL no admite el carácter NUL.
     */
    private static function text(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return self::withoutNul(is_string($value)
            ? $value
            : (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR));
    }

    /**
     * Quien lee un log espera un objeto o una lista: un valor suelto se envuelve.
     *
     * @return array<array-key, mixed>|null
     */
    private static function metadata(mixed $value): ?array
    {
        if (is_string($value)) {
            $value = $value === '' ? null : (json_decode($value, true) ?? $value);
        }

        if ($value === null) {
            return null;
        }

        return self::withoutNul(is_array($value) ? $value : ['value' => $value]);
    }

    private static function withoutNul(mixed $value): mixed
    {
        if (is_string($value)) {
            return str_replace("\0", '', $value);
        }

        if (! is_array($value)) {
            return $value;
        }

        $clean = [];
        foreach ($value as $key => $item) {
            $clean[self::withoutNul($key)] = self::withoutNul($item);
        }

        return $clean;
    }

    private static function isTooLong(?string $value): bool
    {
        return $value !== null && mb_strlen($value) > self::MAX_LENGTH;
    }
}
