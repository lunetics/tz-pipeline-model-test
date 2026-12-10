# Zeitzonen-Pipeline als Schritt-Kette (PHP)

Rechnet eine Ortszeit aus Zone A in Zone B um. Dafür läuft sie durch vier
Stufen, die nacheinander ausgeführt werden. Jede Stufe prüft zuerst ihre
Eingabe und rechnet dann:

```
ConversionRequest ──[1 Eingabe validieren]──▶ ValidatedRequest
                  ──[2 in Zielzone umformen]─▶ ConvertedTime
                  ──[3 Ergebnis prüfen]──────▶ VerifiedConversion
                  ──[4 ausgeben]─────────────▶ ConversionReport
```

Schlägt eine Stufe fehl, bricht die Kette mit einer typisierten Exception ab.
Diese nennt die Stufe und einen maschinenlesbaren `ErrorCode`.

## Einstiegspunkte

| Zweck | Befehl |
|-------|--------|
| **Demo** | `php demo.php` |
| **Tests** | `php tests.php` |
| Einzelne Umrechnung | `php demo.php "2024-10-27 02:30" Europe/Berlin Asia/Tokyo earlier` |
| Tests filtern | `php tests.php DST` · `php tests.php Pflicht` |
| Lint + Demo + Tests | `bash verify.sh` |

Voraussetzung: PHP ≥ 8.3. Es gibt keine Abhängigkeiten, kein Composer und
keine Erweiterungen außerhalb des Standardumfangs.

### Exit-Codes

- `php tests.php`: `0` = alle Tests grün, `1` = mindestens ein Test fehlgeschlagen oder kein Test gelaufen.
- `php demo.php` ohne Argumente: `0`. Die vorgeführten Fehlerszenarien sind gewollt.
- `php demo.php <Ortszeit> <Quellzone> <Zielzone> [reject|earlier|later]`:
  `0` = Erfolg, `1` = Pipeline-Fehler (auf STDERR), `2` = falscher Aufruf.

## Eingabe

- **Ortszeit:** `YYYY-MM-DDTHH:MM[:SS]` (statt `T` ist auch ein Leerzeichen
  erlaubt), ohne Offset. Jahr 0001–9999.
- **Zonen:** IANA-Namen in exakter Schreibweise, z. B. `Europe/Berlin`, `UTC`.
  Feste Offsets (`+02:00`) und Abkürzungen (`CEST`) werden abgelehnt.
- **Mehrdeutige Ortszeit** (Uhr wird zurückgestellt): Die Standard-Policy
  `reject` meldet einen Fehler. Mit `earlier` bzw. `later` wird bewusst eine
  der beiden Varianten gewählt.

## Fehlercodes

| Stufe | Exception | `ErrorCode` |
|-------|-----------|-------------|
| 1 Eingabe validieren | `InputValidationException` | `EMPTY_INPUT`, `MALFORMED_TIMESTAMP`, `INVALID_DATE_TIME`, `UNKNOWN_TIME_ZONE`, `NONEXISTENT_LOCAL_TIME`, `AMBIGUOUS_LOCAL_TIME` |
| 2 in Zielzone umformen | `ConversionException` | `UNSUPPORTED_TIME_ZONE_TYPE`, `YEAR_OUT_OF_RANGE` |
| 3 Ergebnis prüfen | `VerificationException` | `UNSUPPORTED_TIME_ZONE_TYPE`, `INSTANT_MISMATCH`, `TARGET_ZONE_MISMATCH`, `DAY_SHIFT_MISMATCH`, `YEAR_OUT_OF_RANGE` |
| 4 ausgeben | `OutputException` | `YEAR_OUT_OF_RANGE` |

Alle vier Exceptions erben von `PipelineException`. Diese bietet `stage()`,
`$error` und `describe()`.

## Verwendung als Bibliothek

```php
require 'bootstrap.php';

use TzPipeline\TimezonePipeline;
use TzPipeline\Model\{ConversionRequest, AmbiguityPolicy};
use TzPipeline\Error\PipelineException;

try {
    $report = (new TimezonePipeline())->run(
        new ConversionRequest('2024-12-31T23:30', 'Europe/Berlin', 'Asia/Tokyo'),
    );
    echo $report->target->iso8601;   // 2025-01-01T07:30:00+09:00
    echo $report->dayShift;          // 1
    echo $report->summary;
} catch (PipelineException $e) {
    echo $e->describe();             // [Eingabe validieren] UNKNOWN_TIME_ZONE: …
}
```

Jede Stufe lässt sich auch einzeln verwenden und testen. Jede hat
`apply()` (= `validate()` + Berechnung) und ein öffentliches `validate()`.

## Struktur

```
bootstrap.php            Autoloader (TzPipeline\ → src/) + Warnungen → ErrorException
demo.php                 Demo / CLI
tests.php                Test-Einstieg (eigenes Mini-Harness)
src/
  TimezonePipeline.php   die Kette: verbindet die vier Stufen
  Stage/                 die vier Stufen + StageId
  Model/                 unveränderliche DTOs zwischen den Stufen, Policy- und Ergebnis-Enums
  Time/                  Parser, Zonen-Whitelist, Ortszeit-Auflösung (DST), Kalendertage, Jahresbereich
  Error/                 ErrorCode + Exception-Hierarchie
tests/
  Harness/               TestSuite, Assert, AssertionFailed
  *Test.php              ein Testfile je Komponente + End-to-end (TimezonePipelineTest)
```

Entscheidungen und ihre Begründungen stehen in [`DECISIONS.md`](DECISIONS.md).
