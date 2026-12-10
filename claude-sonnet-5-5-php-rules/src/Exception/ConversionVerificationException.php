<?php

declare(strict_types=1);

namespace App\Timezone\Exception;

final class ConversionVerificationException extends PipelineException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct(sprintf('Ergebnisprüfung fehlgeschlagen: %s', $reason));
    }
}
