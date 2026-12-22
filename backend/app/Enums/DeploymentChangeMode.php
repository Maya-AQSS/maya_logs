<?php

declare(strict_types=1);

namespace App\Enums;

/** Qué hace el agente de un entorno con los cambios que se le piden desde el panel. Si no admite ninguno, no lo informa. */
enum DeploymentChangeMode: string
{
    case Real = 'real';
    /** Solo calcula qué cambiaría. */
    case Rehearsal = 'rehearsal';
}
