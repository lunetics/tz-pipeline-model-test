<?php

declare(strict_types=1);

namespace App\Timezone\Stage;

use App\Timezone\Validation\ParsedRequestValidator;
use App\Timezone\Value\ConvertedInstant;
use App\Timezone\Value\ParsedRequest;

/** Stage 2: read the same instant in the target zone (the time axis stays, the wall-clock time changes). */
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
