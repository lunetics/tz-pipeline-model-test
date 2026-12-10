<?php

declare(strict_types=1);

namespace App\Timezone\Validation;

use App\Timezone\Exception\InvalidStageInputException;
use App\Timezone\Value\ParsedRequest;

/** Stufe 2, Eingabe: der instant trägt die benannte Quellzone, keinen festen Offset. */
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
