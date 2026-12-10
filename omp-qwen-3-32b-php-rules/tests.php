<?php

declare(strict_types=1);

// Tests für die Zeitzonen-Pipeline. Eigenes Mini-Harness (kein Composer,
// kein PHPUnit): lauffähig mit `php tests.php` allein; Exit-Code 1 bei einem
// Fehlschlag, damit verify.sh den Lauf zum Gate macht.

require __DIR__ . '/src/autoload.php';

use App\Timezone\Domain\Exception\EmptyInputException;
use App\Timezone\Domain\Exception\MalformedTimestampException;
use App\Timezone\Domain\Exception\ResultMismatchException;
use App\Timezone\Domain\Exception\UnknownTimeZoneException;
use App\Timezone\Domain\Model\Timestamp;
use App\Timezone\Domain\Model\ZoneName;
use App\Timezone\Pipeline\Stage\ConvertToTargetZoneStage;
use App\Timezone\Pipeline\Stage\VerifyResultStage;
use App\Timezone\Pipeline\TimestampPipeline;

final class AssertionFailure extends \RuntimeException
{
}

final class Assertions
{
    public function same(mixed $expected, mixed $actual, string $context = ''): void
    {
        if ($expected !== $actual) {
            throw new AssertionFailure(sprintf(
                '%serwartet %s, erhalten %s',
                $context === '' ? '' : $context . ': ',
                var_export($expected, true),
                var_export($actual, true),
            ));
        }
    }

    public function throws(string $exceptionClass, \Closure $call, string $context = ''): \Throwable
    {
        try {
            $call();
        } catch (\Throwable $thrown) {
            if ($thrown instanceof $exceptionClass) {
                return $thrown;
            }

            throw new AssertionFailure(sprintf(
                '%serwartet %s, erhalten %s',
                $context === '' ? '' : $context . ': ',
                $exceptionClass,
                $thrown::class,
            ));
        }

        throw new AssertionFailure(sprintf(
            '%serwartet %s, wurde nichts geworfen',
            $context === '' ? '' : $context . ': ',
            $exceptionClass,
        ));
    }

    public function contains(string $needle, string $haystack, string $context = ''): void
    {
        if (!str_contains($haystack, $needle)) {
            throw new AssertionFailure(sprintf(
                '%serwartet Inhalt „%s" in „%s"',
                $context === '' ? '' : $context . ': ',
                $needle,
                $haystack,
            ));
        }
    }
}

final class TestRunner
{
    private int $passed = 0;

    /** @var list<string> */
    private array $failedNames = [];

    public function run(string $name, \Closure $test): void
    {
        try {
            $test(new Assertions());
            ++$this->passed;
            printf("  ok   %s\n", $name);
        } catch (\Throwable $e) {
            $this->failedNames[] = $name;
            printf("  FAIL %s\n         %s\n", $name, $e->getMessage());
        }
    }

    public function report(): int
    {
        $total = $this->passed + count($this->failedNames);
        printf("\n%d von %d Tests bestanden\n", $this->passed, $total);

        if ($this->failedNames !== []) {
            printf("Fehlschläge: %s\n", implode(', ', $this->failedNames));

            return 1;
        }

        return 0;
    }
}

$runner = new TestRunner();
$pipeline = TimestampPipeline::withDefaultStages();
$berlin = ZoneName::fromString('Europe/Berlin');
$utc = ZoneName::fromString('UTC');
$tokyo = ZoneName::fromString('Asia/Tokyo');
$santiago = ZoneName::fromString('America/Santiago');

// --- Pflichtfälle der Aufgabe ---------------------------------------------

$runner->run('leere Eingabe wird abgewiesen', function (Assertions $a) use ($pipeline, $berlin, $utc): void {
    $a->throws(EmptyInputException::class, fn (): string => $pipeline->run('', $berlin, $utc));
    $a->throws(EmptyInputException::class, fn (): string => $pipeline->run('   ', $berlin, $utc));
});

$runner->run('ungültige Zeitzone wird abgewiesen', function (Assertions $a) use ($pipeline, $berlin, $utc): void {
    $e = $a->throws(UnknownTimeZoneException::class, fn (): ZoneName => ZoneName::fromString('Mars/Olympus Mons'));
    $a->contains('Mars/Olympus Mons', $e->getMessage());

    $a->throws(EmptyInputException::class, fn (): ZoneName => ZoneName::fromString(''));
    $a->throws(UnknownTimeZoneException::class, fn (): string => $pipeline->run('2026-10-25 14:30', $berlin, ZoneName::fromString('Gotham')));
});

$runner->run('DST-Doppelung wählt die frühere Instanz', function (Assertions $a) use ($pipeline, $berlin, $utc): void {
    // 2026-10-25 02:30 Europe/Berlin kommt an der Herbstumstellung zweimal
    // vor; die frühere Instanz ist 02:30+02:00 = 00:30Z.
    $a->same('2026-10-25 00:30:00+00:00 UTC', $pipeline->run('2026-10-25 02:30', $berlin, $utc));
});

