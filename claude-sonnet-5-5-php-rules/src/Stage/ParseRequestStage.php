<?php

declare(strict_types=1);

namespace App\Timezone\Stage;

use App\Timezone\Parsing\TimestampReader;
use App\Timezone\Validation\RawRequestValidator;
use App\Timezone\Value\ParsedRequest;
use App\Timezone\Value\RawRequest;
use App\Timezone\Value\ZoneId;

/** Stufe 1: Eingabe validieren und in einen instant der Quellzone überführen. */
final readonly class ParseRequestStage
{
    public function __construct(
        private RawRequestValidator $validator = new RawRequestValidator(),
        private TimestampReader $reader = new TimestampReader(),
    ) {
    }

    public function __invoke(RawRequest $input): ParsedRequest
    {
        $this->validator->validate($input);
        $source = ZoneId::fromString($input->sourceZone, 'sourceZone');
        $target = ZoneId::fromString($input->targetZone, 'targetZone');

        return new ParsedRequest($this->reader->read($input->timestamp, $source), $source, $target);
    }
}
