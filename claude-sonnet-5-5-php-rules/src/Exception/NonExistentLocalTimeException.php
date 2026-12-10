<?php

declare(strict_types=1);

namespace App\Timezone\Exception;

/** DST gap: Die wall-clock time gibt es in der Zone nicht (Vorstellung der Uhr). */
final class NonExistentLocalTimeException extends PipelineException
{
    public function __construct(public readonly string $timestamp, public readonly string $zone)
    {
        parent::__construct(sprintf('"%s" existiert in %s nicht (DST gap).', $timestamp, $zone));
    }
}
