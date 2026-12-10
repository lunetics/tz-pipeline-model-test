<?php

declare(strict_types=1);

namespace App\Timezone\Exception;

/** DST overlap: Die wall-clock time kommt in der Zone doppelt vor (Rückstellung der Uhr). */
final class AmbiguousLocalTimeException extends PipelineException
{
    public function __construct(public readonly string $timestamp, public readonly string $zone)
    {
        parent::__construct(sprintf(
            '"%s" ist in %s mehrdeutig (DST overlap); Eingabe mit Offset angeben.',
            $timestamp,
            $zone,
        ));
    }
}
