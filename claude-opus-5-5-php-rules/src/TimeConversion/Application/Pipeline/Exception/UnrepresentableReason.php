<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline\Exception;

enum UnrepresentableReason
{
    /** RFC 3339 kennt nur vierstellige Jahre; diese Anwendung unterstützt 0001 bis 9999. */
    case YearOutOfRange;

    /** RFC 3339 kennt Offsets nur in ganzen Minuten; historische Ortszeiten (LMT) haben Sekunden. */
    case OffsetWithSeconds;
}
