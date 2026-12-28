<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Database\QueryException;
use RuntimeException;
use Throwable;

/**
 * Un log que no se ha podido guardar y tiene que seguir en RabbitMQ.
 *
 * Es una QueryException porque el consumidor de shared-messaging-laravel 0.23 solo devuelve a la
 * cola esa excepción: cualquier otra la confirma y el log se pierde.
 *
 * Ni su mensaje ni el de su causa llevan datos del log: acaban en el registro de errores, que tiene
 * otros lectores y otra retención que la tabla `logs`.
 */
final class LogNotStoredException extends QueryException
{
    public static function fromQuery(QueryException $e): self
    {
        $safe = new self(
            (string) $e->getConnectionName(),
            $e->getSql(),
            [],
            new RuntimeException(self::withoutValues($e->getPrevious() ?? $e)),
        );
        $safe->code = $e->getCode();

        return $safe;
    }

    /** Un fallo ajeno a la base de datos: el mensaje también tiene que seguir en RabbitMQ. */
    public static function fromUnexpected(Throwable $e): self
    {
        return self::because(sprintf('%s: %s (%s:%d)', $e::class, self::withoutValues($e), $e->getFile(), $e->getLine()));
    }

    public static function because(string $reason): self
    {
        $safe = new self('', '', [], new RuntimeException($reason));
        $safe->message = $reason;

        return $safe;
    }

    private static function withoutValues(Throwable $e): string
    {
        // PostgreSQL cita la fila en las líneas siguientes (DETAIL, CONTEXT) y, si el valor no es
        // válido (SQLSTATE 22), también en la primera.
        $summary = explode("\n", $e->getMessage())[0];

        return (string) preg_replace('/^(SQLSTATE\[22\w{3}\]: [^:]+).*$/s', '$1', $summary);
    }
}
