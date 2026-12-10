# Entscheidungen

Die Aufgabe war ausdrücklich ohne Rückfragen zu lösen. Jede offene Frage wurde
deshalb selbst entschieden. Hier steht jeweils die **Entscheidung** und die
**Begründung** dazu.

---

## Architektur

### D1 – Vier Stufen, jede eine eigene finale Klasse mit demselben Aufbau
**Entscheidung:** `InputValidationStage`, `ZoneConversionStage`,
`ResultVerificationStage` und `OutputFormattingStage` sind alle gleich aufgebaut:

- `public validate(In): void`: (b) prüft die Eingabe und wirft eine stufenspezifische Exception.
- `private compute(In): Out`: (a) die Berechnung. Sie setzt eine erfolgreiche Validierung voraus.
- `public apply(In): Out`: ruft `validate()` und danach `compute()` auf.

**Begründung:** Damit ist die Pflicht „Berechnung + Validierung je Stufe“ im
Code direkt sichtbar. `compute()` ist privat, damit niemand die Validierung
umgehen kann. `validate()` ist öffentlich, damit es sich einzeln testen lässt.

### D2 – Explizite, statisch typisierte Verkettung statt generischer Stage-Liste
**Entscheidung:** `TimezonePipeline::run()` ruft die vier Stufen nacheinander
auf. Der Ausgabetyp der einen Stufe ist der Parametertyp der nächsten. Es gibt
kein `array_reduce` über eine `list<Stage>`.

**Begründung:** PHP hat keine Generics. Ein gemeinsames `Stage`-Interface müsste
`mixed` oder `object` annehmen und zurückgeben. Typfehler würden dann erst zur
Laufzeit auffallen, und jede Stufe bräuchte `instanceof`-Prüfungen. Mit der
expliziten Kette lässt sich eine falsch verdrahtete Pipeline gar nicht erst
bauen, und ein statischer Analyzer kann jeden Übergang prüfen. Die Stufen
bleiben trotzdem eigenständige, austauschbare Einheiten.

### D3 – Jede Stufe validiert ihre Eingabe selbst, auch wenn die Vorstufe sie schon garantiert
**Entscheidung:** Ein Beispiel: Stufe 2 prüft noch einmal, ob die Zonen
regelbasierte IANA-Zonen sind, obwohl Stufe 1 das schon sichergestellt hat.

**Begründung:** Die Stufen und die DTOs sind öffentlich. Jede Stufe kann also
einzeln aufgerufen und mit selbst gebauten Eingaben gefüttert werden, und genau
so wird sie auch getestet. Eine Stufe, die sich auf ihren Vorgänger verlässt,
wäre allein nicht sicher nutzbar. Außerdem verlangt die Aufgabe ausdrücklich
Validatoren für *jede* Stufe.

### D4 – DTOs sind `final readonly` und validieren sich nicht selbst (Ausnahme: `LocalDateTime`)
**Entscheidung:** `ConversionRequest`, `ValidatedRequest`, `ConvertedTime`,
`VerifiedConversion`, `ConversionReport` und `ZonedTimeView` sind reine
Datenträger. Nur das Wertobjekt `LocalDateTime` prüft Kalender- und
Uhrzeitregeln im Konstruktor.

**Begründung:** Die Validierung gehört nach Aufgabenstellung in die Stufen.
Würde sie zusätzlich in den Konstruktoren stehen, wären die Regeln doppelt
vorhanden. Außerdem ließen sich fehlerhafte Zwischenergebnisse dann nicht mehr
bauen. Die Tests brauchen das aber, etwa ein manipuliertes `ConvertedTime`, um
Stufe 3 zu prüfen. `ConversionRequest` muss ungültige Rohdaten sogar aufnehmen
können, sonst könnte Stufe 1 sie nicht melden. `LocalDateTime` ist die
Ausnahme: Es ist ein echtes Wertobjekt mit festen Regeln, und sein Konstruktor
ist die einzige Stelle, an der diese Regeln stehen. Der Parser übersetzt
dessen `InvalidArgumentException` in `INVALID_DATE_TIME`.

