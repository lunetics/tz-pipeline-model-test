<?php

declare(strict_types=1);

namespace App\Timezone\Exception;

final class OffsetMismatchException extends PipelineException
{
    public function __construct(public readonly string $timestamp, public readonly string $zone)
    {
        parent::__construct(sprintf('Offset von "%s" passt nicht zur Quellzone %s zu diesem Zeitpunkt.', $timestamp, $zone));
    }
}
