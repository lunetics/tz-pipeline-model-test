<?php

declare(strict_types=1);

namespace App\Timezone\Exception;

/** Basis aller erwartbaren Pipeline-Fehler; die Boundary fängt genau diese Klasse. */
abstract class PipelineException extends \RuntimeException
{
}
