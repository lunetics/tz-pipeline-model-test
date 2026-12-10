Die Zeitzonen-Pipeline ist in [Pipeline.php](/home/mb/php-test/codex-gpt-6.2-sol-php-no-rules/Pipeline.php) implementiert. Vier typisierte Stufen validieren die Eingabe, rechnen die Zeit um, prüfen das Ergebnis und formatieren die Ausgabe. Jede Stufe meldet ungültige Eingaben mit einer typisierten Exception.

- Demo mit `php demo.php`
- Tests mit `php tests.php`

Die [README.md](/home/mb/php-test/codex-gpt-6.2-sol-php-no-rules/README.md) dokumentiert beide Aufrufe. Die [DECISIONS.md](/home/mb/php-test/codex-gpt-6.2-sol-php-no-rules/DECISIONS.md) begründet das sekundengenaue Eingabeformat und die Entscheidung, übersprungene oder mehrdeutige Ortszeiten in der Quellzone zurückzuweisen.

`bash verify.sh` war unter PHP 8.5.4 erfolgreich. Alle 11 Tests bestanden, einschließlich ungültiger Zeitzonen, Sommerzeitwechsel, Mitternachtsüberlauf und leerer Eingabe.