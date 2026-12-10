# Zeitzonen-Pipeline

Ein Zeitstempel wird in Zone A entgegengenommen, durch eine Kette von
Schritten geführt — **Eingabe validieren → in die Zielzone umformen →
Ergebnis prüfen → ausgeben** — und in Zone B ausgegeben. Derselbe Instant,
zwei Darstellungen.

## Einstiegspunkte

| Einstieg | Kommando |
|---|---|
| Demo | `python3 demo.py` |
| Tests | `python3 -m unittest discover` |
| Vollständiger Check (Kompilieren + Demo + Tests) | `bash verify.sh` |

## Dateien

- `tz_pipeline.py` — Implementierung: Stufen, Fehler, DatenTypen, Verkettung.
- `demo.py` — Demo-Läufe inkl. Fehlerfällen.
- `test_tz_pipeline.py` — unittest-Suite (40 Tests).
- `DECISIONS.md` — getroffene Entscheidungen mit Begründung.
- `PROMPT.md`, `run.sh`, `verify.sh` — bereits vorhanden.

## Die Stufen

Jede Stufe ist eine eigene Klasse mit `validate()` (Validierung ihrer
Eingabe) und `transform()` (Berechnung); `apply()` kombiniert beides.
`TimestampPipeline.run()` wendet die Stufen der Reihe nach an:

1. `ParseStep` — `str` → aware `datetime` in der Quellzone (Zone A).
2. `ConvertStep` — `datetime` → `Conversion`: derselbe Instant in der Zielzone (Zone B).
3. `CheckStep` — `Conversion` → `CheckedConversion`: Instant-Invariante plus `TransitionReport`.
4. `FormatStep` — `CheckedConversion` → menschenlesbarer String.

Fehler sind typisiert (`PipelineError`-Familie: `EmptyInputError`,
`MalformedTimestampError`, `UnknownZoneError`, `NaiveTimestampError`,
`InvariantError`) und werden nie still geschluckt.

## Verwendung

```python
from tz_pipeline import TimestampPipeline

pipeline = TimestampPipeline.standard("Europe/Berlin", "America/New_York")
print(pipeline.run("2026-03-29T01:30:00"))
# source: Europe/Berlin    2026-03-29 01:30:00+01:00 [CET, DST: no]
# target: America/New_York 2026-03-28 20:30:00-04:00 [EDT, DST: yes]
# offset: +01:00 -> -04:00 (delta -05:00, backward) | date shift: -1 day(s)
```

## Anforderungen

Python ≥ 3.11, nur Standardbibliothek (`datetime`, `zoneinfo`,
`dataclasses`, `enum`, `typing`). Die IANA-Zeiten kommen aus dem
systemweiten tzdata.
