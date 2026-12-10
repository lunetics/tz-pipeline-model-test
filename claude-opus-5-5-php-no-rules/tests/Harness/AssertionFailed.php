<?php

declare(strict_types=1);

namespace TzPipeline\Tests\Harness;

use Exception;

/** Signals a failed assertion (≠ unexpected exception in test code). */
final class AssertionFailed extends Exception
{
}
