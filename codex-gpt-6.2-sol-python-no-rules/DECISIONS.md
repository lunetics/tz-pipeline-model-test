# Entscheidungen

| Entscheidung | Begründung |
| --- | --- |
| Vier Funktionen bilden eine explizite Kette. Unveränderliche Dataclasses transportieren die Zwischenergebnisse. | Jede Stufe lässt sich einzeln aufrufen und prüfen. Die Typen machen sichtbar, welche Daten jede Stufe benötigt. |
| Die Eingabe hat ein festes lokales Datumsformat mit Sekunden, optionaler Mikrosekundenpräzision und separaten IANA-Zonennamen. Äußere Leerzeichen werden entfernt. | Der Quellzonenname bestimmt die Zuordnung zu UTC. Das feste Format vermeidet interpretationsabhängige Datumsangaben und erhält die eingegebene Zeitauflösung bis zur Mikrosekunde. |
| Die Eingabestufe probiert beide `fold`-Werte und prüft sie durch Rückumrechnung aus UTC. Bei null oder zwei passenden UTC-Zeitpunkten bricht sie mit einem eigenen Fehlertyp ab. | Eine Zeitumstellung kann lokale Uhrzeiten überspringen oder wiederholen. Die Rückumrechnung erkennt beides, ohne Übergangsdaten oder typische Sprunggrößen fest einzubauen. |
| Die Umformung beginnt mit einem UTC-Zeitpunkt. Die Prüfstufe vergleicht den zurückgerechneten UTC-Wert und die von UTC aus gültige lokale Darstellung einschließlich `fold`. | UTC unterscheidet die beiden Vorkommen einer wiederholten Zielzeit. Die zusätzliche Prüfung der lokalen Darstellung erkennt auch übersprungene Zielzeiten, denen ein Offset zugewiesen wurde. |
| Die Ausgabe enthält den numerischen UTC-Offset und den Zonennamen. | Der Name nennt die gewünschte Zielzone. Der Offset unterscheidet die beiden Vorkommen einer wiederholten lokalen Uhrzeit. |
| Jede Stufe meldet Validierungsfehler über Unterklassen von `PipelineError`. Überschreitungen des darstellbaren Datumsbereichs werden an der betreffenden Stufe gemeldet. | Aufrufer können gezielt auf Fehler reagieren oder alle Pipeline-Fehler gemeinsam abfangen. |
| Die Umrechnung verwendet die IANA-Daten des Systems über `zoneinfo`. Die Demo nutzt feste Beispiele und die Tests laufen mit `unittest`. | Damit kommen Programm und Tests ohne zusätzliche Python-Pakete aus. Eigene Eingaben können über die öffentliche Python-Funktion übergeben werden. |
