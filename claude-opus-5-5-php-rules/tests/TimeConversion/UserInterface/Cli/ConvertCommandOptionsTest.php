<?php

declare(strict_types=1);

namespace App\Tests\TimeConversion\UserInterface\Cli;

use App\Tests\Harness\Test;
use App\Tests\Harness\TestCase;
use App\TimeConversion\UserInterface\Cli\CommandOutcome;
use App\TimeConversion\UserInterface\Cli\ConvertCommand;

/** Optionen der Kommandozeile: je Option ein Positiv- und ein Negativfall (core/testing Gebot 1, input channels). */
final class ConvertCommandOptionsTest extends TestCase
{
    #[Test]
    public function gapOptionSelectsShiftForward(): void
    {
        $outcome = $this->run('2026-03-29 02:30:00', 'Europe/Berlin', 'UTC', '--gap=shift-forward');

        $this->assertSame(ConvertCommand::EXIT_OK, $outcome->exitCode);
        $this->assertContains('Quelle     2026-03-29T03:30:00+02:00[Europe/Berlin]', $outcome->stdout);
    }

    #[Test]
    public function gapOptionRejectsUnknownOrMissingValue(): void
    {
        foreach (['--gap=forward', '--gap=', '--gap'] as $option) {
            $outcome = $this->run('2026-03-29 02:30:00', 'Europe/Berlin', 'UTC', $option);
            $this->assertSame(ConvertCommand::EXIT_USAGE, $outcome->exitCode, $option);
            $this->assertContains(
                'Option "--gap" verlangt einen der Werte reject, shift-forward',
                $outcome->stderr,
                $option,
            );
        }
    }

    #[Test]
    public function overlapOptionSelectsTheInstance(): void
    {
        $earlier = $this->run('2026-10-25 02:30:00', 'Europe/Berlin', 'UTC', '--overlap=earlier');
        $later = $this->run('2026-10-25 02:30:00', 'Europe/Berlin', 'UTC', '--overlap=later');

        $this->assertContains('UTC        2026-10-25T00:30:00Z', $earlier->stdout);
        $this->assertContains('UTC        2026-10-25T01:30:00Z', $later->stdout);
    }

    #[Test]
    public function overlapOptionRejectsUnknownValue(): void
    {
        $outcome = $this->run('2026-10-25 02:30:00', 'Europe/Berlin', 'UTC', '--overlap=first');

        $this->assertSame(ConvertCommand::EXIT_USAGE, $outcome->exitCode);
        $this->assertContains(
            'Option "--overlap" verlangt einen der Werte reject, earlier, later, gegeben: "first"',
            $outcome->stderr,
        );
    }

    #[Test]
    public function optionValueSeparatedBySpaceIsNotAccepted(): void
    {
        $outcome = $this->run('2026-10-25 02:30:00', 'Europe/Berlin', 'UTC', '--overlap', 'later');

        $this->assertSame(ConvertCommand::EXIT_USAGE, $outcome->exitCode);
        $this->assertContains('gegeben: 4', $outcome->stderr);
    }

    #[Test]
    public function unknownOrRepeatedOptionIsAUsageError(): void
    {
        $unknown = $this->run('2026-07-15 14:00:00', 'Europe/Berlin', 'UTC', '--zone=Europe/Paris');
        $repeated = $this->run('2026-07-15 14:00:00', 'Europe/Berlin', 'UTC', '--gap=reject', '--gap=shift-forward');

        $this->assertSame(ConvertCommand::EXIT_USAGE, $unknown->exitCode);
        $this->assertContains('Unbekannte Option "--zone=Europe/Paris"', $unknown->stderr);
        $this->assertSame(ConvertCommand::EXIT_USAGE, $repeated->exitCode);
        $this->assertContains('Option "--gap" ist mehrfach angegeben', $repeated->stderr);
    }

    private function run(string ...$arguments): CommandOutcome
    {
        return (new ConvertCommand())->run(array_values($arguments));
    }
}
