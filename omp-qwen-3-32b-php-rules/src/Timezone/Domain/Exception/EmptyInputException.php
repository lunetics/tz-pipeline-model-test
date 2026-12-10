<?php

declare(strict_types=1);

namespace App\Timezone\Domain\Exception;

/**
 * Ein Pflichtwert der Eingabe ist leer (Zeitstempel oder Zonenname).
 */
final class EmptyInputException extends PipelineException
{
    public function __construct(string $field, ?\Throwable $previous = null)
    {
        parent::__construct(sprintf('Eingabe „%s" ist leer.', $field), 0, $previous);
    }
}