### D5 – Kleine, injizierbare Hilfsklassen statt einer großen Stufe
**Entscheidung:** Stufe 1 delegiert an `LocalDateTimeParser` (Format),
`TimeZoneCatalog` (Zonen-Whitelist) und `LocalTimeResolver` (DST-Auflösung).
Sie werden per Konstruktor übergeben und haben Default-Werte.

**Begründung:** So entsteht keine God-Klasse, jede Klasse hat genau eine
Aufgabe und lässt sich einzeln testen (eigene Testdateien für Parser und
Resolver). Wegen der Defaults genügt im Normalfall `new InputValidationStage()`.

### D6 – Keine Interfaces pro Stufe
**Entscheidung:** Die Stufen sind `final class` ohne eigenes Interface.

**Begründung:** Im Moment gibt es pro Stufe genau eine Implementierung (YAGNI).
Die Tests rufen die Stufen direkt mit handgebauten DTOs auf und brauchen keine
Fakes. Falls später eine Stufe austauschbar sein soll, lässt sich ein Interface
nachträglich einführen, ohne die Aufrufer zu ändern.

### D7 – `CalendarDays` und `SupportedYears` als statische Hilfsklassen
**Entscheidung:** Beide bieten nur statische Methoden ohne Zustand.

**Begründung:** Es sind reine Funktionen (Tagesdifferenz, Jahresbereich). Sie
haben keine Abhängigkeiten, die man austauschen müsste. Stufe 2 und Stufe 3
nutzen dieselbe Definition von „Tagesverschiebung“. So kann Stufe 3 einen
falschen Wert in `ConvertedTime` erkennen.

---

## Fehlerbehandlung

### D8 – Typisierte Exceptions statt Result-Typ
**Entscheidung:** Es gibt eine abstrakte `PipelineException` und für jede Stufe
eine finale Unterklasse (`InputValidationException`, `ConversionException`,
`VerificationException`, `OutputException`). Jede Exception trägt einen Wert
aus dem `ErrorCode`-Enum und kennt ihre Stufe (`stage()`).

**Begründung:** In PHP sind Exceptions der übliche Weg, eine Kette abzubrechen.
Jede Stufe kann einfach werfen, ohne Fehler von Hand weiterzureichen. Ein
`Result<T, E>` wäre ohne Generics nur schwach typisiert. Über die Klasse
erkennt man die Stufe und kann gezielt fangen, über den Enum den genauen
Grund. Tests prüfen den Code und nicht den Meldungstext. Fehler werden nirgends
verschluckt: Die Demo fängt sie nur, um sie sichtbar auszugeben.

### D9 – Fail-fast: der erste Fehler bricht ab
**Entscheidung:** Es wird kein Sammel-Report mit mehreren Verstößen erstellt.

**Begründung:** Die Stufen bauen aufeinander auf. Ohne gültige Zone ist zum
Beispiel keine DST-Prüfung möglich. Fail-fast ist einfacher und eindeutiger.
Die Prüfreihenfolge ist festgelegt: erst die Leer-Prüfungen, dann das Format,
dann die Zonen, dann DST.

### D10 – PHP-Warnungen werden zu Exceptions
**Entscheidung:** `bootstrap.php` installiert einen Error-Handler, der jede
Warning, Notice und Deprecation in eine `ErrorException` umwandelt.

**Begründung:** „Kein stilles Schlucken“ soll auch für die PHP-Ebene selbst
gelten. Eine Warnung, die sonst nur im Log landen würde, bricht so sichtbar ab.

### D11 – Meldungen auf Deutsch, Codes auf Englisch
**Entscheidung:** Exception-Texte sind deutsch und nennen den konkreten Wert
(z. B. „Tag 30 existiert im Monat 02/2024 nicht“). `ErrorCode`-Werte sind
englische Konstanten (`INVALID_DATE_TIME`). Bei Zonen in falscher
Groß-/Kleinschreibung schlägt die Meldung den richtigen Namen vor.

