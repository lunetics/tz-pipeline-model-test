<?php

declare(strict_types=1);

use TzPipeline\Error\ErrorCode;
use TzPipeline\Error\InputValidationException;
use TzPipeline\Tests\Harness\Assert;
use TzPipeline\Tests\Harness\TestSuite;
use TzPipeline\Time\LocalDateTimeParser;

return static function (TestSuite $suite): void {
    $parser = new LocalDateTimeParser();
    $parse = static fn (string $input): Closure => static fn () => $parser->parse($input);

    $suite->add('Parser: vollständiger Zeitstempel mit Sekunden', static function () use ($parser): void {
        Assert::same('2024-03-31T01:59:59', $parser->parse('2024-03-31T01:59:59')->toIsoString());
    });

    $suite->add('Parser: Sekunden optional, Leerzeichen als Trenner erlaubt', static function () use ($parser): void {
        Assert::same('2024-01-05T10:07:00', $parser->parse('2024-01-05 10:07')->toIsoString());
    });

    $suite->add('Parser: 29. Februar im Schaltjahr ist gültig', static function () use ($parser): void {
        Assert::same('2024-02-29T12:00:00', $parser->parse('2024-02-29T12:00')->toIsoString());
    });

    $invalidValues = [
        '29. Februar im Nicht-Schaltjahr' => '2023-02-29T12:00',
        '30. Februar' => '2024-02-30T12:00',
        'Monat 13' => '2024-13-01T12:00',
        'Tag 00' => '2024-01-00T12:00',
        'Stunde 24' => '2024-01-01T24:00',
        'Minute 60' => '2024-01-01T10:60',
        'Schaltsekunde :60' => '2016-12-31T23:59:60',
        'Jahr 0000' => '0000-01-01T00:00',
    ];
    foreach ($invalidValues as $case => $input) {
        $suite->add("Parser: {$case} → INVALID_DATE_TIME", static function () use ($parse, $input): void {
            Assert::pipelineError(InputValidationException::class, ErrorCode::InvalidDateTime, $parse($input));
        });
    }

    $malformed = [
        'Freitext' => 'morgen um 10',
        'nur Datum' => '2024-01-01',
        'ohne führende Nullen' => '2024-1-5T10:00',
        'Bruchteilsekunden' => '2024-01-01T10:00:00.5',
        'abschließender Zeilenumbruch' => "2024-01-01T10:00\n",
        'Unix-Zeitstempel' => '@1700000000',
    ];
    foreach ($malformed as $case => $input) {
        $suite->add("Parser: {$case} → MALFORMED_TIMESTAMP", static function () use ($parse, $input): void {
            Assert::pipelineError(InputValidationException::class, ErrorCode::MalformedTimestamp, $parse($input));
        });
    }

    $suite->add('Parser: Offset im Zeitstempel wird mit Hinweis abgelehnt', static function () use ($parse): void {
        foreach (['2024-01-01T10:00:00+02:00', '2024-01-01T10:00Z'] as $input) {
            $e = Assert::pipelineError(InputValidationException::class, ErrorCode::MalformedTimestamp, $parse($input));
            Assert::contains('Quellzone wird separat angegeben', $e->getMessage());
        }
    });
};
