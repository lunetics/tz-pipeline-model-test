<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\Enum;

/**
 * Entscheidung für eine Ortszeit, die es wegen einer Rückstellung der Uhr zweimal gibt (DST overlap,
 * core/time Gebot 7). Die Werte sind die Schreibweise auf der Kommandozeile.
 */
enum OverlapPolicy: string
{
    /** Abweisen mit AmbiguousLocalTime; Voreinstellung, weil Raten keine Fachpolitik ist. */
    case Reject = 'reject';

    /** Die erste Instanz, also noch mit dem Offset vor der Rückstellung (meist Sommerzeit). */
    case Earlier = 'earlier';

    /** Die zweite Instanz, also schon mit dem Offset nach der Rückstellung (meist Normalzeit). */
    case Later = 'later';
}
