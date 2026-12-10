<?php

declare(strict_types=1);

namespace App\Timezone\Domain\Exception;

/**
 * Common base of the pipeline errors: every stage error is typed and
 * catchable at the boundary as PipelineException — no silent swallowing.
 */
abstract class PipelineException extends \RuntimeException
{
}
