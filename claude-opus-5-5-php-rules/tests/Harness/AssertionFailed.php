<?php

declare(strict_types=1);

namespace App\Tests\Harness;

/** An expectation is not met; the runner evaluates only this class as failure, everything else as Error. */
final class AssertionFailed extends \RuntimeException {}
