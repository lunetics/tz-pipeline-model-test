<?php

declare(strict_types=1);

namespace App\TimeConversion\UserInterface\Cli;

use App\TimeConversion\Application\Pipeline\FormattedConversion;
use App\TimeConversion\Domain\Exception\TimeConversionFailed;

/** Human-readable rendering for the console; stage 4 writes the values themselves. */
final readonly class ConversionRenderer
{
    private const int SECONDS_PER_HOUR = 3600;
    private const int SECONDS_PER_MINUTE = 60;

    public function render(FormattedConversion $result): string
    {
        $rows = [
            'Eingabe' => $result->requestedWallClock . ' (Ortszeit der Quellzone)',
            'Deutung' => $result->resolution->label(),
            'Quelle' => $result->source,
            'Ziel' => $result->target,
            'UTC' => $result->instantUtc,
            'Datum' => self::describeDayShift($result->calendarDayShift),
            'Versatz' => self::formatOffsetDifference($result->offsetDifferenceSeconds) . ' (Ziel gegenüber Quelle)',
        ];

        $lines = [];
        foreach ($rows as $label => $value) {
            $lines[] = sprintf('  %-10s %s', $label, $value);
        }

        return implode("\n", $lines) . "\n";
    }

    public function renderFailure(TimeConversionFailed $failure): string
    {
        $step = $failure->step();

        return sprintf(
            "  Abbruch in Stufe %d „%s“ [%s]:\n  %s\n",
            $step->number(),
            $step->label(),
            basename(str_replace(search: '\\', replace: '/', subject: $failure::class)),
            $failure->getMessage(),
        );
    }

    private static function describeDayShift(int $days): string
    {
        return match (true) {
            $days === 0 => 'gleicher Kalendertag',
            $days === 1 => 'Folgetag (+1 Kalendertag)',
            $days === -1 => 'Vortag (−1 Kalendertag)',
            default => sprintf('%s%d Kalendertage', $days < 0 ? '−' : '+', abs($days)),
        };
    }

    private static function formatOffsetDifference(int $seconds): string
    {
        $magnitude = abs($seconds);

        return sprintf(
            '%s%02d:%02d',
            $seconds < 0 ? '−' : '+',
            intdiv($magnitude, self::SECONDS_PER_HOUR),
            intdiv($magnitude % self::SECONDS_PER_HOUR, self::SECONDS_PER_MINUTE),
        );
    }
}