$runner->run('DST-Lücke wird nach vorn verschoben', function (Assertions $a) use ($pipeline, $berlin, $utc): void {
    // 2026-03-29 02:30 Europe/Berlin existiert an der Frühjahrsumstellung
    // nicht; die Verschiebung nach vorn ergibt 03:30+02:00 = 01:30Z.
    $a->same('2026-03-29 01:30:00+00:00 UTC', $pipeline->run('2026-03-29 02:30', $berlin, $utc));
});

$runner->run('Datumsüberlauf an der Mitternacht', function (Assertions $a) use ($pipeline, $berlin, $tokyo, $santiago, $utc): void {
    // 23:30 Berlin ist in Tokyo bereits am Folgetag — die Mitternacht wird
    // gekreuzt, das Ergebnis landet auf dem nächsten Kalendertag.
    $a->same('2026-10-26 07:30:00+09:00 Asia/Tokyo', $pipeline->run('2026-10-25 23:30', $berlin, $tokyo));

    // Ein Tag ohne Mitternacht (America/Santiago 2026-09-06): 00:00
    // existiert nicht, die Verschiebung nach vorn ergibt 01:00-03:00 = 04:00Z.
    $a->same('2026-09-06 04:00:00+00:00 UTC', $pipeline->run('2026-09-06 00:00', $santiago, $utc));
});

// --- Weitere Fälle ----------------------------------------------------------

$runner->run('malformed Eingabe wird abgewiesen', function (Assertions $a) use ($pipeline, $berlin, $utc): void {
    $a->throws(MalformedTimestampException::class, fn (): string => $pipeline->run('kaputt', $berlin, $utc));
    $a->throws(MalformedTimestampException::class, fn (): string => $pipeline->run('25.10.2026 10:00', $berlin, $utc));
    // Stunde 25 besteht den Form-Check, scheitert aber am Kalendertag.
    $a->throws(MalformedTimestampException::class, fn (): string => $pipeline->run('2026-10-25 25:00', $berlin, $utc));
});

$runner->run('Offset-Eingabe sticht die Quellzone', function (Assertions $a) use ($pipeline, $berlin, $utc): void {
    // Der Offset im String bestimmt den instant; Zone A ist nur der Rückfall.
    $a->same('2026-10-25 00:30:00+00:00 UTC', $pipeline->run('2026-10-25T02:30:00+02:00', $berlin, $utc));
});

$runner->run('Normalfall Ende-zu-Ende', function (Assertions $a) use ($pipeline, $berlin, $utc): void {
    $a->same('2026-10-25 13:30:00+00:00 UTC', $pipeline->run('2026-10-25 14:30', $berlin, $utc));
});

$runner->run('Umformstufe erhält den instant und setzt die Zielzone', function (Assertions $a) use ($berlin, $utc): void {
    $original = Timestamp::fromDateTime(new \DateTimeImmutable('2026-10-25 14:30', $berlin->toDateTimeZone()));
    $converter = new ConvertToTargetZoneStage();

    $converted = $converter($original, $utc);

    $a->same($original->getTimestamp(), $converted->getTimestamp());
    $a->same('UTC', $converted->zoneName());
});

$runner->run('Prüfstufe weist verschobenen instant und falsche Zone ab', function (Assertions $a) use ($berlin, $utc, $tokyo): void {
    $verifier = new VerifyResultStage();
    $original = Timestamp::fromDateTime(new \DateTimeImmutable('2026-10-25 14:30', $berlin->toDateTimeZone()));
    $shifted = Timestamp::fromDateTime(new \DateTimeImmutable('2026-10-25 15:30', $berlin->toDateTimeZone()));
    $wrongZone = $original->inZone($tokyo->toDateTimeZone());

    $a->throws(ResultMismatchException::class, fn (): Timestamp => $verifier($original, $shifted, $utc));
    $a->throws(ResultMismatchException::class, fn (): Timestamp => $verifier($original, $wrongZone, $utc));

    $verified = $verifier($original, $original->inZone($utc->toDateTimeZone()), $utc);
    $a->same($original->getTimestamp(), $verified->getTimestamp());
});

$runner->run('Value Objects validieren und vergleichen', function (Assertions $a): void {
    $a->same('Europe/Berlin', ZoneName::fromString(' Europe/Berlin ')->toString());
    $a->same(true, ZoneName::fromString('Europe/Berlin')->equals(ZoneName::fromString('Europe/Berlin')));
    $a->same(false, ZoneName::fromString('Europe/Berlin')->equals(ZoneName::fromString('UTC')));

    $berlinMoment = Timestamp::fromDateTime(new \DateTimeImmutable('2026-10-25 14:30', new \DateTimeZone('Europe/Berlin')));
    $utcMoment = Timestamp::fromDateTime(new \DateTimeImmutable('2026-10-25 13:30', new \DateTimeZone('UTC')));
    // Dieselbe Zeit auf der Zeitachse, in zwei Zonen gelesen.
    $a->same(true, $berlinMoment->equals($utcMoment));
    $a->same('Europe/Berlin', $berlinMoment->zoneName());
    $a->same('2026-10-25T13:30:00+00:00', $utcMoment->toString());
});

$runner->run('Prozesszone ist UTC', function (Assertions $a): void {
    $a->same('UTC', date_default_timezone_get());
});

exit($runner->report());
