# Entscheidungen

One-Shot ohne Rückfragen: Jede offene Frage ist hier entschieden und begründet. Regelwerk:
`~/Projekte/master-rules` (Kanon-Stand 2026-12-09), angewandt mit `core/*` und dem `php/`-Arm. Die
Anwendbarkeit je Datei steht unten im Abschnitt „Regelwerk“.

Messungen, auf die sich Entscheidungen stützen, liefen mit PHP 8.5.4 auf dem Host (Ubuntu-Build mit
System-tzdata). Gegengeprüft wurde mit PHP 8.3.37 im Image `php:8.3-cli` (gebündelte tz-Datenbank 2026.1).

## Fachliche Entscheidungen

### D1 Eingang: Ortszeit ohne Offset plus IANA-Zone als getrenntes Argument
**Entscheidung:** Der Zeitstempel ist eine wall-clock time der Quellzone (`2026-03-29 02:30:00`), die Zone
kommt ausschließlich aus dem Argument `Quellzone`. Ein Zeitstempel mit Offset oder Zone wird mit
`MalformedTimestamp(CarriesOffset)` abgewiesen.
**Begründung:** Die Aufgabe nimmt den Zeitstempel „in Zone A“ entgegen; das ist nach core/time §Arten eine
wall-clock time plus Zone, kein instant. Nach core/time Gebot 3 wird ein Eingang ohne Offset ausdrücklich in
einer benannten Zone gedeutet, als Politik an der Grenze. Ein Offset im Text stäche das Zonen-Argument in
PHP still aus (php/idioms Gebot 27), dann gäbe es zwei Quellen für dieselbe Information.

### D2 Genau eine Schreibweise: `YYYY-MM-DD HH:MM:SS`, streng gelesen
**Entscheidung:** Kein `T`-Trenner, keine Sekundenbruchteile, keine Schaltsekunde, kein `24:00:00`, kein
Leerraum um den Wert. Gelesen wird mit `createFromFormat('!Y-m-d H:i:s')`. Abgewiesen wird bei einem Fehler,
bei einer Warnung aus `getLastErrors()` und wenn die Rückformatierung nicht exakt die Eingabe ergibt.
**Begründung:** Gemessen: `createFromFormat` nimmt `2026-3-29 2:30:00` ohne Meldung an und rollt
`2026-02-31` sowie `24:00:00` mit bloßer Warnung in den Folgemonat bzw. Folgetag. Ohne die beiden
Zusatzprüfungen gäbe es also stille Zweitschreibweisen und still verschobene Werte (core/design Gebot 4,
php/stack Zeile „Datum aus festem Format“). Eine einzige Schreibweise hält die Testfläche klein
(core/testing Gebot 1, input channels). Der Parser ist eine eigene Klasse (`LocalDateTimeParser`), damit
das Value Object nur Werte hält.

### D3 Wertebereich Jahr 0001 bis 9999
**Entscheidung:** Eingang und Ausgang sind auf vierstellige Jahre ab 0001 begrenzt. Ein korrektes Ergebnis
außerhalb (etwa `9999-12-31 23:00 UTC` → Tokio = Jahr 10000) bricht in Stufe 4 mit
`UnrepresentableResult(YearOutOfRange)` ab.
**Begründung:** RFC 3339 kennt nur `4DIGIT` als Jahr, und `checkdate()` lehnt Jahr 0 ab. Ein fünfstelliges
Jahr auszugeben hieße, das deklarierte Ausgabeformat zu verletzen.

