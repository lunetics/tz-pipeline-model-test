# Entscheidungen

- **Lokale ISO-8601-Eingabe ohne Offset, IANA-Zonennamen separat:** So ist die Quellzone eindeutig angegeben und ein widersprechender Offset ausgeschlossen. Datum und Uhrzeit sind beide erforderlich.
- **Nicht existierende und mehrdeutige Ortszeiten ablehnen:** Bei Sommerzeitlücken existiert kein Zeitpunkt; bei Rückstellungen gibt es zwei. Eine automatische Auswahl könnte ein falsches Ergebnis erzeugen. Eine UTC-Rundreise mit beiden `fold`-Werten erkennt beide Fälle.
- **Vier getrennte Stufen und unveränderliche Datentransferobjekte:** Jede Stufe prüft ihre Eingabe und hat eine begrenzte Aufgabe. Die Funktion `convert` verbindet sie explizit.
- **Typisierte Exceptions statt Fehlerwerten:** Fehler werden nicht verschluckt und können am API-Rand über `PipelineError` behandelt werden; Spezialisierungen unterscheiden Eingabe-, Zonen-, Ortszeit- und Umrechnungsfehler.
- **Ausgabe mit Offset und IANA-Zonenname:** Sie benennt den Zeitpunkt auch bei einer mehrdeutigen Ziel-Ortszeit und bewahrt die Zielzone.
- **Betriebssystem-Zeitzonendaten:** `zoneinfo` benötigt IANA-Daten des Systems. Es werden keine Pakete installiert; fehlen die Daten, wird die Zone als unbekannt gemeldet.
