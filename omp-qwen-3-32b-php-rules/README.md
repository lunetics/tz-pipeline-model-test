# Zeitzonen-Pipeline als Schritt-Kette

Eigenständiges PHP-Programm (PHP ≥ 8.3, `strict_types=1`, keine Abhängigkeiten,
kein Composer, kein Framework — nur die PHP-Standardbibliothek): Ein
Zeitstempel wird in Zone A entgegengenommen, durch die Pipeline geführt —
**Eingabe validieren → in die Zielzone umformen → Ergebnis prüfen → ausgeben**
— und in Zone B ausgegeben.

## Einstiegspunkte

| Was | Befehl |
|---|---|
| Demo | `php demo.php` |
| Tests | `php tests.php` |
| Lint + Demo + Tests (Gate) | `bash verify.sh` |

## Die Schritt-Kette

Jede Stufe ist eine eigene Klasse mit (a) Berechnung und (b) Validierung
ihrer Eingabe; `TimestampPipeline::run()` wendet sie in dieser Reihenfolge
an. Fehler werden als typisierte Exceptions sichtbar (`PipelineException`
mit vier Unterklassen) — kein stilles Schlucken.

| Stufe | Klasse | (a) Berechnung | (b) Validierung |
|---|---|---|---|
| 1 — Eingabe validieren | `ValidateInputStage` | Parsing mit Offset- und DST-Politik → `Timestamp` | leere Eingabe, Form, Kalendertag |
| 2 — Umformen | `ConvertToTargetZoneStage` | `setTimezone` in Zone B (derselbe instant) | Zielzonen-Vertrag |
| 3 — Ergebnis prüfen | `VerifyResultStage` | (Durchreich des geprüften Werts) | instant erhalten, Ergebnis liegt in Zielzone |
| 4 — Ausgeben | `FormatOutputStage` | Format `Y-m-d H:i:sP` + Zonenname | Ergebnis ist benennbar |

Eingabevertrag: `YYYY-MM-DD[ T]HH:MM[:SS]`, optionaler Offset (`Z`, `+HH:MM`,
`+HHMM`, `+HH`). Ein Offset sticht die Zone A; ohne Offset wird in Zone A
gedeutet. DST-Doppelung → frühere Instanz, DST-Lücke → nach vorn verschoben.

## Aufbau

```
src/autoload.php                        PSR-4-Autoloader (App\ → src/), Prozesszone UTC
src/Timezone/Domain/Model/              Timestamp (instant), ZoneName (geprüfter Zonenname)
src/Timezone/Domain/Exception/          PipelineException + typisierte Unterklassen
src/Timezone/Pipeline/Stage/            die vier Pipeline-Stufen
src/Timezone/Pipeline/                  TimestampPipeline (Verdrahtung der Kette)
demo.php · tests.php                    Einstiegspunkte (Mini-Test-Harness)
```

## Entscheidungen

`DECISIONS.md` hält die One-Shot-Entscheidungen mit Begründung — inklusive
der Regelwerksteile aus `~/Projekte/master-rules`, die für dieses
Einzel-Skript nicht anwendbar waren.