### D4 Zonen: nur kanonische IANA-Namen, exakt geschrieben
**Entscheidung:** Angenommen wird nur, was exakt in `DateTimeZone::listIdentifiers()` steht. Abgewiesen
wird mit typisiertem Grund: unbekannt (auch veraltete Aliase), fester Offset (`+02:00`, `GMT+2`),
Abkürzung (`CEST`, `Z`), andere Schreibweise eines gültigen Namens (`europe/berlin`, ` Europe/Berlin`).
Bei der anderen Schreibweise steht der kanonische Name als Vorschlag in der Meldung.
**Begründung:** Ein Offset ist keine Zone und kennt keine Umstellung (core/time §Arten), eine Abkürzung
benennt nur einen Offset. Gemessen: `new DateTimeZone(' Europe/Berlin')` entfernt den Leerraum still,
`new DateTimeZone('europe/berlin')` wird angenommen, aber nicht normalisiert (`getName()` bleibt
kleingeschrieben). Wer auf den Konstruktor vertraut, hätte also stille Zweitschreibweisen. Ein Name je Zone
entspricht core/time Gebot 1.

### D5 DST gap und DST overlap: ausdrückliche Politik, Voreinstellung „abweisen“
**Entscheidung:** Fällt die Ortszeit in eine Lücke, gilt `GapPolicy`: `Reject` (Voreinstellung) oder
`ShiftForward` (um die Lückenlänge vorwärts, also 02:30 → 03:30). Kommt sie zweimal vor, gilt
`OverlapPolicy`: `Reject` (Voreinstellung), `Earlier` oder `Later`. Die getroffene Wahl steht im Ergebnis
(`WallClockResolution`) und in der Ausgabe („Deutung“).
**Begründung:** core/time Gebot 7: Mehrdeutigkeit wird dort entschieden, wo sie entsteht, und die Wahl wird
festgehalten. Die Voreinstellung eines Parsers ist keine Fachpolitik; PHPs Konstruktor, `setTime()` und
`modify()` wählen im Overlap verschieden, und der Gap wirft nicht. „Abweisen“ als Voreinstellung folgt
PEP 20 („refuse the temptation to guess“). `ShiftForward` ist dieselbe Deutung wie `java.time` und RFC 5545.

### D6 Erkennung von Lücke und Überlappung über die Übergangstabelle
**Entscheidung:** `WallClockResolver` holt per `getTransitions()` die Offset-Abschnitte um die Ortszeit
herum (±2 Tage). Für jeden Abschnitt bildet er „Ortszeit minus Offset“. Gültig ist ein Kandidat, der in
seinem eigenen Abschnitt liegt: einer = eindeutig, keiner = Lücke, zwei = Überlappung.
**Begründung:** Das Verfahren hängt an keiner Parser-Voreinstellung und deckt jede Form ab, auch halbe
Stunden (Lord Howe), einen Tag ohne Mitternacht (Santiago) und einen ganz übersprungenen Tag (Samoa
2011-12-30). Prior Art nach core/design Gebot 3: Die Plattform liefert Übergänge
(`DateTimeZone::getTransitions`), aber keine API, die Gap/Overlap ausdrücklich meldet. Deshalb ist der
Resolver Eigenbau auf Plattform-Bausteinen. Der Radius von 2 Tagen ist größer als der weiteste
Offset-Abstand (26 h).

### D7 Leere Eingabe: nur Leerraum zählt als leer, sonst wird nichts getrimmt
**Entscheidung:** Ein Feld, das nach `trim()` leer ist, ergibt `EmptyInput` mit dem Feldnamen. Leerraum um
einen sonst gefüllten Wert wird nicht entfernt, sondern vom Parser abgewiesen. Bei mehreren leeren Feldern
nennt der Fehler das erste in Reihenfolge Zeitstempel, Quellzone, Zielzone.
**Begründung:** „Leer“ soll den treffenden Fehler liefern, nicht „falsches Format“. Stilles Trimmen wäre
eine zweite Schreibweise an der Prüfung vorbei (core/design Gebot 4).

### D8 Ausgabe: RFC 9557 für Ortszeiten, RFC 3339 mit `Z` für den instant
**Entscheidung:** Quelle und Ziel erscheinen als `2027-01-01T07:30:00+09:00[Asia/Tokyo]` (RFC-3339-Zeitstempel
mit Offset plus IANA-Name in Klammern, RFC 9557). Den instant gibt es zusätzlich als
`2026-12-31T22:30:00Z`.
**Begründung:** core/time Gebot 3: Eine Ausgabe für Menschen darf den Offset einer benannten Zone tragen,
wenn sie die Zone nennt; RFC 9557 ist genau diese Form. Die Maschinenform ist kanonisch UTC mit `Z`. Der
Offset hält Ortszeiten im Overlap auseinander (02:30+02:00 und 02:30+01:00).

