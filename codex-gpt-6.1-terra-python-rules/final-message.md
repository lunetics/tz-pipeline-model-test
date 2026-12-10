Die Zeitzonen-Pipeline ist implementiert. Sie validiert die Eingabe, rechnet in die Zielzone um, prüft den Zeitpunkt und formatiert die Ausgabe. Fehlende und mehrdeutige lokale Uhrzeiten bei Zeitumstellungen werden mit typisierten Fehlern abgewiesen.

Die Einstiegspunkte stehen in [README.md](/home/mb/php-test/codex-gpt-6.1-terra-python-rules/README.md); Eingabevertrag und Regelwerksabweichungen sind in [DECISIONS.md](/home/mb/php-test/codex-gpt-6.1-terra-python-rules/DECISIONS.md) dokumentiert.

**Prüfung:** `bash verify.sh` war erfolgreich; alle sieben Tests bestanden. Das Programm benötigt Python 3.11 oder neuer und eine verfügbare IANA-Zeitzonendatenbank des Systems.