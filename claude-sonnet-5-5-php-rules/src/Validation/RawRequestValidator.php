<?php

declare(strict_types=1);

namespace App\Timezone\Validation;

use App\Timezone\Exception\EmptyInputException;
use App\Timezone\Exception\InvalidTimeZoneException;
use App\Timezone\Value\RawRequest;
use App\Timezone\Value\ZoneId;

/** Stufe 1, Eingabe: nichts leer, beide Zonen sind IANA-Zonen. */
final class RawRequestValidator
{
    public function validate(RawRequest $input): void
    {
        foreach (['timestamp' => $input->timestamp, 'sourceZone' => $input->sourceZone, 'targetZone' => $input->targetZone] as $field => $value) {
            if (trim($value) === '') {
                throw new EmptyInputException($field);
            }
        }
        foreach ([$input->sourceZone, $input->targetZone] as $zone) {
            if (!ZoneId::isKnown($zone)) {
                throw new InvalidTimeZoneException($zone);
            }
        }
    }
}