**Begründung:** Die Texte richten sich an Menschen, die Codes an Programme
(stabil, gut zu greppen).

---

## Fachliche Entscheidungen

### D12 – Eingabeformat `YYYY-MM-DDTHH:MM[:SS]` ohne Offset, mit eigenem strengen Parser
**Entscheidung:** Erlaubt ist nur dieses Format, mit `T` oder Leerzeichen als
Trenner und optionalen Sekunden. Ein Offset oder `Z` wird mit gezieltem Hinweis
abgelehnt. Bruchteilsekunden, Freitext, nicht aufgefüllte Felder und
Leerzeichen am Anfang oder Ende sind nicht erlaubt. Geparst wird mit Regex und
`checkdate()`, **nicht** mit `new DateTimeImmutable($string)`.

**Begründung:** Der eingebaute DateTime-Parser ist für eine Validierungsstufe zu
nachsichtig. Er akzeptiert Freitext („tomorrow“), macht aus dem 30.02. still
den 01.03., und ein Offset im String würde die angegebene Zone A überstimmen.
Das wäre stilles Schlucken. Die Zone A wird getrennt angegeben, deshalb wäre
ein Offset im Zeitstempel doppelt und könnte der Zone widersprechen. Eingaben
werden nicht still getrimmt. Eine Eingabe nur aus Leerzeichen gilt aber als
„leer“ (`EMPTY_INPUT`), weil das die hilfreichere Meldung ist.

### D13 – Nur IANA-Zonen in exakter Schreibweise
**Entscheidung:** Gültig sind genau die Namen aus
`DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC)`, mit exakter
Groß-/Kleinschreibung. Feste Offsets (`+02:00`) und Abkürzungen (`CEST`, `EST`,
`utc`) werden abgelehnt (`UNKNOWN_TIME_ZONE`). Die Stufen 2 und 3 lehnen
`DateTimeZone`-Objekte ohne Regeln ab (`UNSUPPORTED_TIME_ZONE_TYPE`).

**Begründung:** Offsets und Abkürzungen kennen keine Sommerzeitregeln.
Abkürzungen sind außerdem mehrdeutig („IST“ steht für Indien, Irland und
Israel). Eine DST-korrekte Umrechnung ist damit nicht möglich. Die Whitelist
ist nötig, weil `new DateTimeZone()` uneinheitlich reagiert:
`'europe/berlin'` wird akzeptiert, behält aber den falsch geschriebenen Namen;
`' Europe/Berlin'` wird still getrimmt; `'utc'` wird zu einer Abkürzung statt
einer Regelzone. Hinweis: Welche Legacy-Aliase gelten, bestimmt die tzdata
von PHP. Im Test-Build fehlt zum Beispiel `US/Eastern`.

### D14 – DST-Lücke ist immer ein Fehler
**Entscheidung:** Eine Ortszeit, die es nicht gibt (z. B. 2024-03-31 02:30 in
Europe/Berlin), führt zu `NONEXISTENT_LOCAL_TIME`.

**Begründung:** PHP verschiebt solche Zeiten sonst still nach vorn (02:30 wird
zu 03:30). Das wäre eine falsche Antwort, die nicht als Fehler auffällt. Eine
sinnvolle Standardkorrektur gibt es nicht, und sie wäre eine Annahme über die
Absicht des Nutzers.

### D15 – DST-Mehrdeutigkeit: Policy mit Default `Reject`
**Entscheidung:** `AmbiguityPolicy::Reject` ist der Default
(`AMBIGUOUS_LOCAL_TIME`, die Meldung nennt beide Offsets). Mit `Earlier` oder
`Later` wird bewusst gewählt. Die getroffene Wahl wird als `LocalTimeKind` bis
in den Report mitgeführt und dort ausgewiesen.

