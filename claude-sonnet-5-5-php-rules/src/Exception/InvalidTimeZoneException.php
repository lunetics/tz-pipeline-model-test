<?php

declare(strict_types=1);

namespace App\Timezone\Exception;

final class InvalidTimeZoneException extends PipelineException
{
    public function __construct(public readonly string $given)
    {
        parent::__construct(sprintf('Unbekannte IANA-Zone: "%s" (Offsets und Abkürzungen sind keine Zonen).', $given));
    }
}
