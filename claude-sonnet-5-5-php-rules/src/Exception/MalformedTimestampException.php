<?php

declare(strict_types=1);

namespace App\Timezone\Exception;

final class MalformedTimestampException extends PipelineException
{
    public function __construct(public readonly string $given)
    {
        parent::__construct(sprintf(
            'Zeitstempel "%s" nicht lesbar; erwartet "Y-m-d\TH:i:s", "Y-m-d H:i:s" oder "Y-m-d\TH:i:s" mit Offset/Z.',
            $given,
        ));
    }
}
