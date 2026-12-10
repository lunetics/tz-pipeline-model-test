<?php

declare(strict_types=1);

namespace TzPipeline\Model;

/** Ergebnis der Auflösung einer Ortszeit; wird bis zur Ausgabe mitgeführt. */
enum LocalTimeKind: string
{
    /** Die Ortszeit existiert genau einmal. */
    case Unique = 'unique';
    /** Mehrdeutig; per Policy wurde der frühere Zeitpunkt gewählt. */
    case AmbiguousEarlier = 'ambiguous-earlier';
    /** Mehrdeutig; per Policy wurde der spätere Zeitpunkt gewählt. */
    case AmbiguousLater = 'ambiguous-later';

    public function isAmbiguous(): bool
    {
        return $this !== self::Unique;
    }
}