**Begründung:** Bei der Rückstellung gibt es 02:30 zweimal, und beide Zeitpunkte
sind gültig. Welcher gemeint ist, weiß nur der Aufrufer. PHP 8.5 wählt still
die spätere Variante (beobachtet); andere Systeme wählen die frühere. Eine
stille Wahl wäre also mindestens überraschend. Weil die Wahl im Report steht,
bleibt sie auch im Erfolgsfall nachvollziehbar.

### D16 – Eigener Algorithmus zur Ortszeit-Auflösung
**Entscheidung:** `LocalTimeResolver` sammelt alle Offsets, die die Zone in
einem Fenster von ±2 Tagen hat (`getTransitions`). Für jeden Offset bildet er
den Kandidaten „Wanduhr − Offset“. Ein Kandidat wird nur behalten, wenn er in
der Zone wieder genau diese Wanduhrzeit zeigt. Ergebnis: 0 Kandidaten = Lücke,
1 = eindeutig, 2 = mehrdeutig.

**Begründung:** Das Verfahren hängt nicht von PHPs Korrekturverhalten ab und
funktioniert allgemein: bei 30-Minuten-Umstellungen (Australia/Lord_Howe), bei
einem komplett übersprungenen Kalendertag (Pacific/Apia, 30.12.2011) und auf
der Südhalbkugel. Das Fenster ist größer als die größte mögliche
Offset-Differenz (26 h). Fehlen die Übergangsdaten, wird eine
`RuntimeException` geworfen statt still weiterzurechnen.

### D17 – Tagesverschiebung aus den Kalenderdaten, als `int`
**Entscheidung:** `dayShift` ist das lokale Datum in Zone B minus das lokale
Datum in Zone A, in Tagen (−2 … +2). Berechnet wird es über Tagesnummern, nicht
über eine Stundendifferenz.

**Begründung:** Ob eine Umrechnung über Mitternacht läuft, ist eine Frage des
Datums, nicht der Dauer. Bei 25 Stunden Offset-Differenz
(Pacific/Pago_Pago → Pacific/Kiritimati) springt das Datum um zwei Tage.

### D18 – Stufe 3 prüft vier unabhängige Invarianten
**Entscheidung:** Geprüft wird:
1. derselbe absolute Zeitpunkt, bis auf die Mikrosekunde (`U.u`);
2. das Ergebnis liegt in der *angeforderten* Zone, nicht nur mit demselben
   Offset (Asia/Seoul ≠ Asia/Tokyo, obwohl beide +09:00 haben);
3. die angegebene Tagesverschiebung passt zu den Kalenderdaten;
4. das Zieljahr liegt in 0001–9999.

**Begründung:** Das sind die Eigenschaften, die ein korrektes Ergebnis haben
muss. Jede Prüfung ist mit einem manipulierten `ConvertedTime` getestet. Einen
Rundtrip-Check (Ziel → Quelle) gibt es bewusst nicht: Ist der Zeitpunkt gleich
(Prüfung 1), garantiert PHP den Rundtrip. Der Check wäre also toter Code, der
sich nicht testen lässt.

### D19 – Unterstützter Jahresbereich 0001–9999
**Entscheidung:** Die Eingabe muss in 0001–9999 liegen. Führt die Umrechnung
aus diesem Bereich heraus (9999-12-31 23:00 Berlin → 10000-01-01 Kiritimati,
oder 0001-01-01 00:00 UTC → Jahr 0000 in New York), meldet Stufe 3
`YEAR_OUT_OF_RANGE`. Stufe 4 prüft dieselbe Grenze noch einmal als Vorbedingung
für ihr Format.

**Begründung:** ISO 8601 sieht ohne besondere Vereinbarung vierstellige Jahre
vor. PHP würde still mit „10000-01-01“ weiterrechnen und ausgeben, und das
kann kein ISO-Parser eindeutig lesen. Das ist der Datumsüberlauf an der
äußersten Grenze.

### D20 – Die Ausgabestufe schreibt nichts selbst
**Entscheidung:** `OutputFormattingStage` erzeugt einen `ConversionReport` mit
strukturierten Feldern (ISO 8601 mit Offset, Zone, Abkürzung, Offset,
Sommerzeit-Flag, Tagesverschiebung) und einer einzeiligen Zusammenfassung
`summary`. Die Ausgabe nach STDOUT übernimmt `demo.php`.