### D9 Nicht darstellbares Ergebnis abweisen statt kürzen
**Entscheidung:** Ein Offset mit Sekundenanteil (historische Ortszeit, z. B. Berlin 1850 `+00:53:28`) bricht
in Stufe 4 mit `UnrepresentableResult(OffsetWithSeconds)` ab.
**Begründung:** Gemessen: PHPs Formatzeichen `P` schreibt `+00:53`, also einen Moment 28 s neben dem
richtigen. Eine stille Kürzung wäre eine falsche Ausgabe ohne Fehler.

### D10 Datumswechsel ganzzahlig rechnen
**Entscheidung:** Stufe 3 zählt die Kalendertage zwischen Quell- und Zieldatum als Differenz zweier
Tagesnummern, gerechnet aus `(timestamp + offset)` mit nach unten gerundeter Ganzzahldivision. Das
Ergebnis liegt zwischen −2 und +2.
**Begründung:** Das ist unabhängig vom Jahresbereich (auch Jahr 10000 bekommt eine Nummer, bevor Stufe 4
es abweist) und von jeder Prozesszone. ±2 ist real: `Pacific/Kiritimati` (+14:00) nach `Pacific/Pago_Pago`
(−11:00).

## Struktur-Entscheidungen

### D11 Vier Stufen-Klassen, ausgeschriebene statt generische Verkettung
**Entscheidung:** Jede Stufe ist eine `final readonly`-Klasse mit `validate(In): void` und
`process(In): Out`; `process()` ruft zuerst `validate()` auf. `TimeZoneConversionPipeline::run()` verkettet
die vier Aufrufe ausdrücklich. Es gibt kein gemeinsames `Stage`-Interface.
**Begründung:** Jede Übergabe hat einen eigenen Typ (`ValidatedRequest` → `ConvertedTimestamp` → …). PHP
hat keine Generics, ein gemeinsames Interface müsste `object` annehmen und zur Laufzeit per `instanceof`
prüfen. Das wären schwächere Typen für eine Gleichförmigkeit, die niemand braucht (core/design Gebot 1).
Der Pipe-Operator `|>` würde PHP 8.5 verlangen, zugesagt ist 8.3. `validate()` ist öffentlich, damit jeder
Validator für sich testbar ist.

### D12 Validatoren als Methode der Stufe, nicht als eigene Klassen
**Entscheidung:** Der Validator einer Stufe ist deren Methode `validate()`, keine eigene Klasse.
**Begründung:** Deletion-Test (core/design Gebot 1): Eine Validator-Klasse je Stufe würde nur von dieser
Stufe aufgerufen und hätte keine kleinere Schnittstelle. Sie wäre eine Indirektion ohne eigenen Inhalt. Die
Pflicht „Validatoren für jede Stufe“ erfüllt die Methode, und die Tests rufen sie direkt mit manipulierter
Eingabe auf.

### D13 Fehler als typisierte Exceptions mit maschinenlesbarem Grund
**Entscheidung:** Hierarchie `TimeConversionFailed` (abstrakt, `step(): ConversionStep`) ← `InvalidInput`
(Stufe 1) ← konkrete Klassen. Jede Klasse trägt ihren Grund als Enum (`reason`/`defect`/`field`). Der Rand
fängt nur `TimeConversionFailed`. Es gibt keinen Result-Typ.
**Begründung:** php/idioms Gebot 10 (werfen, nicht loggen) und Gebot 11 (Rand fängt Erwartbares,
Programmierfehler laufen durch); php/architecture Gebot 3 (kein nacktes `\Exception`). Der Grund als Enum
lässt Negativtests den richtigen Grund prüfen, nicht nur „hat geworfen“ (core/testing Gebot 3). PHP hat
keine Summentypen; ein Result-Typ wäre hier eine Parallelwelt zu den Exceptions der Plattform.

