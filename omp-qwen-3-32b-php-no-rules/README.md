# Zeitzonen-Pipeline als Schritt-Kette

Eigenständiges PHP-Programm (PHP ≥ 8.3, `strict_types=1`, keine
Abhängigkeiten, kein Composer, kein Framework): Ein Zeitstempel wird in
**Zone A** entgegengenommen, durchläuft eine Kette von vier Stufen —
**Eingabe validieren → in die Ziel-Zone umformen → Ergebnis prüfen →
ausgeben** — und wird in **Zone B** ausgegeben. Jede Stufe ist eine
eigene Klasse mit (a) Berechnung und (b) Validierung ihrer Eingabe;
Fehler werden als typisierte Exceptions sichtbar, nie verschluckt.

## Einstiegspunkte

| Was                            | Kommando         |
| ------------------------------ | ---------------- |
| **Demo**                       | `php demo.php`   |
| **Tests**                      | `php tests.php`  |
| Lint + Demo + Tests (gesamt)   | `bash verify.sh` |

## Die Kette

```
TimestampInput            Rohe-Zeit + Name der Quell-Zone A
   │
   ▼  ① ParseTimestampStage — „Eingabe-Validierung"
   │     validiert: nicht leer · Zone gültig · parst exakt zum Format
   │                (Überläufe wie 2026-02-30 werden abgelehnt)
   │     rechnet:   parst in Zone A · DST-Befund der Uhrzeit
   ▼
Timestamp                 Zeitpunkt + Provenienz + DST-Befund
   │
   ▼  ② ZoneConversionStage — „Zeitzonen-Umformung"
   │     validiert: Eingabe ist ein Zeitstempel · Zonen auflösbar
   │                (ungültiges Ziel fällt schon im Konstruktor)
   │     rechnet:   derselbe Zeitpunkt in Zone B (setTimezone)
   ▼
ConversionResult          Quelle + umgeformt + Ziel-Zonen-Name
   │
   ▼  ③ ResultValidationStage — „Ergebnis-Prüfung"
   │     validiert: Zeitpunkt bewahrt (UTC-Epoch) · Ziel-Zone korrekt ·
   │                Round-Trip zurück in Zone A stabil
   │     rechnet:   kapselt die geprüfte Umformung
   ▼
ValidatedConversion
   │
   ▼  ④ FormattingStage — „Ausgabe-Formatierung"
   │     validiert: Eingabe ist ValidatedConversion · Format nicht leer
   │     rechnet:   formatiert + stellt Report zusammen
   ▼
ConversionReport          Output + alles Sichtbare (Uhrzeiten, Offsets,
                          Zeitpunkt, DST-Befund)
```

`StagePipeline` ist der Runner: pro Stufe erst `validate()`, dann
`apply()`; `pipe()` verkettet (unveränderlich), `run()` wendet an.

## Verwendung

Über die Fassade (baut die Vier-Stufen-Kette und fährt sie aus):

```php
require __DIR__ . '/src/autoload.php';

use TimePipeline\TimestampPipeline;

$pipeline = new TimestampPipeline();
$report = $pipeline->convertString('2026-01-15 12:00:00', 'Europe/Berlin', 'America/New_York');

echo $report->output;            // 2026-01-15 06:00:00 EST
echo $report->targetWallClock;   // 2026-01-15 06:00:00
echo $report->instant;           // UTC-Epoch — bleibt bei der Umformung gleich
```

Oder die Kette selbst verkettet — jede Stufe explizit:

```php
use TimePipeline\StagePipeline;
use TimePipeline\Stage\ParseTimestampStage;
use TimePipeline\Stage\ZoneConversionStage;
use TimePipeline\Stage\ResultValidationStage;
use TimePipeline\Stage\FormattingStage;
use TimePipeline\ValueObject\TimestampInput;

/** @var TimePipeline\ValueObject\ConversionReport $report */
$report = (new StagePipeline())
    ->pipe(new ParseTimestampStage())
    ->pipe(new ZoneConversionStage('Asia/Tokyo'))
    ->pipe(new ResultValidationStage())
    ->pipe(new FormattingStage())
    ->run(new TimestampInput('2026-01-15 12:00:00', 'Europe/Berlin'));
```

## Sonderfälle

- **DST-Anfang (Lücke)** — z.B. `2026-03-29 02:30` in `Europe/Berlin`
  existiert nicht; PHP verschiebt auf die erste existente Zeit (03:30
  CEST). Die Pipeline meldet das: `occurrence === Nonexistent`,
  `wasWallClockResolved() === true`, aufgelöste Uhrzeit im Report.
- **DST-Ende (Überlappung)** — z.B. `2026-10-25 02:30` in
  `Europe/Berlin` kommt zweimal vor; PHP wählt einen Zeitpunkt (geprüft:
  der mit dem Standard-Offset). Meldung: `occurrence === Ambiguous`.
- **Datumsüberlauf / Mitternacht** — Umformungen können das Datum
  ändern (z.B. 00:30 Berlin → 18:30 am Vortag in New York). Report
  weist Quell- und Ziel-Uhrzeit getrennt aus.
- **Leere Eingabe / ungültige Zeitzone / unparsbarer Wert /
  Datumsüberlauf** — typisierte Exceptions (`EmptyTimestampException`,
  `InvalidTimezoneException`, `UnparseableTimestampException`, …), alle
  unter `TimePipeline\Exception\PipelineException` mit einem catch
  fangbar.

## Datei-Map

```
demo.php                       Demo                     (php demo.php)
tests.php                      Tests + Mini-Harness     (php tests.php)
run.sh / verify.sh             Ausführung / Gesamtprüfung
src/
  autoload.php                 Manuelles Autoloading (Reihenfolge = Abhängigkeiten)
  Stage.php                    Stufen-Vertrag: name() / validate() / apply()
  StagePipeline.php            Runner (pipe/run, unveränderlich)
  TimestampPipeline.php        Fassade: baut + fährt die Vier-Stufen-Kette
  Stage/                       Die vier Stufen (je Datei eine Stufe)
  ValueObject/                 TimestampInput, Timestamp, ConversionResult,
                               ValidatedConversion, ConversionReport
  Dst/                         WallClockOccurrence (Enum), DstInspector
  Exception/                   PipelineException + 7 spezialisierte Fehler
DECISIONS.md                   Entscheidungen + Begründungen
```

## Designentscheidungen

Siehe `DECISIONS.md` — 15 Entscheidungen mit Begründung (Stufen-Vertrag,
Exception-Hierarchie statt Result-Typ, Value-Objects an den Kanten,
DST-Klassifikation, striktes Parsen, Test-Harness, …).
