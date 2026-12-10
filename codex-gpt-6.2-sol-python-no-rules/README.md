# Zeitzonen-Pipeline

Das Programm wandelt eine lokale Uhrzeit aus einer IANA-Zeitzone in eine
andere um und gibt den Zeitstempel mit UTC-Offset und Zielzone aus.
Es benötigt Python 3.11 oder neuer und eine IANA-Zeitzonendatenbank des
Betriebssystems. Python-Pakete müssen dafür nicht installiert werden.

## Starten

| Aktion | Befehl |
| --- | --- |
| Demo mit Beispielumrechnungen starten | `python3 demo.py` |
| Tests ausführen | `python3 -m unittest discover` |

Eigene Zeitstempel lassen sich über die Funktion `convert_timestamp` umrechnen.

```python
from timezone_pipeline import convert_timestamp

print(convert_timestamp("2024-12-31T23:30:00", "America/New_York", "Europe/Berlin"))
# 2025-01-01T05:30:00+01:00 [Europe/Berlin]
```

Die Eingabe verwendet `JJJJ-MM-TTThh:mm:ss` mit optionalem Sekundenbruchteil
aus einem Punkt und 1 bis 6 Ziffern. Die Quellzone steht im zweiten Argument.
Bei einer durch Zeitumstellung übersprungenen oder doppelt vorkommenden
Quellzeit meldet die Pipeline `NonexistentTimeError` bzw. `AmbiguousTimeError`.
Aufrufer können alle Pipeline-Fehler über `PipelineError` behandeln.

## Verarbeitung

1. `validate_input` prüft Zeitstempel und Zonennamen und bestimmt einen eindeutigen UTC-Zeitpunkt.
2. `convert_to_target` prüft den Zeitpunkt und die Zielzone und berechnet die lokale Zielzeit.
3. `verify_result` prüft Zielzone, UTC-Zeitpunkt und Gültigkeit der lokalen Zielzeit.
4. `format_output` prüft die Zeitzonenangabe und formatiert den Zeitstempel als Text.
