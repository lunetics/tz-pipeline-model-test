<?php

declare(strict_types=1);

use TzPipeline\Error\ErrorCode;
use TzPipeline\Error\InputValidationException;
use TzPipeline\Error\PipelineException;
use TzPipeline\Error\VerificationException;
use TzPipeline\Model\AmbiguityPolicy;
use TzPipeline\Model\ConversionReport;
use TzPipeline\Model\ConversionRequest;
use TzPipeline\Stage\StageId;
use TzPipeline\Tests\Harness\Assert;
use TzPipeline\Tests\Harness\TestSuite;
use TzPipeline\TimezonePipeline;

/*
 * End-to-end über alle vier Stufen. Die Pflichtfälle aus der Aufgabe sind
 * mit „Pflicht:“ markiert (filterbar: php tests.php Pflicht).
 */
return static function (TestSuite $suite): void {
    $pipeline = new TimezonePipeline();
    $run = static fn (string $time, string $from, string $to, AmbiguityPolicy $policy = AmbiguityPolicy::Reject): ConversionReport
        => $pipeline->run(new ConversionRequest($time, $from, $to, $policy));

    $suite->add('Pipeline: Pflicht: ungültige Zeitzone bricht in Stufe 1 ab', static function () use ($run): void {
        $e = Assert::pipelineError(InputValidationException::class, ErrorCode::UnknownTimeZone, static fn () => $run('2024-06-15T12:00', 'Europe/Berlin', 'Moon/Tranquility'));
        Assert::same(StageId::ValidateInput, $e->stage());
    });

    $suite->add('Pipeline: Pflicht: leere Eingabe bricht in Stufe 1 ab', static function () use ($run): void {
        $e = Assert::pipelineError(InputValidationException::class, ErrorCode::EmptyInput, static fn () => $run('', 'Europe/Berlin', 'Asia/Tokyo'));
        Assert::same(StageId::ValidateInput, $e->stage());
    });

    $suite->add('Pipeline: Pflicht: DST-Übergang – Lücke wird gemeldet, Grenzen werden korrekt umgerechnet', static function () use ($run): void {
        Assert::pipelineError(InputValidationException::class, ErrorCode::NonexistentLocalTime, static fn () => $run('2024-03-31T02:30', 'Europe/Berlin', 'UTC'));
        Assert::same('2024-03-31T00:59:59+00:00', $run('2024-03-31T01:59:59', 'Europe/Berlin', 'UTC')->target->iso8601);
        Assert::same('2024-03-31T01:00:00+00:00', $run('2024-03-31T03:00:00', 'Europe/Berlin', 'UTC')->target->iso8601);
    });

    $suite->add('Pipeline: Pflicht: DST-Übergang – Mehrdeutigkeit je nach Policy', static function () use ($run): void {
        Assert::pipelineError(InputValidationException::class, ErrorCode::AmbiguousLocalTime, static fn () => $run('2024-10-27T02:30', 'Europe/Berlin', 'UTC'));
        Assert::same('2024-10-27T00:30:00+00:00', $run('2024-10-27T02:30', 'Europe/Berlin', 'UTC', AmbiguityPolicy::Earlier)->target->iso8601);
        Assert::same('2024-10-27T01:30:00+00:00', $run('2024-10-27T02:30', 'Europe/Berlin', 'UTC', AmbiguityPolicy::Later)->target->iso8601);
    });

    $suite->add('Pipeline: Pflicht: Datumsüberlauf über Mitternacht in beide Richtungen', static function () use ($run): void {
        $forward = $run('2024-12-31T23:30', 'Europe/Berlin', 'Asia/Tokyo');
        Assert::same('2025-01-01T07:30:00+09:00', $forward->target->iso8601);
        Assert::same(1, $forward->dayShift);

        $backward = $run('2024-03-01T00:15', 'Europe/Berlin', 'America/Los_Angeles');
        Assert::same('2024-02-29T15:15:00-08:00', $backward->target->iso8601);
        Assert::same(-1, $backward->dayShift);
    });

    $suite->add('Pipeline: Datumsüberlauf über Jahr 9999 hinaus bricht in Stufe 3 ab', static function () use ($run): void {
        $e = Assert::pipelineError(VerificationException::class, ErrorCode::YearOutOfRange, static fn () => $run('9999-12-31T23:00', 'Europe/Berlin', 'Pacific/Kiritimati'));
        Assert::same(StageId::VerifyResult, $e->stage());
    });

    $suite->add('Pipeline: Erfolgsfall liefert vollständigen Report', static function () use ($run): void {
        $report = $run('2024-07-04T09:00', 'America/New_York', 'Europe/Berlin');
        Assert::same('2024-07-04T09:00:00-04:00', $report->source->iso8601);
        Assert::same('2024-07-04T15:00:00+02:00', $report->target->iso8601);
        Assert::same(
            '2024-07-04T09:00:00-04:00 America/New_York (EDT, Sommerzeit) → 2024-07-04T15:00:00+02:00 Europe/Berlin (CEST, Sommerzeit) · gleicher Kalendertag',
            $report->summary,
        );
    });

    $suite->add('Pipeline: Fehler sind gemeinsam als PipelineException fangbar und beschreiben ihre Stufe', static function () use ($run): void {
        $e = Assert::throws(PipelineException::class, static fn () => $run('2024-06-15T12:00', 'Nowhere/City', 'UTC'));
        Assert::contains('[Eingabe validieren] UNKNOWN_TIME_ZONE:', $e->describe());
    });

    $suite->add('Pipeline: Stufen-Reihenfolge ist 1 bis 4', static function (): void {
        Assert::same([1, 2, 3, 4], array_map(static fn (StageId $id): int => $id->position(), StageId::cases()));
    });
};
