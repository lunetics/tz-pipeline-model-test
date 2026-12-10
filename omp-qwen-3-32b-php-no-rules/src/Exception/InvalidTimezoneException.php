<?php

declare(strict_types=1);

namespace TimePipeline\Exception;

/**
 * A time zone name (source or target) is not known or not valid in
 * the timezone database.
 */
final class InvalidTimezoneException extends PipelineException
{
    public readonly string $zoneName;

    public function __construct(string $zoneName)
    {
        $this->zoneName = $zoneName;
        parent::__construct(sprintf('Unbekannte oder ungültige Zeitzone: "%s".', $zoneName));
    }
}
