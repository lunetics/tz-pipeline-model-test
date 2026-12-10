Die Zeitzonen-Pipeline ist umgesetzt. Sie validiert die Eingabe, rechnet den Zeitpunkt in die Zielzone um, prüft das Ergebnis und gibt die Zielzeit mit UTC-Offset und Zonenname aus. Übersprungene und doppelte Ortszeiten in der Quellzone werden mit einer typisierten Exception abgewiesen.

- Demo mit `php demo.php`
- Tests mit `php tests.php`

`bash verify.sh` war erfolgreich. Alle 16 Tests bestanden unter PHP 8.5.4. PHP 8.3 stand für einen eigenen Testlauf nicht zur Verfügung.

Aufrufe und Eingabeformat stehen in der [README.md](/home/mb/php-test/codex-gpt-6.2-sol-php-rules/README.md). Die Entscheidungen zur Sommerzeit und zur Anwendung des Regelwerks stehen in [DECISIONS.md](/home/mb/php-test/codex-gpt-6.2-sol-php-rules/DECISIONS.md).