# Zeitzonen-Pipeline

Voraussetzung ist PHP CLI ab 8.3. Das Programm verwendet nur die PHP-Standardbibliothek.

## Starten

```sh
php demo.php
php tests.php
```

Die Demo zeigt den Jahreswechsel beim Umrechnen von UTC nach Berlin. Mit drei Argumenten lässt sich eine eigene Uhrzeit umrechnen.

```sh
php demo.php '2024-12-31 23:30:00' UTC Europe/Berlin
```

```text
2025-01-01 00:30:00 +01:00 [Europe/Berlin]
```

Die Eingabe erwartet `JJJJ-MM-TT HH:MM:SS` und je einen Zonennamen aus
`DateTimeZone::listIdentifiers()`, etwa `UTC` oder `Europe/Berlin`.
Übersprungene und doppelte Uhrzeiten in der Quellzone sind Eingabefehler.
Die Ausgabe zeigt die lokale Zielzeit, den gültigen UTC-Offset und die
Zielzone. Historische Offsets können zusätzlich Sekunden enthalten.
Eingabefehler erscheinen auf STDERR und beenden die Demo mit Exit-Code 2.

## Schritt-Kette

1. `readInput()` prüft Quellzone und Uhrzeit und bestimmt den eindeutigen Zeitpunkt in UTC.
2. `convertToTarget()` prüft den Zielzonennamen und stellt den Zeitpunkt in der Zielzone dar.
3. `verifyResult()` vergleicht den Zeitpunkt vor und nach der Umrechnung und prüft die Zielzone.
4. `formatResult()` prüft die Sekundengenauigkeit und formatiert die Anzeige.

Der Einstieg `TimeZonePipeline::run()` liefert die Ausgabezeile als String.
Ungültige Eingaben werfen `InvalidTimeInput`, verletzte interne Invarianten
werfen `LogicException`. Die CLI schreibt die Zeile erst nach erfolgreichem
Durchlauf.

Der vorhandene Aufruf `bash verify.sh` führt Syntaxprüfung, Demo und Tests aus.