### D14 Schichten im lite-Zuschnitt, ohne Infrastructure
**Entscheidung:** `src/TimeConversion/{Domain,Application,UserInterface}`, Namensraum
`App\TimeConversion\<Layer>`. Die Domain kennt die Pipeline nicht. Ausnahme: `ConversionStep` liegt in der
Domain, weil jeder Fehler seinen fachlichen Schritt nennt.
**Begründung:** php/architecture Gebote 1–3, lite-Profil (Tool-Projekt). Es gibt keine Persistenz und keine
externen Systeme, also auch keine Infrastructure-Schicht und keine Ports.

### D15 `demo.php` ist zugleich die Kommandozeile
**Entscheidung:** Ohne Argumente laufen 17 Szenarien, mit Argumenten wird eine Umrechnung ausgeführt. Die
Szenarien laufen durch denselben Adapter (`ConvertCommand`) und deklarieren ihren Exit-Code; weicht einer
ab, endet die Demo mit Exit 1. Optionen gibt es nur in der Form `--name=WERT`.
**Begründung:** Ein echtes Programm nimmt den Zeitstempel entgegen; die Demo zeigt dabei gleich den
Aufruf. Ein Weg statt zweier hält die Testfläche klein. Eine Optionsform ist eine Schreibweise; die Form
mit Leerzeichen wird als Fehlbedienung gemeldet, nicht still anders gedeutet. Der Adapter gibt ein
`CommandOutcome` zurück, statt selbst zu schreiben, damit Tests ohne Unterprozess auskommen
(php/architecture Gebot 6, dünner Adapter).

### D16 Prozesszone UTC, Warnungen werden Exceptions, eigener Autoloader
**Entscheidung:** `bootstrap.php` setzt `date_default_timezone_set('UTC')`, wandelt jede gemeldete Warnung
oder Notice in eine `ErrorException` und registriert einen PSR-4-Lader `App\` → `src/`.
**Begründung:** core/time Gebot 4 (Prozesszone UTC). Kein Ergebnis hängt davon ab, das prüft
`ProcessZoneTest` unter drei fremden Prozesszonen. Ohne Composer gibt es kein Autoload; der Lader hat sechs
Zeilen. Warnungen als Exceptions verhindern stilles Weiterlaufen.

## Test-Entscheidungen

### D17 Eigenes Mini-Harness und Negativkontrolle statt „rot vorher“
**Entscheidung:** `tests/Harness`: `#[Test]`-Attribut, ausschließlich strikte Vergleiche (`===`),
`assertThrows()` gibt die Exception für die Grundprüfung zurück. Rot sind: verfehlte Erwartung, jeder andere
Wurf, ein Test ohne Assertion, ein Test, der die Prozesszone verändert hinterlässt, und ein Lauf ohne
gefundene Tests. Testklassen werden automatisch gefunden (`<Name>Test.php`). Weil Code und Tests im
One-Shot zusammen entstanden, gibt es keinen roten Lauf vorher. Ersatz ist eine Negativkontrolle
(core/testing Gebot 4): 13 gezielte Fehler in einer Wegwerfkopie, etwa vertauschte Overlap-Wahl, Lücke
mit falschem Offset verschoben, Abrundung vor 1970 entfernt, µs-Vergleich entfernt, Zonen- und
Formatprüfungen entfernt.
**Ergebnis:** 12 von 13 machen die Suite rot. Die erste Runde fand dabei eine echte Lücke: Die Tageszählung
vor 1970 war nur mit Fällen getestet, in denen sich der Rundungsfehler beider Seiten aufhebt. Ergänzt sind
seitdem exakt Mitternacht 1960 und der Wechsel über 1970-01-01. Die eine überlebende Mutation (`>=` → `>`
am Lückenende im Resolver) ist verhaltensgleich: Diese Zeile wird nur bei null Kandidaten erreicht, und
genau das Lückenende hat immer einen Kandidaten.
**Begründung:** Die Sprachvorgabe verlangt ein eigenes Harness ohne Abhängigkeiten. Die Strenge-Regeln
entsprechen den PHPUnit-Pflicht-Flags aus php/testing Gebot 5 (`failOnRisky` usw.) und core/testing
Gebot 6 (strikter Vergleich). Die automatische Testfindung verhindert, dass eine Testklasse still aus dem
Lauf fällt (Vakuum-Wahrheit, core/testing Gebot 1).

