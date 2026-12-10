# Zeitzonen-Pipeline als Schritt-Kette

Ein Zeitstempel wird als Ortszeit in **Zone A** entgegengenommen, durch eine
Kette einzelner Stufen geführt und als Ortszeit in **Zone B** ausgegeben.
Python ≥ 3.11, nur Standardbibliothek (`datetime`, `zoneinfo`, `dataclasses`,
`enum`, `abc`, `typing`, `argparse`, `unittest`).

## Einstiegspunkte

| Zweck | Befehl |
|---|---|
| Demo (kommentierte Szenarien) | `python3 demo.py` |
| Tests | `python3 -m unittest discover` |
| Einzelne Umrechnung (CLI) | `python3 demo.py "2026-12-31T23:30" Europe/Berlin Asia/Tokyo` |
| CLI mit DST-Policy | `python3 demo.py "2026-10-25T02:30" Europe/Berlin UTC --ambiguous later` |
| Gesamtprüfung (Compile + Demo + Tests) | `bash verify.sh` |

Exit-Codes der CLI: `0` Erfolg · `1` fachlicher Fehler (typisierte
`PipelineError`, Meldung auf stderr) · `2` falsche Argumente.

Voraussetzung: die IANA-Zeitzonendatenbank des Systems (unter Linux/macOS
vorhanden; unter Windows bräuchte `zoneinfo` das Paket `tzdata`, das hier
bewusst nicht installiert wird).

## Die Kette

```
ConversionRequest ──parse──▶ ParsedRequest ──localize──▶ LocalizedTime
   (rohe Strings)             (naive Wanduhr,            (eindeutiger Zeitpunkt
                               ZoneInfo A/B,              in Zone A + Auflösungs-
                               optionaler Offset)         vermerk)
      ──convert──▶ ConvertedTime ──verify──▶ VerifiedConversion ──format──▶ FormattedResult
                   (Zeitpunkt in Zone B,     (geprüft + Tages-          (ISO-Text + Anzeige-
                    noch ungeprüft)           wechsel day_shift)         zeile für Zone B)
```

| # | Stufe (`name`) | Klasse | Validiert (Eingabe) | Berechnet |
|---|---|---|---|---|
| 1 | `parse` | `ParseStage` | kein Feld leer/nur Leerraum | ISO-8601 parsen (Uhrzeit Pflicht), Zonen auflösen |
| 2 | `localize` | `LocalizeStage` | Wanduhr ist naiv | Wanduhr → Zeitpunkt; DST-Lücke/-Doppelung per Policy; Offset gegen Zone prüfen |
| 3 | `convert` | `ConvertStage` | Zeitpunkt trägt `ZoneInfo` | `astimezone(Zone B)`; Bereichsüberlauf abfangen |
| 4 | `verify` | `VerifyStage` | Quelle/Ziel tragen `ZoneInfo` | Gegenprüfung: richtige Zone, gleicher Moment, kanonische Ortszeit; `day_shift` |
| 5 | `format` | `FormatStage` | `ZoneInfo` vorhanden, `day_shift` konsistent | ISO-String + Anzeigezeile inkl. „+1 Tag“ und DST-Hinweis |

Jede Stufe erbt von `Stage[In, Out]` und implementiert genau `validate()` und
`compute()`; `Stage.run()` ruft beide in fester Reihenfolge auf und trägt den
Stufennamen in jeden fachlichen Fehler ein (`error.stage`).

Die Schritte aus der Aufgabe – *Eingabe validieren → umformen → Ergebnis
prüfen → ausgeben* – entsprechen `parse`+`localize` → `convert` → `verify` →
`format`. Warum „Eingabe validieren“ zwei Stufen sind, steht in
[DECISIONS.md](DECISIONS.md).

## Verwendung als Bibliothek

```python
from tzpipeline import (
    AmbiguousTimePolicy,
    ConversionRequest,
    PipelineError,
    build_pipeline,
)

pipeline = build_pipeline(ambiguous=AmbiguousTimePolicy.LATER)
try:
    result = pipeline.run(ConversionRequest("2026-12-31T23:30", "Europe/Berlin", "Asia/Tokyo"))
    print(result.display)  # 2027-01-01 07:30:00 JST (UTC+09:00) [Asia/Tokyo], +1 Tag
    print(result.iso)  # 2027-01-01T07:30:00+09:00
    print(result.conversion.day_shift)  # 1
except PipelineError as error:
    print(type(error).__name__, error.stage, error.message)
```

Eigene Ketten lassen sich typsicher zusammenstecken; der Typchecker lehnt eine
falsche Reihenfolge ab (z. B. `convert` direkt nach `parse`):

```python
from tzpipeline import Pipeline
from tzpipeline.stages import ConvertStage, LocalizeStage, ParseStage

partial = Pipeline.start(ParseStage()).then(LocalizeStage()).then(ConvertStage())
```

## Eingabeformat

