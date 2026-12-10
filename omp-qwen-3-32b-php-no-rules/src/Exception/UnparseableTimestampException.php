<?php

declare(strict_types=1);

namespace TimePipeline\Exception;

/**
 * The raw time string does not fit the input format — or would be
 * silently normalized during parsing (date overflow, hour 25,
 * leap second, non-canonical spelling).
 */
final class UnparseableTimestampException extends PipelineException
{
    public readonly string $rawTimestamp;
    public readonly string $format;

    public function __construct(string $rawTimestamp, string $format, string $reason = '')
    {
        $this->rawTimestamp = $rawTimestamp;
        $this->format = $format;
        parent::__construct(sprintf(
            'Zeitstempel "%s" passt nicht zum Format "%s"%s.',
            $rawTimestamp,
            $format,
            $reason !== '' ? ' — ' . $reason : '',
        ));
    }
}
