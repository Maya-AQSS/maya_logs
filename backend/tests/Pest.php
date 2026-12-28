<?php

use Illuminate\Support\Facades\DB;
use Maya\Messaging\Publishers\AuditPublisher;
use Maya\Messaging\Support\AmqpConnectionFactory;
use Maya\Messaging\Support\AmqpConsumer;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AbstractConnection;
use PhpAmqpLib\Message\AMQPMessage;

uses(Tests\TestCase::class)->in('Feature');

function seedLogsLoginForTests(): void
{
    DB::table('user_resolved_permissions')->insert([
        'user_id'         => test()->userId,
        'permission_slug' => 'logs.login',
    ]);
}

function grantLogsPermission(string $slug): void
{
    DB::table('user_resolved_permissions')->insert([
        'user_id'         => test()->userId,
        'permission_slug' => $slug,
    ]);
}

/** Permisos habituales para tests de controladores (middleware + policies vía FDW local). */
function grantLogsControllerPermissions(): void
{
    seedLogsLoginForTests();
    foreach ([
        'logs.index',
        'logs.show',
        'logs.update',
        'archived-logs.update',
        'archived-logs.delete',
        'archived-logs.comment.delete',
    ] as $slug) {
        grantLogsPermission($slug);
    }
}

/**
 * Sustituye la publicación en maya.audit y devuelve lo que se va publicando.
 *
 * @return ArrayObject<int, array{entity: string, action: string, user: string, previous: ?array, new: ?array}>
 */
function recordAudits(): ArrayObject
{
    $audits = new ArrayObject;
    test()->mock(AuditPublisher::class)->shouldReceive('publish')->andReturnUsing(
        // Mockery convierte los argumentos con nombre en posiciones.
        function ($app, $entity, $id, $action, $user, $block = null, $previous = null, $new = null) use ($audits): void {
            $audits->append(compact('entity', 'action', 'user', 'previous', 'new'));
        },
    );

    return $audits;
}

/**
 * Pasa cuerpos de mensaje por `logs:consume` y el AmqpConsumer de verdad, con el canal simulado.
 *
 * Lo que no está en `ack` ni en `dlq` sigue en RabbitMQ: la 0.23 de shared-messaging-laravel lo
 * devuelve a la cola (`requeue`) y la siguiente lo deja sin confirmar hasta el próximo intento.
 *
 * @param  list<array<string, mixed>|string>  $messages  un texto viaja tal cual
 * @param  ?Closure(int): void  $before  se llama antes de entregar cada mensaje
 * @return array{ack: int, requeue: int, dlq: int}
 */
function consumeLogMessages(array $messages, ?Closure $before = null): array
{
    $result = ['ack' => 0, 'requeue' => 0, 'dlq' => 0];
    $deliver = null;

    $channel = Mockery::mock(AMQPChannel::class);
    $channel->shouldReceive('basic_qos', 'close');
    $channel->shouldReceive('basic_consume')->andReturnUsing(function (...$args) use (&$deliver): void {
        $deliver = $args['callback'] ?? $args[6];
    });
    $channel->shouldReceive('is_consuming')->andReturnUsing(function () use (&$deliver, $channel, $messages, $before): bool {
        foreach ($messages as $i => $body) {
            $before?->__invoke($i);
            $message = new AMQPMessage(is_string($body) ? $body : json_encode($body));
            $message->setChannel($channel);
            $message->setDeliveryInfo($i + 1, false, 'maya.logs', 'app.high');
            $deliver($message);
        }

        return false;
    });
    $channel->shouldReceive('basic_ack')->andReturnUsing(function () use (&$result): void {
        $result['ack']++;
    });
    $channel->shouldReceive('basic_nack')->andReturnUsing(function ($tag, $multiple = false, $requeue = false) use (&$result): void {
        $result[$requeue ? 'requeue' : 'dlq']++;
    });

    $connection = Mockery::mock(AbstractConnection::class);
    $connection->shouldReceive('channel')->andReturn($channel);
    $factory = Mockery::mock(AmqpConnectionFactory::class);
    $factory->shouldReceive('connection')->andReturn($connection);
    app()->instance(AmqpConsumer::class, new AmqpConsumer($factory));

    test()->artisan('logs:consume')->run();

    return $result;
}

/**
 * Un fichero de configuración, leído con estas variables de entorno: así la prueba no depende de las
 * del contenedor de desarrollo. Con null, la variable no existe.
 *
 * @param  array<string, string|null>  $variables
 * @return array<string, mixed>
 */
function configWithEnv(string $file, array $variables): array
{
    $before = [$_SERVER, $_ENV];
    $process = array_map(getenv(...), array_combine(array_keys($variables), array_keys($variables)));

    foreach ($variables as $name => $value) {
        unset($_SERVER[$name], $_ENV[$name]);
        putenv($name);
        if ($value !== null) {
            $_SERVER[$name] = $value;
        }
    }

    try {
        return require config_path("{$file}.php");
    } finally {
        [$_SERVER, $_ENV] = $before;
        foreach ($process as $name => $value) {
            putenv($value === false ? $name : "{$name}={$value}");
        }
    }
}
