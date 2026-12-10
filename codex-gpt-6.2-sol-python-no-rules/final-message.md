Die Zeitzonen-Pipeline ist als Kette aus vier eigenständig prüfbaren Funktionen umgesetzt. Jede Stufe validiert ihre Eingabe und meldet Fehler über typisierte Exceptions.

Übersprungene oder doppelt vorkommende Quellzeiten werden abgewiesen. Bei wiederholten Zielzeiten unterscheidet der UTC-Offset die beiden Vorkommen. Diese Entscheidungen sind in [DECISIONS.md](/home/mb/php-test/codex-gpt-6.2-sol-python-no-rules/DECISIONS.md) dokumentiert.

- **Demo** · `python3 demo.py`
- **Tests** · `python3 -m unittest discover`
- **Eigene Zeitstempel umrechnen** · Beispiel in [README.md](/home/mb/php-test/codex-gpt-6.2-sol-python-no-rules/README.md)

`verify.sh` war erfolgreich. Alle 15 Tests sind bestanden, einschließlich ungültiger Zeitzonen, leerer Eingabe, Sommerzeitwechsel und Datumswechsel über Mitternacht.