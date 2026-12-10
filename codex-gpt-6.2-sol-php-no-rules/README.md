# Zeitzonen-Pipeline

Das Programm rechnet eine lokale Uhrzeit aus einer Quellzone in eine Zielzone um und gibt den Zeitpunkt mit UTC-Offset und Zielzonenkennung aus. Es benötigt PHP ab 8.3 und verwendet die PHP-Standardbibliothek.

## Demo

```sh
php demo.php
```

Die Demo rechnet `2025-03-30 01:30:00` von `UTC` nach `Europe/Berlin` um. Für einen eigenen Zeitstempel werden drei Argumente übergeben.

```sh
php demo.php '2025-12-31 15:00:00' UTC Asia/Tokyo
# 2026-01-01 00:00:00 +09:00 [Asia/Tokyo]
```

Die Zeitangabe hat das Format `YYYY-MM-DD HH:MM:SS`. Für beide Zonen gelten die IANA-Kennungen aus der Standardliste von PHP, etwa `Europe/Berlin`, `America/New_York` oder `UTC`. Die unterstützten Eingabe- und Ausgabejahre reichen von 0001 bis 9999, soweit der Zeitstempelbereich der PHP-Installation dies zulässt. Die Ausgabe enthält bei historischen Offsets gegebenenfalls auch Offset-Sekunden.

Ortszeiten, die in der Quellzone übersprungen werden oder doppelt vorkommen, führen zu einer Fehlermeldung. Die Demo schreibt Pipeline-Fehler auf STDERR und endet mit Status 1. Bei einer falschen Argumentzahl zeigt sie den Aufruf an und endet mit Status 2.

## Tests

```sh
php tests.php
```

Die Tests decken unter anderem ungültige Zonen, leere Eingaben, Sommerzeitwechsel, Mitternachtsüberläufe und die Eingabeprüfungen der Folgestufen ab. Bei einem fehlgeschlagenen Test endet das Testprogramm mit Status 1.

## Schritt-Kette

`Pipeline::run()` ruft vier einzeln aufrufbare Stufen auf.

1. `ValidateInput` prüft Zeitformat, Kalenderwerte und Zonenkennungen und bestimmt den eindeutigen Quellzeitpunkt.
2. `ConvertTimezone` prüft die Sekundenpräzision und stellt den Zeitpunkt in der Zielzone dar.
3. `VerifyResult` vergleicht Zielzone und absoluten Zeitpunkt mit dem Umrechnungsauftrag und gibt die geprüfte Zielzeit weiter.
4. `FormatOutput` prüft Jahr und Präzision und erzeugt die Ausgabezeile.

Die Implementierungsentscheidungen stehen in [DECISIONS.md](DECISIONS.md).
