<?php

declare(strict_types=1);

namespace App\Timezone\Exception;

final class InvalidStageInputException extends PipelineException
{
    public function __construct(public readonly string $stage, public readonly string $reason)
    {
        parent::__construct(sprintf('Stufe %s: ungültige Eingabe — %s', $stage, $reason));
    }
}
