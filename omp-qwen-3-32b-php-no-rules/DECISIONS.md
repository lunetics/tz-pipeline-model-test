# DECISIONS — Entscheidungen und Begründungen

One-Shot-Aufgabe ohne Rückfragen: alle Qualitätsentscheidungen sind
hier festgehalten (Entscheidung + Begründung).

## 1. Stufen-Vertrag: Interface mit `validate()` + `apply()`

**Entscheidung:** Jede Pipeline-Stufe implementiert `TimePipeline\Stage`
mit `name()`, `validate(mixed): void` und `apply(mixed): mixed`. Der
Runner (`StagePipeline::run`) ruft pro Stufe zwingend erst `validate()`,
dann `apply()` auf.

**Begründung:** Die Aufgabe verlangt pro Stufe (a) Berechnung und (b)
Validierung ihrer Eingabe. Ein gemeinsamer Vertrag macht die Kette
homogen verkettbar und dem Runner prüfbar: Keine Stufe kann ihre
Validierung umgehen. `name()` speist die Fehlermeldungen („Stufe
'Eingabe-Validierung' erwartet …") und macht Kettenfehler lesbar.

## 2. Fehler als typisierte Exceptions, kein Result-Typ

**Entscheidung:** Fehler sind eine kleine Exceptions-Hierarchie unter
`PipelineException extends RuntimeException`; Erfolgsflüsse sind
Value-Objects. Alles unter `PipelineException` ist mit einem einzigen
catch fangbar, die Spezialklassen erlauben differenzierte Behandlung.

**Begründung:** „Fehler werden sichtbar, kein stilles Schlucken" — eine
geworfene Exception kann nicht übersehen werden (anders als `false`-/
`null`-Rückgaben, die man ignorieren kann). Ein Result-Typ hätte jeden
Erfolgszweig mit einer Prüfung überschattet; hier passt „validieren →
rechnen" natürlich auf Werfen.

## 3. Value-Objects an den Stufen-Grenzen

**Entscheidung:** Zwischen den Stufen fließen benannte Value-Objects
(`TimestampInput`, `Timestamp`, `ConversionResult`, `ValidatedConversion`,
`ConversionReport`) statt roher `DateTimeImmutable`/Strings.

**Begründung:** Jede Kante der Kette bekommt einen benannten Vertrag —
sonst wüsste keine Stufe, wo ihre Eingabe herkommt. Die VOs tragen
zusätzlich Provenienz (Roheingabe, DST-Befund), die sonst an den
Stufen-Grenzen verloren ginge. Kleine Klassen statt einer God-Klasse:
jede Datei ist eine Verantwortung.

## 4. Provenienz am Zeitstempel: `originWallClock` + `WallClockOccurrence`

**Entscheidung:** `Timestamp` trägt die eingegangene Wanduhrzeit
(`originWallClock`) und ihren DST-Befund (`WallClockOccurrence`:
Unique / Ambiguous / Nonexistent). Aus Umformungen hervorgehende
Zeitstempel (`toZone()`) tragen keine Provenienz mehr.

**Begründung:** Nur Stufe 1 kennt die Roheingabe. Damit die
DST-Auflösung („02:30 existiert nicht, aufgelöst auf 03:30") bis in den
Report sichtbar bleibt, muss die Information mitreisen. Da `toZone()`
derselbe Zeitpunkt in anderer Darstellung ist, gehört die Provenienz
nicht zum Ziel.

## 5. DST-Klassifikation über ein `getTransitions()`-Fenster (±72 h)

**Entscheidung:** `DstInspector` parst die Wanduhrzeit, holt die
Zonen-Übergänge in ±72 h um den Anker und prüft per Epoch-Arithmetik,
ob die Uhrzeit in einem Lücken- (Nonexistent) oder Überlappungs-
Intervall (Ambiguous) liegt.

**Begründung:** Reine Standardbibliothek, zonenunabhängig — funktioniert
für Nord- wie Südhalbkugel und für Zonen ohne DST. ±72 h deckt alle
realen DST-Abstände großzügig ab; die Intervallgrenzen (Übergangs-Epoch
± Offset) sind direkt mit der als UTC geparsten Wanduhrzeit
vergleichbar. Getestet an Berlin (Nordsphäre) und Sydney
(Südosphäre) sowie an den Rändern der Lücke.

## 6. Strenges, kanonisches Eingabe-Format

**Entscheidung:** Default-Format `Y-m-d H:i:s` (pro Stufe/Kette
konfigurierbar). `createFromFormat` muss exakt passen: Trümmer →
`false` → Fehler; Werte, die PHP stillschweigend normalisieren würde
(Datumsüberlauf `2026-02-30`, Stunde 25, Schaltsekunde), werden über
einen Re-Format-Vergleich abgelehnt — mit einer Ausnahme: Uhrzeiten,
die der DstInspector als Lücke/Überlappung klassifiziert, dürfen
normalisiert werden (→ Entscheidung 7), weil ihre Auflösung
plattformdefiniert ist und im Report vermerkt wird.

**Begründung:** Vorab gemessen: `createFromFormat('Y-m-d H:i:s',
'2026-02-30 …')` liefert in PHP 8.5 still `2026-03-02`. Ohne Vergleich
würde die Pipeline Überläufe verschlucken — genau das, was die Aufgabe
verbietet. Der Vergleich macht die Regel „Eingabe muss kanonisch sein"
mit einer Zeile prüfbar.

## 7. DST-Lücken/Überlappungen: auflösen und melden, nicht ablehnen

**Entscheidung:** Existiert eine Uhrzeit nicht (Lücke) oder doppelt
(Überlappung), wirft die Pipeline keinen Fehler, sondern übernimmt
PHPs Auflösung und meldet sie im Report (`occurrence`,
`wasWallClockResolved()`, aufgelöste Uhrzeit). Die strikte
Formatprüfung (Entscheidung 6) lässt genau diese Auflösung passieren;
jede andere Normalisierung wird abgelehnt.

**Begründung:** Beides sind definierte Plattform-Verhalten (gemessen an
PHP 8.5.4: Lücke → erster Zeitpunkt nach der Lücke; Überlappung → der
Zeitpunkt mit dem Standard-Offset). Ablehnen hätte gültige Eingaben
verweigert; Verschweigen hätte das verbotene „stille Schlucken"
getrieben. Gemessen und vermerkt ist der Mittelweg.

## 8. Zeitpunkt-Bewahrung als Pipeline-Invariante

**Entscheidung:** Stufe 3 prüft (1) Epochengleichheit von Quelle und
Ergebnis, (2) Ziel-Zonen-Korrektheit und (3) einen Round-Trip zurück in
die Quell-Zone — drei unabhängige Checks.

**Begründung:** „Dieselbe Zeit, andere Darstellung" ist das Kern-
versprechen der Umformung; Epochengleichheit ist die präzise
Formulierung davon. Der Round-Trip fängt zusätzlich
Zonen-Datenbank-Sonderfälle ab; zwei billige Checks sind strenger als
ein vertrauensvoller.

## 9. Unveränderlicher Runner

**Entscheidung:** `StagePipeline::pipe()` gibt eine neue Pipeline
zurück; bestehende Stufen bleiben unverändert.

**Begründung:** Ketten-Beschreibungen werden so zu Daten: beliebig oft
wiederverwendbar, erweiterbar ohne Seiteneffekte, testbar durch
Zusammensetzen (getestet: `count()` der Basis bleibt 0).

## 10. Fassade baut die Kette pro Aufruf

**Entscheidung:** `TimestampPipeline::convert()` baut bei jedem Aufruf
die vier Stufen (mit den Aufruf-Kontexten Ziel-Zone und Format) und
verkettet sie über `StagePipeline`.

**Begründung:** Ziel-Zone und Ausgabe-Format sind Aufruf-Parameter —
eine geteilte Kette müsste sie pro Aufruf ohnehin neu konfigurieren.
Die Kette bleibt so im Code sichtbar (die Aufgabe: die Kette IST die
Architektur) statt in einem Gott-Objekt versteckt.

## 11. Eigenes Mini-Test-Harness statt PHPUnit

**Entscheidung:** `tests.php` bringt einen kleinen Harness
(`TestRunner` mit `section()`, `test()`, `same()`, `throws()`, Summary
und Exit-Code) mit.

**Begründung:** „Keine Abhängigkeiten, lauffähig mit `php` allein" —
PHPUnit hätte Composer/Phar nötig. Der Harness deckt ab, was die Aufgabe
verlangt: benannte Tests, präzise Assertions (streng `!==`, Enum-
Anzeige), Exception-Typ-Prüfung mit Nachrichtenauswertung, sichtbare
Summary, Exit-Code für `verify.sh`.

## 12. Sprachschichtung: englische Bezeichner, deutsche Meldungen

**Entscheidung:** Klassen/Methoden/Eigenschaften englisch
(`ParseTimestampStage`, `wallClock()`), Nutzer-Meldungen (Exceptions,
Demo, Doku) deutsch.

**Begründung:** PHP-Konvention sind englische Bezeichner; die
Aufgabensprache ist Deutsch — Fehlermeldungen und Demo sollen die
Aufgabe direkt spiegeln.

## 13. PHP-8.3-Merkmale, verwendet und geprüft

**Entscheidung:** `strict_types=1` in jeder Datei; `readonly`
Properties; Enum (`WallClockOccurrence`); Konstruktor-Promotion;
Union-Typen (`DateTimeZone|string`) und Non-Capturing-Catch.
Lauffähigkeitsprüfung auf PHP 8.5.4 (installiert);
Syntax-Ziel ≥ 8.3.

**Begründung:** Starke Typen sind Aufgaben-Vorgabe; die Merkmale sind
seit 8.1/8.3 stabil und rotten Nullable-/Typ-Raten aus dem Code aus.

## 14. Manuelles Autoloading statt Composer

**Entscheidung:** `src/autoload.php` requires die 24 Dateien in
Abhängigkeits-Reihenfolge (Interfaces/Basisklassen/Enums vor abgeleiteten
Typen).

**Begründung:** Kein Composer erlaubt; eine sortierte Require-Liste ist
der transparenteste Weg und dokumentiert die Abhängigkeitsordnung der
Dateien gleich mit.

## 15. No-Op-Umformung (Quelle == Ziel) ist erlaubt

**Entscheidung:** Zone A == Zone B ist kein Fehler; Stufe 2 rechnet und
Stufe 3 prüft wie üblich.

**Begründung:** „Derselbe Zeitpunkt in derselben Zone" ist valide; ein
Fehler hätte willkürlich ausschiessen müssen, wann dieselbe Zone
„zu oft" angefragt wird. Getestet als fester Fall.
