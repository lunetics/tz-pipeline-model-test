<?php

declare(strict_types=1);

/*
 * Test-Einstieg: php tests.php [Namensfilter]
 * Exit-Code 0 = alle Tests grün, 1 = mindestens ein Fehlschlag.
 */

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/tests/Harness/AssertionFailed.php';
require __DIR__ . '/tests/Harness/Assert.php';
require __DIR__ . '/tests/Harness/TestSuite.php';

use TzPipeline\Tests\Harness\TestSuite;

$suite = new TestSuite();

$testFiles = [
    'tests/LocalDateTimeParserTest.php',
    'tests/LocalTimeResolverTest.php',
    'tests/InputValidationStageTest.php',
    'tests/ZoneConversionStageTest.php',
    'tests/ResultVerificationStageTest.php',
    'tests/OutputFormattingStageTest.php',
    'tests/TimezonePipelineTest.php',
];
foreach ($testFiles as $file) {
    /** @var Closure(TestSuite): void $register */
    $register = require __DIR__ . '/' . $file;
    $register($suite);
}

exit($suite->run($argv[1] ?? '') ? 0 : 1);
