Die Zeitzonen-Pipeline ist implementiert. Jede der vier Stufen validiert ihren Eingang; ungültige Werte und inkonsistente Zwischenstände lösen eine `PipelineException` aus. Bei einer doppelt vorkommenden Uhrzeit legt der Eingabe-Offset den gemeinten Zeitpunkt fest.

Die Einstiegspunkte stehen in [README.md](/home/mb/php-test/codex-gpt-6.1-terra-php-rules/README.md), die Entscheidungen und Regelwerksabweichungen in [DECISIONS.md](/home/mb/php-test/codex-gpt-6.1-terra-php-rules/DECISIONS.md).

`verify.sh` lief erfolgreich durch: Demo, Syntaxprüfung und alle zehn Tests bestanden, darunter DST-Lücke und -Überlappung, Datumsüberlauf und ungültige Eingaben. Getestet wurde mit PHP 8.5.4; ein Lauf mit PHP 8.3 steht noch aus.