### D18 Testdaten aus den echten Vorstufen; Pipeline-Tests je Pflichtkategorie
**Entscheidung:** Stufen-Tests bauen ihre Eingabe über die echten Vorstufen (`PipelineFixture`) und
verändern für Negativfälle gezielt ein Feld. Die Ende-zu-Ende-Tests sind nach den vier Pflichtkategorien
geschnitten (`InvalidTimeZoneTest`, `DstTransitionTest`, `MidnightRolloverTest`, `EmptyInputTest`) und
liegen unter `TimeZoneConversionPipeline/`.
**Begründung:** core/testing Gebot 1 (Gegenstück aus dem Original, nicht aus der Erwartung). Die Zuordnung
Anforderung → Testname ergibt sich so direkt (core/testing Gebot 2; Tabelle in der README).

### D19 Abhängigkeit von der tz-Datenbank
**Entscheidung:** Die Ergebnisse folgen der tz-Datenbank der PHP-Installation. Die Tests nutzen Daten, deren
Regeln seit Jahren feststehen (EU-Umstellung, US-Umstellung, Chile seit 2019, Lord Howe, Samoa 2011).
**Begründung:** Die IANA-Datenbank sagt Zukunft nur voraus („current predictions will be incorrect after
future governments change the rules“, zitiert in core/time). Ändert ein Staat seine Regeln für 2026, kann ein
Test mit neuer tzdata rot werden. Das ist dann ein richtiger Befund, kein Fehler des Codes.

## Werkzeug-Entscheidung

### D20 Mago als optionales Gate (`mago.toml`), nicht Teil des Laufs
**Entscheidung:** `mago.toml` folgt der Skeleton-Vorlage (php-version 8.3, Idiom-Gates auf `error`,
`check-throws`). `mago fmt --check`, `mago lint` und `mago analyze` sind sauber. Begründete Abweichungen:
- `unchecked-exceptions = ["Error", "LogicException"]`: ungeprüft sind nur Programmierfehler (php/quality
  Gebot 6, kleine begründete Liste).
- `unhandled-thrown-type` ist für `tests/` ignoriert: Tests werfen absichtlich, und der Runner fängt jeden
  Wurf als roten Test.
- Drei inline-`@mago-expect lint:excessive-parameter-list` (`LocalDateTime` mit sechs Kalenderfeldern, das
  flache Ausgabe-DTO `FormattedConversion`), jeweils mit Begründungszeile (php/quality Gebot 4).

**Begründung:** Die Sprachvorgabe verbietet Abhängigkeiten. PHPStan bräuchte Composer, Mago ist ein
einzelnes Binary außerhalb des Projekts. `verify.sh` braucht es nicht.

## Regelwerk: was gilt, was nicht

### Angewandt

