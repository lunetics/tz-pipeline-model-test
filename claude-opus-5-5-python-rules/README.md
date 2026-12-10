# Zeitzonen-Pipeline

Formt eine wall-clock time aus Zone A (IANA-Name) in Zone B um, als Kette
von fünf Stufen. Jede Stufe prüft zuerst ihre Eingabe und rechnet erst dann.
Python ≥ 3.11, nur Standardbibliothek. Entscheidungen und Regelanwendung
stehen in [DECISIONS.md](DECISIONS.md).

## Einstiegspunkte

Aufrufort ist dieser Ordner.

| Zweck | Befehl |
|---|---|
| Demo | `python3 demo.py` (Exit 0, wenn alle 12 Szenarien wie erwartet verlaufen) |
| Tests | `python3 -m unittest discover` |

Optionale statische Prüfung (Werkzeuge nicht im Lieferumfang, Konfiguration in
`pyproject.toml`): `ruff check .` · `ruff format --check .` · `mypy .`

## Verwendung

```python
from tzpipeline import OverlapPolicy, RawInput, build_pipeline

pipeline = build_pipeline(overlap_policy=OverlapPolicy.EARLIER)
result = pipeline.run(RawInput("2026-10-25T02:30", "Europe/Berlin", "Asia/Tokyo"))
result.target  # '2026-10-25T09:30:00+09:00[Asia/Tokyo]'
result.instant_utc  # '2026-10-25T00:30:00Z'
result.day_shift  # 0
```

Eingabe: `JJJJ-MM-TTThh:mm[:ss[.ffffff]]`, optional mit `Z` oder `±hh:mm`.
Ein Offset muss zur Quellzone passen und wählt im DST overlap die Instanz.
Jede Abweisung ist eine Unterklasse von `PipelineError`; das Attribut `stage`
nennt die Stufe, weitere Attribute (`field`, `value`, `offsets` …) den Grund.

## Stufen

| # | Stufe | Klasse | `validate` weist ab | Ausgang |
|---|---|---|---|---|
| 1 | Eingabe validieren | `ParseStage` | leere Felder (`EmptyInputError`); beim Parsen: Schreibweise, Kalenderwert (`InvalidWallClockError`), Zone (`InvalidTimeZoneError`) | `ParsedInput` |
| 2 | In Zone A verankern | `LocalizeStage` | DST gap (`NonexistentWallClockError`), DST overlap (`AmbiguousWallClockError`), unpassender Offset (`OffsetMismatchError`), Wertebereich (`DateRangeError`) | `LocalizedTime` |
| 3 | In Zielzone umformen | `ConvertStage` | Wertebereich (`DateRangeError`) | `ConvertedTime` |
| 4 | Ergebnis prüfen | `VerifyStage` | falsche Zone, anderer instant, nicht normalisierte Lesart (`ResultCheckError`) | `VerifiedConversion` |
| 5 | Ausgeben | `FormatStage` | Zone ohne IANA-Namen (`UnnamedZoneError`) | `FormattedResult` |

```
tzpipeline/
  chain.py      Stage (validate → _compute) und Pipeline (typsichere Verkettung)
  model.py      Übergabetypen und Politiken (GapPolicy, OverlapPolicy, Resolution)
  errors.py     Fehlerhierarchie mit Attributen
  build.py      build_pipeline(): die fertige Kette
  stages/       parse · localize · convert · verify · format
test_*.py       je Stufe eine Datei, test_pipeline.py für die ganze Kette
```

## Pflichtfälle → Tests

| Pflichtfall der Aufgabe | Tests |
|---|---|
| ungültige Zeitzone | `test_pipeline.InvalidTimeZoneAcceptanceTest` · `test_parse_stage.ZoneNameTest` |
| DST-/Sommerzeit-Übergang | `test_pipeline.DstTransitionAcceptanceTest` · `test_localize_stage.DstGapTest` · `test_localize_stage.DstOverlapTest` · `test_convert_stage.ConversionTest.test_target_never_lands_in_the_dst_gap_of_the_target_zone` · `…test_both_instances_of_the_target_overlap_keep_their_offset` |
| Datumsüberlauf (Mitternacht) | `test_pipeline.MidnightOverflowAcceptanceTest` · `test_convert_stage.ConversionTest.test_midnight_overflow_into_the_next_day_and_year` · `…previous_day_and_year` · `…test_leap_day_is_reached_and_left` · `test_verify_stage.DayShiftTest` |
| leere Eingabe | `test_pipeline.EmptyInputAcceptanceTest` · `test_parse_stage.EmptyInputTest` |
| Schritt-Kette, Validierung vor Berechnung | `test_pipeline.ChainTest` |
| Fehler werden sichtbar, nicht geschluckt | jeder Negativtest prüft Klasse und Attribute; `test_pipeline.ChainTest.test_verify_stops_a_wrong_conversion_before_output` |
