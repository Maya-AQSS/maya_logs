<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\LogIngestionService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Maya\Messaging\Console\ConsumeQueueCommand;
use Maya\Messaging\Support\AmqpConsumer;
use PhpAmqpLib\Message\AMQPMessage;

/**
 * Consumidor de logs.ingest sobre la base compartida ConsumeQueueCommand
 * (shared-messaging-laravel). LogIngestionService solo lanza dos excepciones:
 *   - UnrecoverableIngestionException → ACK/drop (aplicación vacía o desconocida)
 *   - LogNotStoredException → el mensaje sigue en RabbitMQ (reintento o DLQ)
 */
#[Description('Consume logs.ingest from RabbitMQ and persist each log in the logs table')]
#[Signature('logs:consume {--queue= : Queue name (defaults to messaging.queues.logs_ingest config)}')]
class ConsumeLogs extends ConsumeQueueCommand
{
    public function __construct(private readonly LogIngestionService $service)
    {
        parent::__construct();
    }

    public function queueName(): string
    {
        return (string) ($this->option('queue') ?: config('messaging.queues.logs_ingest', 'logs.ingest'));
    }

    public function ingest(array $payload, AMQPMessage $message): void
    {
        $this->service->ingest($payload);
    }

    public function handle(AmqpConsumer $consumer): int
    {
        // Precarga el mapa slug→application_id antes de consumir. Un slug que no esté (una
        // aplicación dada de alta después, p. ej. odoo) hace que LogIngestionService lo recargue:
        // no hace falta reiniciar el worker.
        $this->service->loadApplicationMap();

        return parent::handle($consumer);
    }
}
