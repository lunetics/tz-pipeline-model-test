<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline\Exception;

enum UnrepresentableReason
{
    /** RFC 3339 knows only four-digit years; this application supports 0001 to 9999. */
    case YearOutOfRange;

    /** RFC 3339 knows offsets only in whole minutes; historical wall clocks (LMT) have seconds. */
    case OffsetWithSeconds;
}
