<?php

declare(strict_types=1);

namespace App\Timezone\Domain\Exception;

/**
 * Gemeinsame Basis der Pipeline-Fehler: Jeder Stufenfehler ist typisiert und
 * an der Boundary als PipelineException fangbar — kein stilles Schlucken.
 */
abstract class PipelineException extends \RuntimeException
{
}
