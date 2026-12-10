<?php

declare(strict_types=1);

namespace App\Timezone\Validation;

use App\Timezone\Exception\InvalidStageInputException;
use App\Timezone\Value\ConvertedInstant;

/** Stufe 3, Eingabe: das Ziel trägt die angeforderte benannte Zone. */
final class ConvertedInstantValidator
{
    public function validate(ConvertedInstant $input): void
    {
        $carried = $input->target->getTimezone()->getName();
        if ($carried !== $input->targetZone->name) {
            throw new InvalidStageInputException('VerifyConversion', sprintf(
                'Ziel trägt "%s", angefordert war "%s".',
                $carried,
                $input->targetZone->name,
            ));
        }
    }
}
