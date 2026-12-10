# Zeitzonen-Pipeline

Benötigt PHP 8.3 oder neuer, ohne weitere Abhängigkeiten.

```sh
php demo.php
php tests.php
```

`convertTimezone(new TimeRequest($zeitstempel, $quellzone, $zielzone))` führt Validierung, Umrechnung, Ergebnisprüfung und Formatierung nacheinander aus. Der Zeitstempel verwendet genau `YYYY-MM-DD HH:MM:SS`, die Zonen sind IANA-Namen wie `Europe/Berlin` oder `UTC`. Das Ergebnis enthält Ortszeit, UTC-Offset und Zielzone. Ungültige Eingaben und nicht eindeutige Ortszeiten lösen `PipelineException` aus. Die Demo meldet solche Fehler auf stderr und beendet sich mit Status 1.