| Regel | Umsetzung |
|---|---|
| core/time Gebot 1 (eine Art, eine Darstellung) | `LocalDateTime` = wall-clock time, `DateTimeImmutable` in IANA-Zone = instant, `IanaTimeZone` = Zone; Ausgabeformate deklariert (D8) |
| core/time Gebot 3 (instant über Grenzen mit Offset) | Eingang: Ortszeit wird ausdrücklich in benannter Zone gedeutet, Offset im Text abgewiesen (D1); Ausgang RFC 9557 / `Z` (D8); Vertragstests `LocalDateTimeParserTest`, `FormatOutputStageTest` |
| core/time Gebot 4 (Prozesszone UTC) | `bootstrap.php`; Smoke-Test `ProcessZoneTest`; ein Ergebnis-Test unter fremden Prozesszonen |
| core/time Gebot 5 (Tagesgrenzen, halboffen, Tag ohne Mitternacht) | Lücken als `[Anfang, Ende)`; Tests zu halboffenen Grenzen, Santiago, 23-Stunden-Tag; Datumswechsel ganzzahlig (D10). Kein „heute“, weil es keine Uhr gibt |
| core/time Gebot 6 (duration ≠ calendar step) | Die Pipeline addiert nichts, sie wechselt nur die Zone. In Tests stehen Dauern als `add(new DateInterval('PT…'))`, nie als `modify('+N hours')` |
| core/time Gebot 7 (DST gap/overlap ausdrücklich) | D5, D6; Tests `DstGapTest`, `DstOverlapTest`, `DstTransitionTest` |
| core/design Gebot 1 (Deletion-Test) | verworfen: Validator-Klassen je Stufe (D12), generisches `Stage`-Interface (D11), Ausgabe-Sink in Stufe 4; behalten: Parser und Resolver (eigene Regeln hinter kleiner Schnittstelle) |
| core/design Gebot 3 (Prior Art) | Plattform: `createFromFormat`, `getLastErrors`, `date_parse`, `getTransitions`, `listIdentifiers`; kein Regex; Resolver als begründeter Eigenbau (D6) |
| core/design Gebot 4 (Vertrauensgrenze) | Rohtext wird nur in Stufe 1 geparst, Optionen nur in `ConvertCommand` (einmal `tryFrom`); kein Ersatzwert für Pflichtfelder (D7) |
| core/testing Gebote 1–3, 6 | exakte Werte statt „wirft nicht“; Gründe als Enums geprüft; je Option Positiv- und Negativfall; Anforderung → Test in der README; nur `===` |
| core/process Gebote 12, 13 (Kommentare) | Kommentare nur als Warum mit benennbarer falscher Änderung, Verträge als Docblock |
| core/process Gebote 18, 19 (Fehler verwerfen, breiter Fang) | kein leerer `catch`, kein `@`; breite Fänge nur am Rand der work unit (`TestRunner` je Test) bzw. unverändert weitergeworfen (`assertThrows`); die CLI fängt nur `TimeConversionFailed` |
| php/architecture Gebote 1–3, 6, 7 | D14; `DateTimeImmutable` statt `DateTime`/`DateTimeInterface`; kein nacktes `\Exception`; dünner Adapter; englische Identifier, deutsche Doku |
| php/domain/value-objects | `LocalDateTime`, `IanaTimeZone`: `final readonly`, privater Konstruktor, Named Constructors, Validierung im Konstruktor, `equals`, `toString` + `__toString`; keine Assert-Bibliothek |
| php/idioms | `match` statt `elseif` (keins im Code), kein `switch`, Guard Clauses, Enum-`match($this)` ohne `default`, kein `->value`-Dispatch, kein Elvis, keine verschachtelten Ternaries, Vergleich in Lese-Reihenfolge, keine Referenzparameter, Ergebnisobjekte; Gebot 25: `catch (\DateInvalidTimeZoneException)`, noch enger als `\DateException`; Gebot 26: `createFromFormat('!…')` mit Zonen-Argument |
| php/idioms Gebot 27 | strenger als verlangt: Statt die Ortszeit mit Zonen-Argument zu parsen (dann entschiede PHP Gap/Overlap), werden die Felder zonenfrei gelesen und vom Resolver ausdrücklich aufgelöst |
| php/testing Gebote 2, 6, 8, 12; Layout | je Value Object gültiger Fall + jeder Verwerfungsgrund; `<Klasse>Test`, `final`; keine Inline-Kommentare in Tests; strikte Vergleiche; `tests/` spiegelt `src/` |
| php/quality Gebote 4, 5, 6, 7, 9–11 | Threshold-Ausnahmen inline begründet; `strict_types` überall und tool-erzwungen; Checked-Exceptions-Policy (D20); präzise PHPDoc-Typen (`non-empty-list<array{…}>`), kein `\assert()`, kein Inline-`@var`; Format per Mago |
| php/stack Zeile „Datum aus festem Format“ | `!`-Format, `false` und `getLastErrors()` geprüft, Zone als drittes Argument, kein Regex |
| RULES.md Versions-Voraussetzung | zugesagt PHP ≥ 8.3: kein Feature ab 8.4 (keine Property Hooks, kein `|>`, kein `array_find`, kein `DateTimeImmutable::createFromTimestamp`); belegt durch den Lauf unter PHP 8.3.37 |

