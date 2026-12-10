# Zeitzonen-Pipeline als Schritt-Kette

Ein Zeitstempel wird in Zone A entgegengenommen und in Zone B ausgegeben. Fünf
Stufen, jede eine eigene Klasse mit `validate_input` und `compute`:

1. `InputValidationStage` — Strings prüfen und parsen (leer, Form, Kalenderwert, IANA-Zone)
2. `SourceResolutionStage` — wall-clock time → instant (UTC); DST gap und overlap per Politik
3. `ZoneConversionStage` — instant → Zielzone
4. `ResultVerificationStage` — Gegenprobe (gleicher instant, richtiger Offset)
5. `OutputFormattingStage` — `ConversionResult`

Python ≥ 3.11 (getestet mit 3.14), nur Standardbibliothek.

## Einstiegspunkte

- Demo: `python3 demo.py`
- Tests: `python3 -m unittest discover` (aus diesem Ordner)
- Gesamtlauf: `bash verify.sh`

## Nutzung

```python
from tzpipeline import convert_timestamp, GapPolicy

r = convert_timestamp("2026-12-31 23:30", "Europe/Berlin", "Asia/Tokyo")
r.target_local      # '2027-01-01T07:30:00+09:00'
r.instant_utc       # '2026-12-31T22:30:00Z'
r.date_shift_days   # 1
```

Alle erwarteten Fehler sind `PipelineError`-Unterklassen mit den Attributen
`stage`, `field`, `value`. Entscheidungen und Begründungen: `DECISIONS.md`.
