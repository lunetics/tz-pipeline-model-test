<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline\Exception;

enum VerificationDefect
{
    /** Target and source no longer denote the same moment on the time axis. */
    case InstantChanged;

    /** The target does not carry the requested target zone. */
    case WrongTargetZone;
}
