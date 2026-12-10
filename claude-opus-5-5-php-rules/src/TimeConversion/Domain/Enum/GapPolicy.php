<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\Enum;

/**
 * Entscheidung für eine Ortszeit, die es wegen einer Vorstellung der Uhr nicht gibt (DST gap,
 * core/time Gebot 7). Die Werte sind die Schreibweise auf der Kommandozeile.
 */
enum GapPolicy: string
{
    /** Abweisen mit NonexistentLocalTime; Voreinstellung, weil Raten keine Fachpolitik ist. */
    case Reject = 'reject';

    /** Um die Länge der Lücke vorwärts verschieben: 02:30 in der Lücke [02:00, 03:00) wird 03:30. */
    case ShiftForward = 'shift-forward';
}
