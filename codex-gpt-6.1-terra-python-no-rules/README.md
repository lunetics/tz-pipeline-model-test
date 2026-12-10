# Zeitzonen-Pipeline

Eigenständiges Python-3.11-Programm ohne externe Python-Pakete. Voraussetzung sind verfügbare IANA-Zeitzonendaten des Betriebssystems (für `zoneinfo`).

- Demo: `python3 demo.py`
- Tests: `python3 -m unittest discover`

Die API `convert(Request(zeitstempel, quellzone, zielzone))` erwartet eine lokale ISO-8601-Datumszeit ohne Offset und zwei IANA-Zonennamen, z. B. `Europe/Berlin`. Das Ergebnis enthält ISO-8601-Zeit, UTC-Offset und Zielzone. Die Demo zeigt ein festes Beispiel; die API kann mit eigenen Werten aufgerufen werden.

Die vier Stufen `ValidateInput`, `ConvertZone`, `CheckResult` und `FormatOutput` validieren jeweils ihre Eingabe. Fehler sind als `PipelineError` und spezialisierte Unterklassen sichtbar. Entscheidungen und Umgang mit Sommerzeit stehen in [DECISIONS.md](DECISIONS.md).
