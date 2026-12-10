# Entscheidungen

| Entscheidung | Begründung |
|---|---|
| Vier Stufen als eigene Klassen (`ValidateInput`, `ConvertZone`, `VerifyResult`, `Render`) mit je `run()`; `Pipeline` verkettet nur | Single Responsibility, jede Stufe einzeln testbar, keine God-Klasse |
| Jede Stufe validiert ihre Eingabe selbst | Stufen bleiben auch isoliert sicher nutzbar |
| Typisierte Exceptions unter `PipelineError` statt Result-Typ | Fehler sind sichtbar und nicht ignorierbar; Python-idiomatisch |
| Unveränderliche `@dataclass(frozen=True, slots=True)` als Stufen-Übergabetypen | Starke Typen, keine versteckten Seiteneffekte |
| Eingabe: ISO 8601 **ohne** Offset + separater Zonenname | Quellzone ist eindeutig; Offset in Text würde der Zonenangabe widersprechen können |
| DST-Lücke (nicht existente Zeit) → `NonexistentLocalTimeError` | Stilles Raten wäre falsch; Fehler statt Verschiebung |
| Mehrdeutige Zeit (Herbst) → erstes Auftreten (`fold=0`), dokumentiert | Deterministisch und konform zu `zoneinfo`-Standard |
| Umrechnung über den absoluten Zeitpunkt (`astimezone`) | Korrekt bei DST in beiden Zonen |
| Verifikation: gleicher UTC-Zeitpunkt, Rückumrechnung, Offset-Plausibilität | Unabhängige Kontrolle des Rechenschritts |
| `OverflowError` bei `datetime.min/max` → `ConversionError` | Datumsüberlauf wird typisiert gemeldet |
| Zonennamen werden getrimmt; leer/Pfad-Tricks (`../`) → `InvalidTimezoneError` | Robustheit gegen `ValueError`/`OSError` von `ZoneInfo` |
| Nur Standardbibliothek, `unittest` | Vorgabe der Aufgabe |
| `Render` prüft Tagesdifferenz (−2..+2) | Echte Zonen liegen max. ~26 h auseinander |
