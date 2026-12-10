<?php

declare(strict_types=1);

namespace TimePipeline\Exception;

/**
 * The raw time of the input is empty (or consists only of whitespace).
 */
final class EmptyTimestampException extends PipelineException
{
    public function __construct(string $rawTimestamp)
    {
        parent::__construct(sprintf(
            'Leere Zeiteingabe (%s) — erwartet wurde ein Zeitstempel im Format "JJJJ-MM-TT hh:mm:ss".',
            $rawTimestamp === '' ? '""' : sprintf('"%s"', $rawTimestamp),
        ));
    }
}
