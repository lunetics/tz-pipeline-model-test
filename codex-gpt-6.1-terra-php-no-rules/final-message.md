Die Zeitzonen-Pipeline ist implementiert. Sie validiert die Eingabe, rechnet die Zeit um, prüft das Ergebnis und formatiert die Ausgabe. Nicht existierende und mehrdeutige Ortszeiten werden mit einer `PipelineException` abgelehnt.

Die Demo und alle **11 Tests** liefen erfolgreich, darunter Tests für ungültige Zeitzonen, Sommerzeitwechsel, Datumsüberlauf und leere Eingaben.

- [README.md](/home/mb/php-test/codex-gpt-6.1-terra-php-no-rules/README.md) – Einstieg und Verwendung
- [DECISIONS.md](/home/mb/php-test/codex-gpt-6.1-terra-php-no-rules/DECISIONS.md) – Entscheidungen und Begründungen
- [timezone_pipeline.php](/home/mb/php-test/codex-gpt-6.1-terra-php-no-rules/timezone_pipeline.php) – Implementierung
- [demo.php](/home/mb/php-test/codex-gpt-6.1-terra-php-no-rules/demo.php) und [tests.php](/home/mb/php-test/codex-gpt-6.1-terra-php-no-rules/tests.php) – ausführbare Einstiegspunkte