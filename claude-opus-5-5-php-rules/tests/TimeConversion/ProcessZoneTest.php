<?php

declare(strict_types=1);

namespace App\Tests\TimeConversion;

use App\Tests\Harness\Test;
use App\Tests\Harness\TestCase;
use App\TimeConversion\Application\Pipeline\ConversionRequest;
use App\TimeConversion\Application\Pipeline\TimeZoneConversionPipeline;
use App\TimeConversion\Domain\Enum\GapPolicy;
use App\TimeConversion\Domain\Service\LocalDateTimeParser;

/**
 * core/time Gebot 4: Die Prozesszone ist UTC, und kein Ergebnis hängt von ihr ab – auch nicht, wenn
 * eine andere Zone als Prozesszone gesetzt ist.
 */
final class ProcessZoneTest extends TestCase
{
    private const array FOREIGN_PROCESS_ZONES = ['Pacific/Kiritimati', 'America/Santiago', 'Europe/Berlin'];

    #[Test]
    public function bootstrapSetsTheProcessZoneToUtc(): void
    {
        $this->assertSame('UTC', date_default_timezone_get());
    }

    #[Test]
    public function pipelineResultDoesNotDependOnTheProcessZone(): void
    {
        $requests = [
            new ConversionRequest('2026-03-29 02:30:00', 'Europe/Berlin', 'America/New_York', GapPolicy::ShiftForward),
            new ConversionRequest('2026-12-31 23:30:00', 'Europe/Berlin', 'Asia/Tokyo'),
            new ConversionRequest('2026-09-06 01:00:00', 'America/Santiago', 'UTC'),
        ];
        $pipeline = new TimeZoneConversionPipeline();

        foreach ($requests as $request) {
            $expected = $pipeline->run($request);
            foreach (self::FOREIGN_PROCESS_ZONES as $processZone) {
                $actual = $this->underProcessZone($processZone, static fn() => $pipeline->run($request));
                $this->assertSame($expected->source, $actual->source, $processZone);
                $this->assertSame($expected->target, $actual->target, $processZone);
                $this->assertSame($expected->instantUtc, $actual->instantUtc, $processZone);
                $this->assertSame($expected->calendarDayShift, $actual->calendarDayShift, $processZone);
            }
        }
    }

    #[Test]
    public function parsingDoesNotDependOnTheProcessZone(): void
    {
        $parser = new LocalDateTimeParser();
        $expected = $parser->parse('2026-03-29 02:30:00')->wallClockSeconds();

        foreach (self::FOREIGN_PROCESS_ZONES as $processZone) {
            $actual = $this->underProcessZone($processZone, static fn() => $parser
                ->parse('2026-03-29 02:30:00')
                ->wallClockSeconds());
            $this->assertSame($expected, $actual, $processZone);
        }
    }

    /**
     * @template T
     *
     * @param \Closure(): T $action
     *
     * @return T
     */
    private function underProcessZone(string $zone, \Closure $action): mixed
    {
        $previous = date_default_timezone_get();
        date_default_timezone_set($zone);
        try {
            return $action();
        } finally {
            date_default_timezone_set($previous);
        }
    }
}
