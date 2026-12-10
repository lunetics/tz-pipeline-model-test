# Zeitzonen-Pipeline

Das Programm rechnet eine lokale Uhrzeit aus einer IANA-Quellzone in eine
IANA-Zielzone um. Es benötigt Python 3.11 oder neuer und eine IANA-Zeitzonendatenbank
des Betriebssystems. Python-Pakete müssen dafür nicht installiert werden.
[Python-Dokumentation zu den Zeitzonendaten](https://docs.python.org/3.11/library/zoneinfo.html#data-sources)

## Ausführen

Im Verzeichnis dieser Datei ausführen.

```sh
python3 demo.py
python3 -m unittest discover
```

Die Demo gibt `2026-03-29T03:30:00+02:00 [Europe/Berlin]` aus. Für eine eigene
Umrechnung folgen drei Argumente in der Reihenfolge **Ortszeit, Quellzone,
Zielzone**.

```sh
python3 demo.py 2026-12-31T23:45:12.123456 Europe/London Asia/Kolkata
```

Ergebnis ist `2027-01-01T05:15:12.123456+05:30 [Asia/Kolkata]`.

Die Eingabe hat das Format `YYYY-MM-DDTHH:MM`, optional mit `:SS` und danach
einem Punkt und genau sechs Nachkommastellen. Die separat übergebene Quellzone
bestimmt den Offset. Übersprungene und doppelte Ortszeiten in der Quellzone
werden jeweils mit einem eigenen Fehlertyp gemeldet. Die Kommandozeile schreibt
Eingabefehler auf stderr und liefert Exit-Code 2.

## Verarbeitung

1. `ParseInput` prüft Pflichtfelder, Format und Zonen und ermittelt den
   eindeutigen UTC-Zeitpunkt.
2. `ConvertTime` prüft UTC-Bezug und Zielzone und berechnet die Zielortszeit.
3. `VerifyResult` prüft Zielzone und lokale Darstellung per Rückumrechnung und
   vergleicht den Ergebniszeitpunkt mit dem ursprünglichen UTC-Zeitpunkt.
4. `FormatOutput` prüft die für die Anzeige nötigen Zonenangaben und liefert
   die Ortszeit mit UTC-Offset und IANA-Zonennamen. `demo.py` schreibt sie auf
   stdout.

Für Aufrufe aus Python akzeptiert `convert_timestamp` eine `ConversionRequest`
und gibt den formatierten Text zurück. Die Unterklassen von `PipelineError`
tragen das betroffene Feld und den zugehörigen Wert in `field` und `value`.

## Abdeckung

| Vertrag | Test |
|---|---|
| Ungültige Quell- und Zielzonen | `test_rejects_unavailable_or_malformed_zone` |
| Leere Pflichtfelder | `test_rejects_empty_fields`, `test_explicit_empty_argument_fails` |
| Sommerzeitbeginn und Rückstellung in der Zielzone | `test_crosses_spring_transition_in_target_zone`, `test_distinguishes_both_occurrences_in_target_zone` |
| Lücke und doppelte Uhrzeit in der Quellzone | `test_rejects_gap_in_source_zone`, `test_rejects_overlap_in_source_zone` |
| Tages- und Jahreswechsel | `test_crosses_midnight_and_preserves_microseconds` |
| Umrechnung außerhalb des darstellbaren Jahresbereichs | `test_conversion_range_error_is_typed` |
| Eingangsvertrag jeder Stufe | `test_rejects_invalid_timestamp_formats`, `test_converter_requires_utc_instant`, `test_verifier_rejects_wrong_zone_with_same_offset`, `test_verifier_rejects_wrong_occurrence_in_overlap`, `test_verifier_rejects_nonexistent_target_label`, `test_formatter_requires_named_zone` |
| Kommandozeileneinstieg und fehlendes Argument | `test_demo_outputs_expected_time`, `test_explicit_arguments_run_the_same_pipeline`, `test_missing_argument_does_not_run_demo` |

Die fachlichen und technischen Entscheidungen stehen in [DECISIONS.md](DECISIONS.md).
