<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Database\QueryException;
use RuntimeException;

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
        // PostgreSQL cita la fila en las líneas siguientes (DETAIL, CONTEXT) y, si el valor no es
        // válido (SQLSTATE 22), también en la primera.
        $summary = explode("\n", ($e->getPrevious() ?? $e)->getMessage())[0];
        $summary = (string) preg_replace('/^(SQLSTATE\[22\w{3}\]: [^:]+).*$/s', '$1', $summary);

        $safe = new self((string) $e->getConnectionName(), $e->getSql(), [], new RuntimeException($summary));
        $safe->code = $e->getCode();

        return $safe;
    }
}
