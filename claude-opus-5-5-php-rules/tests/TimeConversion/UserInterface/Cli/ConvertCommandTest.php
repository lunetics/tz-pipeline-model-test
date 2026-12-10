<?php

declare(strict_types=1);

namespace App\Tests\TimeConversion\UserInterface\Cli;

use App\Tests\Harness\Test;
use App\Tests\Harness\TestCase;
use App\TimeConversion\UserInterface\Cli\CommandOutcome;
use App\TimeConversion\UserInterface\Cli\ConvertCommand;

/** The command line channel: positional arguments, exit codes, error output. */
final class ConvertCommandTest extends TestCase
{
    #[Test]
    public function convertsWithThreePositionalArguments(): void
    {
        $outcome = $this->run('2026-12-31 23:30:00', 'Europe/Berlin', 'Asia/Tokyo');

        $this->assertSame(ConvertCommand::EXIT_OK, $outcome->exitCode);
        $this->assertContains('Ziel       2027-01-01T07:30:00+09:00[Asia/Tokyo]', $outcome->stdout);
        $this->assertContains('UTC        2026-12-31T22:30:00Z', $outcome->stdout);
        $this->assertContains('Folgetag (+1 Kalendertag)', $outcome->stdout);
        $this->assertSame('', $outcome->stderr);
    }

    #[Test]
    public function wrongNumberOfPositionalArgumentsIsAUsageError(): void
    {
        $outcome = $this->run('2026-07-15 14:00:00', 'Europe/Berlin');

        $this->assertSame(ConvertCommand::EXIT_USAGE, $outcome->exitCode);
        $this->assertContains('gegeben: 2', $outcome->stderr);
        $this->assertContains('Aufruf: php demo.php', $outcome->stderr);
        $this->assertSame('', $outcome->stdout);
    }

    #[Test]
    public function conversionFailureExitsWithOneAndNamesStepAndType(): void
    {
        $outcome = $this->run('2026-07-15 14:00:00', 'Europe/Berlin', 'Mars/Olympus');

        $this->assertSame(ConvertCommand::EXIT_CONVERSION_FAILED, $outcome->exitCode);
        $this->assertContains('Abbruch in Stufe 1 „Eingabe validieren“ [InvalidTimeZone]', $outcome->stderr);
        $this->assertSame('', $outcome->stdout);
    }

    #[Test]
    public function emptyArgumentReachesThePipelineAndIsReportedAsEmpty(): void
    {
        $outcome = $this->run('', 'Europe/Berlin', 'UTC');

        $this->assertSame(ConvertCommand::EXIT_CONVERSION_FAILED, $outcome->exitCode);
        $this->assertContains('[EmptyInput]', $outcome->stderr);
        $this->assertContains('Zeitstempel ist leer.', $outcome->stderr);
    }

    #[Test]
    public function negativeOffsetAsZoneIsAPositionalArgumentNotAnOption(): void
    {
        $outcome = $this->run('2026-07-15 14:00:00', '-05:00', 'UTC');

        $this->assertSame(ConvertCommand::EXIT_CONVERSION_FAILED, $outcome->exitCode);
        $this->assertContains('fester Offset ohne Umstellungsregeln', $outcome->stderr);
    }

    private function run(string ...$arguments): CommandOutcome
    {
        return (new ConvertCommand())->run(array_values($arguments));
    }
}
