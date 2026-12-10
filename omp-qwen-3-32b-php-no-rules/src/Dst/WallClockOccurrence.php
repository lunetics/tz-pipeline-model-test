<?php

declare(strict_types=1);

namespace TimePipeline\Dst;

/**
 * Wie häufig eine Wanduhrzeit an einem Datum in einer Zeitzone
 * tatsächlich vorkommt — der DST-Befund der Pipeline.
 */
enum WallClockOccurrence: string
{
    /** Die Uhrzeit kommt genau einmal vor (Regelfall). */
    case Unique = 'unique';

    /**
     * Die Uhrzeit kommt zweimal vor (DST-Ende / Rückstellung).
     * PHP wählt einen der beiden Zeitpunkte — welcher, steht im Report.
     */
    case Ambiguous = 'ambiguous';

    /**
     * Die Uhrzeit kommt gar nicht vor (DST-Anfang / Vorstellung):
     * PHP hat sie auf die erste existente Zeit dahinter verschoben.
     */
    case Nonexistent = 'nonexistent';
}
