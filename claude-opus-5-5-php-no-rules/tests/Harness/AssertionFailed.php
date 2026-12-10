<?php

declare(strict_types=1);

namespace TzPipeline\Tests\Harness;

use Exception;

/** Signalisiert eine fehlgeschlagene Zusicherung (≠ unerwartete Exception im Testcode). */
final class AssertionFailed extends Exception
{
}