- **Zeitstempel:** ISO 8601 mit Uhrzeit, z. B. `2026-03-29T14:30`,
  `2026-03-29 14:30:15.250`, `20260329T1430`. Ein reines Datum wird abgelehnt
  (keine stille Annahme von 00:00).
- **Optionaler Offset:** `2026-10-25T02:30+01:00` legt den Zeitpunkt fest
  (löst so die doppelte Stunde auf). Der Offset muss zu Zone A passen, sonst
  `OffsetMismatchError`.
- **Zonen:** IANA-Namen in exakter Schreibweise (`Europe/Berlin`, `UTC`),
  abgeglichen mit `zoneinfo.available_timezones()` – dadurch auf allen
  Plattformen gleich streng (auch auf macOS, dessen Dateisystem Groß-/
  Kleinschreibung sonst ignorieren würde). Umgebender Leerraum wird in allen
  Feldern entfernt.

## Fehler (typisiert, nie still geschluckt)

```
PipelineError                         .stage = Name der fehlgeschlagenen Stufe
├── InputError                        vom Aufrufer behebbar
│   ├── EmptyInputError               .field_name
│   ├── InvalidTimestampError         .value, .reason
│   ├── InvalidTimezoneError          .field_name, .zone_name, .reason
│   ├── OffsetMismatchError           .given_offset, .zone_offset
│   └── LocalTimeError                .wall_time, .zone_key, .offset_before/.offset_after
│       ├── NonexistentLocalTimeError DST-Lücke (Vorstellung)
│       └── AmbiguousLocalTimeError   doppelte Stunde (Rückstellung)
├── DateOverflowError                 Ergebnis außerhalb Jahr 1 … 9999
├── StageContractError                Stufe bekam vertragswidrige Daten
└── ResultVerificationError           Ergebnisprüfung fand Inkonsistenz
```

Policies für Zeitumstellungen (Standard jeweils `RAISE`):

- `AmbiguousTimePolicy`: `RAISE` · `EARLIER` (erstes Vorkommen, `fold=0`) · `LATER` (zweites, `fold=1`)
- `NonexistentTimePolicy`: `RAISE` · `SHIFT_FORWARD` (um die Lückenlänge nach vorn, 02:30 → 03:30)

Wird eine Policy angewandt, vermerkt das Ergebnis dies (`LocalTimeResolution`)
und die Anzeigezeile enthält einen Hinweis.

## Projektstruktur

```
demo.py                     Szenario-Demo + Mini-CLI
tzpipeline/
  __init__.py               öffentliche API
  errors.py                 Fehlerhierarchie
  models.py                 Datenträger zwischen den Stufen, Policies
  stage.py                  abstrakte Stufe (validate + compute, Template Method)
  pipeline.py               unveränderliche, typsichere Verkettung
  factory.py                build_pipeline(): Standardkette
  timemath.py               reine Zeit-Hilfsfunktionen
  stages/
    parse.py  localize.py  convert.py  verify.py  format.py
test_parse_stage.py         Stufe 1: leere Eingabe, ungültige Zone, Formate
test_localize_stage.py      Stufe 2: DST-Lücken, doppelte Stunden, Offsets
test_convert_stage.py       Stufe 3: Mitternacht/Datumswechsel, Bereichsüberlauf
test_verify_stage.py        Stufe 4: Gegenprüfung, Tageswechsel
test_format_stage.py        Stufe 5: Ausgabeformat
test_pipeline.py            Verkettung + End-to-End-Pflichtfälle
test_timemath.py            Hilfsfunktionen
test_demo.py                Demo/CLI
```

## Abdeckung der Pflicht-Testfälle

| Pflichtfall | Wo |
|---|---|
| ungültige Zeitzone | `test_parse_stage.InvalidTimezoneTest` (unbekannt, falsche Schreibweise, Verzeichnis, Pfad-Traversal, absoluter Pfad, Nicht-TZif-Datei, unlesbare Datei); `test_pipeline.RequiredScenariosEndToEndTest.test_invalid_*` |
| DST-/Sommerzeit-Übergang | `test_localize_stage.DaylightSavingGapTest` / `DaylightSavingAmbiguityTest` (Berlin, New York, Sydney, Lord Howe mit 30 min, Samoa 2011, Dublin); `ExplicitOffsetTest`; `test_convert_stage.TargetSideDaylightSavingTest`; End-to-End `test_spring_forward_*`, `test_fall_back_*` |
| Datumsüberlauf (Mitternacht) | `test_convert_stage.MidnightRolloverTest` (±1 Tag, Jahreswechsel, Schalttag, −2 Tage über Datumsgrenze, exakt 00:00); `DateRangeOverflowTest` (Jahr 9999/1); `test_verify_stage` (`day_shift`); End-to-End `test_midnight_rollover_*`, `test_rollover_*` |
| leere Eingabe | `test_parse_stage.EmptyInputTest` (`""`, `" "`, `"\t\n "` je Feld); End-to-End `test_empty_timestamp`, `test_blank_zone` |
