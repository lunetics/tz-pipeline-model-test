Die Zeitzonen-Pipeline ist umgesetzt. Vier getrennte Stufen validieren die Eingabe, rechnen über UTC um, prüfen den Ergebniszeitpunkt und formatieren die Zielzeit mit UTC-Offset und IANA-Zonenname. Übersprungene und doppelte Quellzeiten werden mit unterschiedlichen Exception-Typen abgewiesen.

```sh
python3 demo.py
python3 -m unittest discover
```

Alle 18 Tests bestanden unter Python 3.11 und 3.14. Auch `verify.sh`, Ruff und mypy strict liefen erfolgreich.

Eingabeformat und Beispielaufrufe stehen in [README.md](/home/mb/php-test/codex-gpt-6.2-sol-python-rules/README.md). Die Entscheidungen zur Sommerzeit, zur UTC-Verarbeitung und die Abweichungen vom Regelkanon sind in [DECISIONS.md](/home/mb/php-test/codex-gpt-6.2-sol-python-rules/DECISIONS.md) dokumentiert.