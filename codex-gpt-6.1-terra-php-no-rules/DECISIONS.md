# Entscheidungen

- **Festes Eingabeformat und IANA-Zeitzonen:** `YYYY-MM-DD HH:MM:SS` und benannte Zonen vermeiden uneindeutige Datumsformate und fest verdrahtete Sommerzeitregeln. `UTC` ist ebenfalls erlaubt.
- **Nicht existierende und mehrdeutige Ortszeiten ablehnen:** Bei Sommerzeitwechseln kann eine lokale Zeit keinem oder zwei Zeitpunkten entsprechen. Eine implizite Auswahl wäre überraschend. Die verfügbaren Zeitzonenübergänge liefern die möglichen Offsets; ein Rundvergleich identifiziert gültige Zeitpunkte.
- **Unveränderliche Werte:** `DateTimeImmutable` und `readonly`-Datenträger machen die Übergaben zwischen Stufen nachvollziehbar und unabhängig von späteren Mutationen.
- **Typisierte Fehler:** `PipelineException` meldet fachliche Eingabe- und Prüfungsfehler sichtbar; die Demo gibt sie auf stderr aus.
- **Vier kleine aufrufbare Stufen:** Eingabevalidierung, Konvertierung, Ergebnisprüfung und Ausgabe sind separat aufrufbar. Die Funktion `convertTimezone` verbindet sie ohne zusätzliche Infrastruktur.
- **Eigenes Test-Harness:** Ein einzelner PHP-Aufruf prüft reguläre Umrechnungen, Grenzfälle und Fehler und liefert bei Fehlschlag einen Exit-Status ungleich null.
