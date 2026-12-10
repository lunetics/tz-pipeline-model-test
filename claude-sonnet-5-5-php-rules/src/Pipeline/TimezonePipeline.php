<?php

declare(strict_types=1);

namespace App\Timezone\Pipeline;

use App\Timezone\Stage\ConvertZoneStage;
use App\Timezone\Stage\ParseRequestStage;
use App\Timezone\Stage\RenderStage;
use App\Timezone\Stage\VerifyConversionStage;
use App\Timezone\Value\RawRequest;
use App\Timezone\Value\RenderedOutput;

/** Die Standardkette: validieren/lesen → umformen → prüfen → ausgeben. */
final class TimezonePipeline
{
    /** @return Pipeline<RawRequest, RenderedOutput> */
    public static function create(): Pipeline
    {
        return Pipeline::from(new ParseRequestStage())
            ->then(new ConvertZoneStage())
            ->then(new VerifyConversionStage())
            ->then(new RenderStage());
    }
}
