<?php

declare(strict_types=1);

namespace App\Timezone\Domain\Exception;

/**
 * The zone name is not a known timezone name (neither IANA nor fixed offset).
 */
final class UnknownTimeZoneException extends PipelineException
{
    public function __construct(string $zone, ?\Throwable $previous = null)
    {
        parent::__construct(sprintf('Unbekannte Zeitzone „%s".', $zone), 0, $previous);
    }
}
