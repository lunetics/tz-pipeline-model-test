<?php

declare(strict_types=1);

namespace App\Tests\Harness;

/** Marks a public method of a TestCase subclass as a test. */
#[\Attribute(\Attribute::TARGET_METHOD)]
final class Test {}
