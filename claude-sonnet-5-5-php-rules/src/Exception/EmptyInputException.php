<?php

declare(strict_types=1);

namespace App\Timezone\Exception;

final class EmptyInputException extends PipelineException
{
    public function __construct(public readonly string $field)
    {
        parent::__construct(sprintf('Eingabe "%s" ist leer.', $field));
    }
}
