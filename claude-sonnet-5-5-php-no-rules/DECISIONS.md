# Entscheidungen

| Entscheidung | Begründung |
|---|---|
| Stufen-Interface `Stage` mit `validate()` und `process()`; `Pipeline` ruft beides in Reihenfolge | Erfüllt „Berechnung + Validierung je Stufe"; Stufen einzeln testbar, Pipeline erweiterbar. |
| Je Stufe eigene Eingabe-/Ausgabetypen (`RawRequest`, `ValidatedRequest`, `Conversion`, `ConversionResult`; `readonly`) | Starke Typen, unveränderlich; falsche Verkettung wird von `validate()` erkannt (PHP hat keine Generics). |
| Typisierte Exceptions unter `PipelineException` mit Stufenname | Fehler sichtbar und unterscheidbar, nichts wird geschluckt. |
| Nur IANA-Identifier als Zonen (Whitelist über `listIdentifiers()`) | `DateTimeZone` akzeptiert sonst Offsets/Abkürzungen (`EST`), die DST-mehrdeutig sind. |
| Eingabeformat `YYYY-MM-DD HH:MM[:SS]` (auch `T`), lokale Zeit ohne Offset, streng geprüft | `createFromFormat` verschiebt `2026-02-30` stillschweigend; Warnungen werden daher als Fehler behandelt. |
| DST-Lücke und mehrdeutige Herbstzeit werden **abgelehnt** (`LocalTimeResolver`) | PHP rät hier stillschweigend; Raten widerspricht „kein stilles Schlucken". Auflösung exakt: Kandidaten-Offsets vor/nach der Zeit, Gültigkeit per Rückprüfung. |
| Tageswechsel wird als `dayShift` berechnet und ausgegeben | Mitternachtsüberlauf ist explizit sichtbar und testbar. |
| `verify-result` prüft gleichen Zeitpunkt und Tagesverschiebung ≤ 1 | Unabhängige Plausibilitätsprüfung des Ergebnisses (Spezifikation: „Ergebnis prüfen"). |
| Eigenes Mini-Test-Harness, einfacher `require`-Bootstrap statt Autoloader/Composer | Vorgabe: nur `php`; wenige Dateien, kein Framework. |
| Mehrere kleine Klassen je Datei-Gruppe (`Stages.php`, `Exceptions.php`) | Übersichtlichkeit bei kleinem Umfang; keine God-Klasse, jede Klasse eine Verantwortung. |
