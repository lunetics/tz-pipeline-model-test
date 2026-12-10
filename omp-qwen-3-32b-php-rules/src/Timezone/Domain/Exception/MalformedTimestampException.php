<?php

declare(strict_types=1);

namespace App\Timezone\Domain\Exception;

/**
 * The timestamp string has no valid form or cannot be read as a
 * date; the platform's cause stays preserved on previous.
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
