<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline\Exception;

enum VerificationDefect
{
    /** Ziel und Quelle bezeichnen nicht mehr denselben Moment auf der Zeitachse. */
    case InstantChanged;

    /** Das Ziel trägt nicht die angefragte Zielzone. */
    case WrongTargetZone;
}
