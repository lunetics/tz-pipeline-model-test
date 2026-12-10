<?php

declare(strict_types=1);

namespace App\Timezone\Domain\Exception;

/**
 * Der Zonenname ist kein bekannter Zeitzonen-Name (weder IANA noch fester Offset).
 */
final class UnknownTimeZoneException extends PipelineException
{
    public function __construct(string $zone, ?\Throwable $previous = null)
    {
        parent::__construct(sprintf('Unbekannte Zeitzone „%s".', $zone), 0, $previous);
    }
}