**Begründung:** Eine reine Funktion lässt sich ohne Output-Buffering testen,
und Aufrufer können die Felder weiterverarbeiten, statt Text zu parsen. Ist die
Abkürzung gleich dem Zonennamen („UTC“), wird sie nicht doppelt angezeigt.

### D21 – Keine Schaltsekunden, keine Bruchteilsekunden
**Entscheidung:** `:60` und `.123` werden abgelehnt.

**Begründung:** PHPs DateTime kennt keine Schaltsekunden. Bruchteile sind für
die Aufgabe nicht nötig und würden das Format aufweichen. Lieber lehnt die
Pipeline ehrlich ab, als still zu runden.

---

## Technik und Tests

### D22 – Minimaler PSR-4-Autoloader in `bootstrap.php`
**Entscheidung:** Der Namespace `TzPipeline\` wird auf `src/` abgebildet, mit
einer Klasse pro Datei.

**Begründung:** Composer ist nicht erlaubt. Ein zehnzeiliger Autoloader ist
einfacher als eine Liste von `require`-Anweisungen und folgt der üblichen
Konvention.

### D23 – Eigenes Mini-Test-Harness
**Entscheidung:** `tests/Harness/` enthält `TestSuite` (registrieren,
ausführen, Namensfilter), `Assert` (`same`, `true`, `contains`, `throws`,
`pipelineError`) und `AssertionFailed`. Jede Testdatei gibt eine Closure zurück,
die ihre Tests registriert. Viele Fälle sind datengetrieben (Tabellen von
Eingaben).

**Begründung:** Die Tests laufen mit `php` allein. Ein fehlgeschlagener Test
bricht die übrigen nicht ab. Unerwartete Exceptions werden mit Klasse, Meldung
und Ort gemeldet. Wenn kein Test läuft (z. B. bei einem Tippfehler im Filter),
gilt das als Fehlschlag, damit eine grüne Ausgabe nicht täuscht.
`pipelineError()` prüft in einem Schritt die Exception-Klasse (= Stufe) **und**
den `ErrorCode`.

### D24 – Doppeltes Parsen in Stufe 1 wird bewusst in Kauf genommen
**Entscheidung:** `validate()` parst den Zeitstempel, um ihn zu prüfen, und
`compute()` parst ihn erneut.

**Begründung:** So bleibt `validate()` frei von Seiteneffekten und lässt sich
einzeln aufrufen, ohne Zwischenzustand in der Stufe zu speichern. Der Aufwand
(ein Regex) ist vernachlässigbar.

### D25 – Zielversion PHP 8.3
**Entscheidung:** Der Code verwendet Sprachmittel bis PHP 8.3 (typisierte
Klassenkonstanten, `#[\Override]`, `readonly`-Klassen) und keine aus 8.4+
(Property Hooks, `new` ohne Klammern, `array_find`). Auch `mbstring` wird
nicht vorausgesetzt: Die Spaltenbreite in der Demo wird mit PCRE gezählt.

**Begründung:** Die Aufgabe verlangt PHP ≥ 8.3. Entwickelt und getestet wurde
mit PHP 8.5.4. Ein PHP-8.3-Binary war nicht verfügbar, deshalb ist die
8.3-Kompatibilität nur durch Prüfen der verwendeten Sprachmittel abgesichert.

### D26 – Testfälle mit stabilen Daten
**Entscheidung:** Die DST-Tests verwenden 2024 (EU, USA, Australien),
Sonderfälle verwenden lange zurückliegende Ereignisse (Samoa 2011).

**Begründung:** Die Ergebnisse hängen von der tzdata ab, die PHP mitbringt.
Bereits vergangene, gut dokumentierte Übergänge ändern sich bei
tzdata-Updates praktisch nicht. Geplante künftige Regeln könnten sich dagegen
noch ändern.
