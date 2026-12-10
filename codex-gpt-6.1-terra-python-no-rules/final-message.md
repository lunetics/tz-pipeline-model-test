Die Zeitzonen-Pipeline ist umgesetzt: Vier getrennte Stufen validieren und verarbeiten die Eingabe, prüfen das Ergebnis und formatieren die Ausgabe. Fehler werden über typisierte Exceptions gemeldet.

Mehrdeutige und nicht existierende Ortszeiten werden bewusst abgelehnt; die Begründungen stehen in [DECISIONS.md](/home/mb/php-test/codex-gpt-6.1-terra-python-no-rules/DECISIONS.md). [README.md](/home/mb/php-test/codex-gpt-6.1-terra-python-no-rules/README.md) dokumentiert die Nutzung.

Die Demo läuft mit `python3 demo.py`. Alle acht Tests bestehen mit `python3 -m unittest discover`, einschließlich Sommerzeitübergang, Datumsüberlauf, ungültiger Zeitzone und leerer Eingabe. Benötigt werden Python 3.11 oder neuer und die IANA-Zeitzonendaten des Betriebssystems.