<?php

declare(strict_types=1);

namespace App\TimeConversion\Domain\Exception;

use App\TimeConversion\Domain\Enum\InputField;

final class EmptyInput extends InvalidInput
{
    public function __construct(
        public readonly InputField $field,
    ) {
        parent::__construct(sprintf('%s ist leer.', $field->label()));
    }
}
