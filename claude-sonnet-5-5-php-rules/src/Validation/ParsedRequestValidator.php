<?php

declare(strict_types=1);

namespace App\Timezone\Validation;

use App\Timezone\Exception\InvalidStageInputException;
use App\Timezone\Value\ParsedRequest;

/** Stage 2, input: the instant carries the named source zone, not a fixed offset. */
final class ParsedRequestValidator
{
    public function validate(ParsedRequest $input): void
    {
        $carried = $input->instant->getTimezone()->getName();
        if ($carried !== $input->sourceZone->name) {
            throw new InvalidStageInputException('ConvertZone', sprintf(
                'instant trägt "%s", erwartet benannte Zone "%s" (ein Offset ist keine Zone).',
                $carried,
                $input->sourceZone->name,
            ));
        }
    }
}
