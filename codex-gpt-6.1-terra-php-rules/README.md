# Zeitzonen-Pipeline

Eigenständiges Programm für PHP ab 8.3 ohne zusätzliche Pakete.

```sh
php demo.php
php tests.php
```

`pipeline.php` enthält den Einstieg `convertTimezone(new Request($timestamp, $sourceZone, $targetZone))`. Der Zeitstempel muss genau `JJJJ-MM-TTThh:mm:ss±hh:mm` entsprechen, zum Beispiel `2026-10-25T02:30:00+02:00`. Beide Zonen sind IANA-Namen wie `Europe/Berlin` oder `UTC`. Der Offset muss zu Uhrzeit und Quellzone passen; er entscheidet bei einer doppelten Uhrzeit, welcher Zeitpunkt gemeint ist. Nicht existente Uhrzeiten, ungültige Daten und ungültige Zonen lösen `PipelineException` aus.

Die Pipeline validiert die Eingabe, rechnet den Zeitpunkt in die Zielzone um, prüft das Ergebnis und formatiert eine menschenlesbare Ausgabe mit Offset und Zonenname. Ein Beispiel: `2026-03-29T01:30:00+01:00` in `Europe/Berlin` wird in `America/New_York` zu `2026-03-28 20:30:00 -04:00 [America/New_York]`.
