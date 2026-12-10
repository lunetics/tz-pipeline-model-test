<?php

declare(strict_types=1);

namespace App\Timezone\Domain\Exception;

/**
 * Der Zeitstempel-String hat keine gültige Form oder lässt sich nicht als
 * Datum lesen; die Ursache der Plattform bleibt an previous erhalten.
 */
final class MalformedTimestampException extends PipelineException
{
    public function __construct(string $value, string $reason = '', ?\Throwable $previous = null)
    {
        $message = sprintf('Zeitstempel „%s" ist ungültig.', $value);
        if ($reason !== '') {
            $message .= ' ' . $reason;
        }

        parent::__construct($message, 0, $previous);
    }
}
