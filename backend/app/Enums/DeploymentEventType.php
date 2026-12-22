<?php

declare(strict_types=1);

namespace App\Enums;

enum DeploymentEventType: string
{
    case Deployed = 'deployed';
    case Failed = 'failed';
    case Recovered = 'recovered';
}
