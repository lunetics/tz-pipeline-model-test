<?php

declare(strict_types=1);

namespace App\Timezone\Domain\Exception;

/**
 * A required value of the input is empty (timestamp or zone name).
 */
final class EmptyInputException extends PipelineException
{
    public function __construct(string $field, ?\Throwable $previous = null)
    {
        parent::__construct(sprintf('Eingabe „%s" ist leer.', $field), 0, $previous);
    }
}
