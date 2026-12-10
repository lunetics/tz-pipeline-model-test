# Implementierungsentscheidungen

| Entscheidung | Begründung |
|---|---|
| Die lokale Zeit wird sekundengenau als `YYYY-MM-DD HH:MM:SS` angegeben. Quell- und Zielzone sind eigene Argumente und verwenden PHPs Standardliste der IANA-Kennungen. | Ein einheitliches Format mit benannter Zone lässt sich eindeutig prüfen und verwendet die historischen und saisonalen Regeln der installierten Zeitzonendaten. |
| Zeitangaben müssen nach dem Parsen exakt dem Eingabestring entsprechen. Eingabe- und Ausgabejahre liegen zwischen 0001 und 9999. | Der Vergleich erkennt automatische Kalenderkorrekturen, etwa den Überlauf eines ungültigen Februardatums. Die Jahresgrenzen halten das Ausgabeformat vierstellig. |
| Nur eine Ortszeit mit genau einem passenden absoluten Zeitpunkt wird angenommen. Die Kandidaten ergeben sich aus den UTC-Offsets in einem Fenster von zwei Tagen beiderseits der Ortszeit und werden durch Rückumrechnung überprüft. | Das Fenster umfasst die möglichen Kandidaten, da die IANA-Offsets betragsmäßig unter einem Tag liegen. Die Rückumrechnung erfasst auch Änderungen um andere Beträge als eine Stunde. Bei null oder mehreren Kandidaten wäre eine automatische Auswahl eine fachliche Annahme. |
| Unveränderliche Zeitobjekte und typisierte Übergabewerte verbinden die expliziten Stufen. Die Ergebnisprüfung vergleicht Zielkennung und absoluten Zeitpunkt. | Der Quellzeitpunkt bleibt für den Vergleich verfügbar. Die Stufen können separat geprüft werden und die Orchestrierung bleibt sichtbar. |
| Die Ausgabe enthält einen numerischen UTC-Offset und die Zielzonenkennung. Offset-Sekunden werden bei Bedarf ergänzt. | Die beiden Vorkommen einer wiederholten Zielzeit sind so unterscheidbar. Historische Offsets lassen sich sekundengenau ausgeben. |
| Die Stufen melden Fehler mit typisierten Exceptions. Die Ausgabestufe liefert einen String und die Demo übernimmt die Ausgabe auf der Kommandozeile. | Tests können Fehlerart und Text prüfen. Andere Aufrufer können dieselbe Kette verwenden und entscheiden, wohin das Ergebnis geschrieben wird. |

Die verwendeten PHP-Schnittstellen sind im Handbuch beschrieben. [Zeitformat parsen](https://www.php.net/manual/en/datetimeimmutable.createfromformat.php), [Zonenkennungen auflisten](https://www.php.net/manual/en/datetimezone.listidentifiers.php), [Zonenübergänge abrufen](https://www.php.net/manual/en/datetimezone.gettransitions.php).