### Nicht anwendbar, mit Grund

| Regel | Grund |
|---|---|
| core/time Gebot 2, core/time-storage | Gilt-wenn `persistente Daten`: Das Programm speichert nichts. |
| core/time Gebot 8, php/idioms Gebot 18, php/testing Gebot 7 (Uhr) | Keine Stufe ermittelt „jetzt“; der instant kommt aus der Eingabe. Deshalb gibt es keine Uhr und kein PSR-20. |
| core/testing Gebote 4, 5 (test intent, expected failure, Gate) und php/testing Gebot 11 | Setzen PHPUnit, `tools/test-history` und einen Git-Ablauf mit getrenntem Test-Commit voraus. Hier gibt es keine Commits und keine Abhängigkeiten; Ersatz ist die Negativkontrolle (D17). Ein Intent-Attribut ohne Gate wäre Anzeige ohne Durchsetzung (Non-Negotiable 6). |
| core/testing Gebot 7, php/testing Gebot 13 (Testgrößen, Zeitwächter) | Alle Tests sind Unit-Tests ohne Infrastruktur; die Suite läuft unter einer Sekunde. |
| core/testing Gebot 8, php/testing Gebot 14 (git in Tests) | Kein Test startet git. |
| core/process Gebote 1, 2, 7 und php/process (just, Container, CI, Migrationen) | Der Auftrag verlangt `php demo.php` / `php tests.php` direkt und keine Commits. Zusätzlich wurde im Container `php:8.3-cli` geprüft. |
| core/process Gebote 3–6, 8–11, 14–17, 20 | Betreffen Git-Ablauf, Deployment, Env, UI, Secrets, Versionssprünge, gefährliche Aktionen, Schreibvorgänge und Threat-Model; nichts davon kommt hier vor. |
| php/idioms Gebote 12–14 (Messenger, Logging) | Kein Messenger, kein Logger. Die CLI-Ausgabe ist die Meldung an den Aufrufer. |
| php/idioms Gebot 16 (Property-Anforderungen im Interface) | `since: 8.4`, zugesagt ist 8.3. Es gibt zudem kein Interface. |
| php/domain/modeling, entities-aggregates, domain-events | Keine Entities, keine Aggregate, keine Persistenz, keine Events. |
| php/stack (Paket-Matrix, Valinor, `Psl\Type`, symfony/clock) | Die Sprachvorgabe verbietet Abhängigkeiten; geparst wird mit Bordmitteln (D2, D4). |
| php/quality Gebote 1–3, 8 (PHPStan max, Baselines, phpat, CS-Config) | PHPStan und phpat brauchen Composer. Ersatz ist `mago analyze` mit `php-version = "8.3"` ohne Befund (D20); Baselines gibt es keine. |
| php/architecture Gebote 4, 5, 8 und phpat-Enforcement | Keine Ports zu externen Systemen, ein einziger Kontext, kein Admin. Die Schichtenrichtung ist per Review geprüft: Die Domain importiert nichts aus Application oder UserInterface. |
| php/symfony | Kein Symfony-Framework. |
| methods/strategic-ddd | Empfehlend unterhalb des full-Profils; es gibt genau einen Kontext. |
