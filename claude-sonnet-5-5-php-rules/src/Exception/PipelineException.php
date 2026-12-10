<?php

declare(strict_types=1);

namespace App\Timezone\Exception;

/** Base of all expected pipeline errors; the boundary catches exactly this class. */
abstract class PipelineException extends \RuntimeException
{
}
