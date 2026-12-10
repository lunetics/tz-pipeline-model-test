<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline\Exception;

enum StageInputDefect
{
    /** The source instant does not carry the declared source zone (e.g. a fixed offset). */
    case SourceZoneMismatch;

    /** The wall clock of the source instant does not match the requested wall clock and the recorded choice. */
    case WallClockMismatch;
}
