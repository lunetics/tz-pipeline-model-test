<?php

declare(strict_types=1);

namespace App\Timezone\Stage;

use App\Timezone\Validation\ParsedRequestValidator;
use App\Timezone\Value\ConvertedInstant;
use App\Timezone\Value\ParsedRequest;

/** Stufe 2: denselben instant in der Zielzone lesen (Zeitachse bleibt, wall-clock time ändert sich). */
final readonly class ConvertZoneStage
{
    public function __construct(private ParsedRequestValidator $validator = new ParsedRequestValidator())
    {
    }

    public function __invoke(ParsedRequest $input): ConvertedInstant
    {
        $this->validator->validate($input);

        return new ConvertedInstant(
            $input->instant,
            $input->instant->setTimezone($input->targetZone->toDateTimeZone()),
            $input->targetZone,
        );
    }
}
