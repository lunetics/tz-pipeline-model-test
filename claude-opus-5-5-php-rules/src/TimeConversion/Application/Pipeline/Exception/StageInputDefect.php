<?php

declare(strict_types=1);

namespace App\TimeConversion\Application\Pipeline\Exception;

enum StageInputDefect
{
    /** Der Quell-instant trägt nicht die deklarierte Quellzone (etwa einen festen Offset). */
    case SourceZoneMismatch;

    /** Die Ortszeit des Quell-instants passt nicht zur angefragten Ortszeit und der festgehaltenen Wahl. */
    case WallClockMismatch;
}
