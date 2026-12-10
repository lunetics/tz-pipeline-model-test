<?php

declare(strict_types=1);

namespace App\Timezone\Stage;

use App\Timezone\Validation\VerifiedConversionValidator;
use App\Timezone\Value\RenderedOutput;
use App\Timezone\Value\VerifiedConversion;

/** Stufe 4: ausgeben — Ortszeit mit Offset und Zonenname, dazu der instant kanonisch als UTC mit Z. */
final readonly class RenderStage
{
    public function __construct(private VerifiedConversionValidator $validator = new VerifiedConversionValidator())
    {
    }

    public function __invoke(VerifiedConversion $input): RenderedOutput
    {
        $this->validator->validate($input);

        return new RenderedOutput(
            $input->target->format('Y-m-d\TH:i:sP'),
            $input->targetZone->name,
            $input->target->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            $input->dayShift,
        );
    }
}
