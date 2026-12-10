<?php

declare(strict_types=1);

use TzPipeline\Error\ErrorCode;
use TzPipeline\Error\InputValidationException;
use TzPipeline\Model\AmbiguityPolicy;
use TzPipeline\Model\ConversionRequest;
use TzPipeline\Model\LocalTimeKind;
use TzPipeline\Stage\InputValidationStage;
use TzPipeline\Tests\Harness\Assert;
use TzPipeline\Tests\Harness\TestSuite;

return static function (TestSuite $suite): void {
    $stage = new InputValidationStage();
    $apply = static fn (string $time, string $from, string $to, AmbiguityPolicy $policy = AmbiguityPolicy::Reject): Closure
        => static fn () => $stage->apply(new ConversionRequest($time, $from, $to, $policy));

    // --- empty input ---------------------------------------------------------

    $empty = [
        'leerer Zeitstempel' => ['', 'Europe/Berlin', 'UTC', 'Zeitstempel'],
        'Zeitstempel nur aus Leerzeichen' => ["  \t ", 'Europe/Berlin', 'UTC', 'Zeitstempel'],
        'leere Quellzone' => ['2024-01-01T10:00', '', 'UTC', 'Quellzone'],
        'leere Zielzone' => ['2024-01-01T10:00', 'Europe/Berlin', ' ', 'Zielzone'],
    ];
    foreach ($empty as $case => [$time, $from, $to, $field]) {
        $suite->add("Stufe 1: {$case} → EMPTY_INPUT", static function () use ($apply, $time, $from, $to, $field): void {
            $e = Assert::pipelineError(InputValidationException::class, ErrorCode::EmptyInput, $apply($time, $from, $to));
            Assert::contains($field, $e->getMessage());
        });
    }

    $suite->add('Stufe 1: komplett leere Eingabe meldet EMPTY_INPUT (nicht Formatfehler)', static function () use ($apply): void {
        Assert::pipelineError(InputValidationException::class, ErrorCode::EmptyInput, $apply('', '', ''));
    });

    // --- invalid time zone ---------------------------------------------------

    $suite->add('Stufe 1: unbekannte Quellzone → UNKNOWN_TIME_ZONE', static function () use ($apply): void {
        $e = Assert::pipelineError(InputValidationException::class, ErrorCode::UnknownTimeZone, $apply('2024-01-01T10:00', 'Mars/Olympus_Mons', 'UTC'));
        Assert::contains('Quellzone "Mars/Olympus_Mons"', $e->getMessage());
    });

    $suite->add('Stufe 1: unbekannte Zielzone → UNKNOWN_TIME_ZONE', static function () use ($apply): void {
        $e = Assert::pipelineError(InputValidationException::class, ErrorCode::UnknownTimeZone, $apply('2024-01-01T10:00', 'UTC', 'Europe/Atlantis'));
        Assert::contains('Zielzone "Europe/Atlantis"', $e->getMessage());
    });

    $suite->add('Stufe 1: feste Offsets und Abkürzungen sind keine gültigen Zonen', static function () use ($apply): void {
        foreach (['+02:00', 'CEST', 'EST', 'utc'] as $zone) {
            Assert::pipelineError(InputValidationException::class, ErrorCode::UnknownTimeZone, $apply('2024-01-01T10:00', $zone, 'UTC'));
        }
    });

    $suite->add('Stufe 1: falsche Schreibweise/Leerzeichen → Fehler mit Vorschlag', static function () use ($apply): void {
        foreach (['europe/berlin', ' Europe/Berlin'] as $zone) {
            $e = Assert::pipelineError(InputValidationException::class, ErrorCode::UnknownTimeZone, $apply('2024-01-01T10:00', $zone, 'UTC'));
            Assert::contains('Meinten Sie "Europe/Berlin"?', $e->getMessage());
        }
    });

    $suite->add('Stufe 1: Formatfehler im Zeitstempel wird gemeldet', static function () use ($apply): void {
        Assert::pipelineError(InputValidationException::class, ErrorCode::MalformedTimestamp, $apply('31.03.2024 10:00', 'Europe/Berlin', 'UTC'));
    });

    // --- DST / daylight saving -----------------------------------------------

    $suite->add('Stufe 1: validate() prüft nur die Rohdaten – DST-Lücke fällt erst bei der Berechnung auf', static function () use ($stage, $apply): void {
        $stage->validate(new ConversionRequest('2024-03-31T02:30', 'Europe/Berlin', 'UTC'));
        Assert::pipelineError(InputValidationException::class, ErrorCode::NonexistentLocalTime, $apply('2024-03-31T02:30', 'Europe/Berlin', 'UTC'));
    });

    $suite->add('Stufe 1: DST-Lücke wird nicht still verschoben → NONEXISTENT_LOCAL_TIME', static function () use ($apply): void {
        $e = Assert::pipelineError(InputValidationException::class, ErrorCode::NonexistentLocalTime, $apply('2024-03-31T02:30:00', 'Europe/Berlin', 'Asia/Tokyo'));
        Assert::contains('2024-03-31T02:30:00 existiert in Europe/Berlin nicht', $e->getMessage());
    });

    $suite->add('Stufe 1: DST-Mehrdeutigkeit mit Standard-Policy → AMBIGUOUS_LOCAL_TIME', static function () use ($apply): void {
        $e = Assert::pipelineError(InputValidationException::class, ErrorCode::AmbiguousLocalTime, $apply('2024-10-27T02:30', 'Europe/Berlin', 'UTC'));
        Assert::contains('+02:00 oder +01:00', $e->getMessage());
    });

    $suite->add('Stufe 1: DST-Mehrdeutigkeit mit Policy Earlier → Sommerzeit-Offset', static function () use ($apply): void {
        $result = $apply('2024-10-27T02:30', 'Europe/Berlin', 'UTC', AmbiguityPolicy::Earlier)();
        Assert::same('2024-10-27T02:30:00+02:00', $result->sourceTime->format(DATE_ATOM));
        Assert::same(LocalTimeKind::AmbiguousEarlier, $result->localTimeKind);
    });

    $suite->add('Stufe 1: DST-Mehrdeutigkeit mit Policy Later → Normalzeit-Offset', static function () use ($apply): void {
        $result = $apply('2024-10-27T02:30', 'Europe/Berlin', 'UTC', AmbiguityPolicy::Later)();
        Assert::same('2024-10-27T02:30:00+01:00', $result->sourceTime->format(DATE_ATOM));
        Assert::same(LocalTimeKind::AmbiguousLater, $result->localTimeKind);
    });

    $suite->add('Stufe 1: Policy ist bei eindeutiger Ortszeit wirkungslos', static function () use ($apply): void {
        $result = $apply('2024-10-27T12:00', 'Europe/Berlin', 'UTC', AmbiguityPolicy::Later)();
        Assert::same(LocalTimeKind::Unique, $result->localTimeKind);
        Assert::same('2024-10-27T12:00:00+01:00', $result->sourceTime->format(DATE_ATOM));
    });

    // --- success case --------------------------------------------------------

    $suite->add('Stufe 1: gültige Eingabe → Zeitpunkt in Zone A plus Zielzone', static function () use ($apply): void {
        $result = $apply('2024-01-15 12:00', 'Europe/Berlin', 'America/New_York')();
        Assert::same('2024-01-15T12:00:00+01:00', $result->sourceTime->format(DATE_ATOM));
        Assert::same('Europe/Berlin', $result->sourceTime->getTimezone()->getName());
        Assert::same('America/New_York', $result->targetZone->getName());
    });
};
