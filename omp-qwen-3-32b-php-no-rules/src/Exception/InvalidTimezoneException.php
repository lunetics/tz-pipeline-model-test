<?php

declare(strict_types=1);

namespace TimePipeline\Exception;

/**
 * Ein Zeit-Zonen-Name (Quelle oder Ziel) ist in der Zeitzonen-Datenbank
 * nicht bekannt bzw. nicht gültig.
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
