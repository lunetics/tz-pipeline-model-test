# Zeitzonen-Pipeline

Voraussetzungen: Python 3.11 oder neuer und eine verfügbare IANA-Zeitzonendatenbank des Betriebssystems. Keine zusätzlichen Python-Pakete.

```sh
python3 demo.py
python3 -m unittest discover
```

Die Funktion `convert(Request(timestamp, source_zone, target_zone))` nimmt einen lokalen ISO-Zeitstempel **ohne Offset** und zwei IANA-Zonennamen entgegen, etwa `Request("2024-01-01T12:00", "Europe/Berlin", "UTC")`. Sie liefert einen ISO-Zeitstempel mit Offset und Zonennamen. Ungültige Eingaben und Fehler in den Stufen werden als Unterklassen von `PipelineError` gemeldet. Nicht existierende oder mehrdeutige lokale Uhrzeiten werden abgewiesen.

Die Stufen `ValidateInput`, `ConvertTime`, `VerifyResult` und `FormatOutput` validieren jeweils ihre Eingabe. Die Ergebnisprüfung vergleicht die Zeitpunkte in UTC und prüft die Zielzone.
