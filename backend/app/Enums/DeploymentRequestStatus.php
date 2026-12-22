<?php

declare(strict_types=1);

namespace App\Enums;

enum DeploymentRequestStatus: string
{
    /** Apuntada: el agente aún no la ha recogido. */
    case Pending = 'pending';
    case Running = 'running';
    case Done = 'done';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    /** @return list<self> */
    public static function open(): array
    {
        return [self::Pending, self::Running];
    }

    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }
}
