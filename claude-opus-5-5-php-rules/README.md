# Zeitzonen-Pipeline als Schritt-Kette

Ein eigenständiges PHP-Programm, das eine Ortszeit aus Zone A als Kette von vier Stufen in Zone B umrechnet:

```
ConversionRequest ─▶ 1 Eingabe validieren ─▶ 2 In die Zielzone umformen ─▶ 3 Ergebnis prüfen ─▶ 4 Ausgabe formatieren ─▶ FormattedConversion
   (Rohtext)          ValidatedRequest         ConvertedTimestamp            VerifiedConversion     (RFC 9557 / RFC 3339)
```

Jede Stufe ist eine eigene Klasse mit `validate()`, das ihre Eingabe prüft, und `process()`, das zuerst
`validate()` aufruft und dann rechnet. Der erste Verstoß bricht die Kette mit einer typisierten Exception ab,
die ihren Schritt nennt (`TimeConversionFailed::step()`).

## Einstiegspunkte

| Zweck | Befehl |
|---|---|
| **Demo** (17 Szenarien, prüft die eigenen Exit-Codes) | `php demo.php` |
| **Tests** (eigenes Mini-Harness, 87 Tests) | `php tests.php` |
| Einzelne Umrechnung | `php demo.php "2026-03-29 02:30:00" Europe/Berlin America/New_York --gap=shift-forward` |
| Lint + Demo + Tests wie im Auftrag | `bash verify.sh` |
| Optional: Format, Lint, statische Analyse ([Mago](https://mago.carthage.software), nicht nötig zum Laufen) | `mago fmt --check && mago lint && mago analyze` |

Voraussetzung: PHP ≥ 8.3, keine Abhängigkeiten, kein Composer. Geprüft mit PHP 8.5.4 (Host) und
PHP 8.3.37 (`php:8.3-cli`, tz-Datenbank 2026.1).

### Kommandozeile

```
php demo.php "YYYY-MM-DD HH:MM:SS" <Quellzone> <Zielzone> [--gap=reject|shift-forward] [--overlap=reject|earlier|later]
```

- **Zeitstempel:** genau `YYYY-MM-DD HH:MM:SS`, die Ortszeit in der Quellzone, **ohne** Offset oder Zone.
- **Zonen:** kanonische IANA-Namen (`Europe/Berlin`, `UTC`). Offsets (`+02:00`), Abkürzungen (`CEST`)
  und andere Schreibweisen (`europe/berlin`) werden abgewiesen, Letztere mit Vorschlag.
- **`--gap`:** Was mit einer Ortszeit geschieht, die es wegen der Frühjahrsumstellung nicht gibt.
  Voreinstellung `reject`, `shift-forward` verschiebt um die Länge der Lücke.
- **`--overlap`:** Was mit einer Ortszeit geschieht, die es wegen der Herbstumstellung zweimal gibt.
  Voreinstellung `reject`, sonst `earlier` oder `later`.
- **Exit-Codes:** `0` Erfolg · `1` Umrechnung abgebrochen (Meldung auf stderr, mit Stufe und Exception-Typ) ·
  `2` Kommandozeile falsch aufgebaut.

Beispielausgabe:

```
  Eingabe    2026-12-31 23:30:00 (Ortszeit der Quellzone)
  Deutung    eindeutig
  Quelle     2026-12-31T23:30:00+01:00[Europe/Berlin]
  Ziel       2027-01-01T07:30:00+09:00[Asia/Tokyo]
  UTC        2026-12-31T22:30:00Z
  Datum      Folgetag (+1 Kalendertag)
  Versatz    +08:00 (Ziel gegenüber Quelle)
```

## Die Stufen

| Stufe | Klasse | Prüft die Eingabe (`validate`) | Rechnet (`process`) | Fehlertyp |
|---|---|---|---|---|
| 1 Eingabe validieren | `ValidateInputStage` | alle drei Felder belegt | parst Zeitstempel und Zonen, löst die Ortszeit nach Politik zu genau einem instant auf | `EmptyInput`, `MalformedTimestamp`, `InvalidTimeZone`, `NonexistentLocalTime`, `AmbiguousLocalTime` |
| 2 In die Zielzone umformen | `ConvertToTargetZoneStage` | Quell-instant trägt die IANA-Quellzone (keinen festen Offset) und zeigt die angefragte Ortszeit | stellt denselben instant in der Zielzone dar | `StageInputRejected` |
| 3 Ergebnis prüfen | `VerifyResultStage` | Ziel ist derselbe instant (auf die µs) und trägt die IANA-Zielzone | Kalendertage über Mitternacht (−2 bis +2), Offset-Abstand | `ResultVerificationFailed` |
| 4 Ausgabe formatieren | `FormatOutputStage` | Quelle und Ziel sind verlustfrei in RFC 3339 schreibbar (Jahr 0001–9999, Offset in ganzen Minuten) | RFC 9557 für Ortszeiten, RFC 3339 mit `Z` für den instant | `UnrepresentableResult` |

`TimeZoneConversionPipeline::run()` verkettet die vier Stufen. Den Rand bildet `ConvertCommand` (CLI):
Er fängt nur `TimeConversionFailed`. Programmierfehler (`LogicException`, `TypeError`) beenden den Prozess.

## Aufbau

```
bootstrap.php                 Prozesszone UTC, Warnungen → Exceptions, PSR-4-Lader für App\ → src/
demo.php · tests.php          Einstiegspunkte
src/TimeConversion/
  Domain/                     Werte und Regeln, ohne Kenntnis der Pipeline
    ValueObject/              LocalDateTime (wall-clock time), IanaTimeZone, ResolvedWallClock
    Service/                  LocalDateTimeParser, WallClockResolver (DST gap/overlap)
    Enum/                     ConversionStep, GapPolicy, OverlapPolicy, WallClockResolution, InputField
    Exception/                TimeConversionFailed ← InvalidInput ← EmptyInput, MalformedTimestamp, …
  Application/Pipeline/       ConversionRequest → ValidatedRequest → ConvertedTimestamp → VerifiedConversion → FormattedConversion
    Stage/                    die vier Stufen
    Exception/                Fehler der Stufen 2–4
  UserInterface/Cli/          ConvertCommand, ConversionRenderer, CommandOutcome, UsageError
tests/
  Harness/                    TestCase (strikte Assertions), TestRunner, TestDiscovery, #[Test]
  TimeConversion/…            spiegelt src/; Pipeline-Tests je Pflichtkategorie in TimeZoneConversionPipeline/
mago.toml                     optionales Qualitäts-Gate
DECISIONS.md                  Entscheidungen, Begründungen, Anwendung des Regelwerks
```

## Pflichtanforderungen → Tests

| Anforderung aus PROMPT.md | Tests |
|---|---|
| Ungültige Zeitzone | `InvalidTimeZoneTest` (Pipeline: unbekannt in Quelle und Ziel, Offset, Abkürzung, Schreibweise) · `IanaTimeZoneTest::rejects*` · `ValidateInputStageTest::rejectsAnInvalidZoneOnEitherSide` · `ConvertCommandTest::conversionFailureExitsWithOneAndNamesStepAndType` |
| DST-/Sommerzeit-Übergang | `DstTransitionTest` (Lücke und Überlappung in der Quelle, Überlappung im Ziel, Übergangs-instant, verschiedene Umstellungstermine, 23-Stunden-Tag) · `DstGapTest` · `DstOverlapTest` (halboffene Grenzen, Südhalbkugel, 30-Minuten-Umstellung, Tag ohne Mitternacht, übersprungener Tag) · `ConvertCommandOptionsTest` |
| Datumsüberlauf (Mitternacht) | `MidnightRolloverTest` (Folgetag mit Jahreswechsel, Vortag, exakt Mitternacht, Schaltjahr, ±2 Tage, Jahr 10000) · `VerifyResultStageTest::countsCalendarDays*` |
| Leere Eingabe | `EmptyInputTest` (jedes Feld, nur Leerraum, alles leer) · `ValidateInputStageTest::validator*Empty*` · `ConvertCommandTest::emptyArgumentReachesThePipelineAndIsReportedAsEmpty` |
| Validator je Stufe, Fehler sichtbar | je Stufe `*StageTest::validator*` mit absichtlich manipulierter Eingabe, Prüfung von Grund (`reason`/`defect`) und `step()` |
| Prozesszone ohne Einfluss (core/time Gebot 4) | `ProcessZoneTest` |

Nachweis, dass die Tests das Richtige messen: Zusätzlich zu den grünen Läufen wurden 13 gezielte Fehler
eingebaut (Negativkontrolle, siehe `DECISIONS.md` D17). 12 machten die Suite rot, der 13. ändert
nachweislich kein Verhalten.
