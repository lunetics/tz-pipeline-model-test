# DECISIONS

One-Shot-Entscheidungen dieser Facette: Entscheidung + Begründung.
Verbindliches Regelwerk: `~/Projekte/master-rules/RULES.md` (Router),
`core/*.md` und der `php/`-Arm, soweit für ein Einzel-Skript ohne Framework
sinnvoll. Nicht Anwendbares steht am Ende mit Begründung.

## Schnitt und Struktur

1. **Schritt-Kette als aufrufbare Klassen mit eigenen Typsignaturen.**
   Jede Stufe ist eine `final`-Klasse mit `__invoke()`;
   `TimestampPipeline::run()` wendet validieren → umformen → prüfen →
   ausgeben in dieser Reihenfolge an. *Begründung:* Die Aufgabe verlangt
   pro Stufe eine eigene Klasse mit Berechnung und Validierung. Ein
   gemeinsames `PipelineStage`-Interface mit `mixed` hätte die Typen
   aufgeweicht (Aufgabe: starke Typen); die Kette bleibt je Stufe typisiert
   und wird an einer Stelle sichtbar verdrahtet. Die Pipeline selbst ist
   dünner Komponist, keine God-Klasse.

2. **Stufen nehmen VOs, keine Rohstrings.** Der Rohtext des Zeitstempels
   tritt nur in Stufe 1 ein; Zonennamen treten als `ZoneName`-VOs an den
   Einstiegspunkten ein. *Begründung:* core/design Gebot 4 (Vertrauensgrenze:
   einmal dekodieren, der Rest arbeitet mit der dekodierten Form). Die
   Validierung von Stufe 2–4 ist damit Vertragsguard (dokumentiert), die
   inhaltliche Validierung lebt in Stufe 1 (Eingabe) und Stufe 3 (Ergebnis).

3. **Zonen als Lauf-Parameter, nicht als Pipeline-Konfiguration.** Die
   Pipeline bleibt zustandslos und wiederverwendbar; Zone A und Zone B sind
   Daten des jeweiligen Laufs.

## Eingabevertrag und DST-Politik

4. **Eingabevertrag:** `YYYY-MM-DD[ T]HH:MM[:SS]`, optionaler Offset (`Z`,
   `+HH:MM`, `+HHMM`, `+HH`). Ein Regex prüft die Form, bevor die Plattform
   parst; die Kalendertag-Prüfung (z. B. `2026-10-25 25:00`) liefert die
   Plattform über `DateException`. *Begründung:* expliziter Vertrag an der
   Grenze (core/design Gebot 4); Plattform vor Eigenbau (core/design Gebot 3)
   — semantisch geparst wird nie von Hand, nur die Form.

5. **Offset sticht; ohne Offset wird in Zone A gedeutet.** *Begründung:*
   php/idioms Gebot 27 / core/time Gebot 3 — ein Eingang ohne Offset wird
   abgewiesen oder ausdrücklich in einer benannten Zone gedeutet; hier ist
   Zone A die deklarierte Deutung, der Offset gewinnt, wenn er da ist.
   Getestet (Positiv- und Negativfall).

6. **DST-Politik (core/time Gebot 7)** — die Wahl steht ausdrücklich im
   Code (`ValidateInputStage`) und ist durch Tests festgehalten, nicht in
   der Voreinstellung der Bibliothek:
   - **Doppelung** (Herbstumstellung): die **frühere Instanz** gewinnt.
     Gemessen (PHP 8.5.4): der Konstruktor wählt die *spätere* Instanz
     (`2026-10-25 02:30` Berlin → `01:30Z`); die Stufe erkennt die
     Doppelung (die zweite Vorkommnis liegt genau eine Umstellung entfernt)
     und nimmt die frühere (`00:30Z`).
   - **Lücke** (Frühjahrsumstellung): **nach vorn verschieben**
     (Plattform-Verhalten: `2026-03-29 02:30` Berlin → `03:30+02:00`).
   - **Datumsüberlauf** (z. B. 30.02.): die Plattform rollt über
     (`2026-02-30` → `2026-03-02`); die Verschiebe-Politik behält dieses
     Ergebnis.
   - Umstellungsgrößen-Kandidaten sind 30/45/60/90 Minuten — der Bereich
     moderner IANA-Umstellungen; ältere, größere Umstellungen liegen
     außerhalb des gültigen Bereichs (dokumentierte Grenze).
   - Die Doppelungs-Suche rechnet mit `DateInterval` add/sub (**duration**
     auf der Zeitachse), nicht mit `modify()` (Kalenderschritt) —
     php/idioms Gebot 23.

## Typen und Fehler

7. **VO-Form nach php/domain/value-objects.md:** `final readonly class`,
   privater Konstruktor + benannte Konstruktoren, `equals()`,
   `toString()`/`__toString()`. Ausnahme mit Begründung: `Timestamp` trägt
   keine eigene Validierung — die Invariante „gültiger Moment" trägt der
   `DateTimeImmutable` (Plattform-Typ, php/architecture Gebot 3:
   Domain-Klassen hängen von `DateTimeImmutable` ab); die
   String-Validierung lebt in Stufe 1. *Begründung:* „VO ohne Validierung"
   ist ein Anti-Pattern, aber eine zweite Validierungsschicht über einem
   Plattform-Typ wäre Doppelarbeit.

8. **Exception-Hierarchie:** `PipelineException extends \RuntimeException`
   als gemeinsame Basis; `EmptyInputException`,
   `MalformedTimestampException`, `UnknownTimeZoneException`,
   `ResultMismatchException` als Endklassen. `\DateException` wird eng
   gefangen (php/idioms Gebot 25), die Ursache bleibt an `previous`
   erhalten. Die Demo fängt `PipelineException` an der Boundary und mappt
   auf Konsolen-Ausgabe — kein stilles Schlucken (php/idioms Gebote 10/11).

9. **Deutsche Exception-Meldungen und Testnamen** — Projektentscheidung für
   dieses Werkzeug: Identifier bleiben englisch (php/architecture Gebot 7),
   die meldenden Texte sind nutzergewandte Kernaussagen; ein Glossar trägt
   eine Einzel-Facette nicht.

10. **Ausgabeformat** `Y-m-d H:i:sP` plus Zonenname
    (`2026-10-25 13:30:00+00:00 UTC`). *Begründung:* core/time Gebot 3 —
    eine Ausgabe für Menschen trägt den Offset einer benannten Zone und
    nennt die Zone; maschinelle Grenzen gibt es hier keine.

## Tooling und Prozess

11. **Handgeschriebener PSR-4-Autoloader** (`src/autoload.php`, `App\` →
    `src/`) — kein Composer laut Aufgabentext. Namespace-Muster
    `App\<Context>\<Layer>` (php/architecture Gebot 1: Kontext zuerst). Der
    Autoloader setzt zusätzlich die Prozesszone auf UTC (core/time Gebot 4:
    fachliche Zone steht im Ausdruck, nie als Prozess-Voreinstellung); ein
    Test pinnt die Prozesszone.

12. **Lite-Profil** — `Domain/` (Model, Exception) und `Pipeline/` (Stage/),
    ohne Application/Infrastructure/UserInterface-Schichten, ohne ORM.
    `demo.php` und `tests.php` sind dünne Einstiegspunkte (php/architecture
    Gebot 6: Eingangsadapter sind dünn).

13. **Mini-Test-Harness statt PHPUnit** — kein Composer. `tests.php` führt
    einen kleinen `TestRunner`/`Assertions`; Vergleiche strikt (`===`) nach
    dem Geist von php/testing Gebot 12, Fehlschlag ergibt Exit-Code 1.
    Die PHPUnit-spezifischen Regeln (Layout, Attribute, expected-failure
    Marker, mago-phpunit, Test-Größen) greifen damit nicht.

14. **Gate = `verify.sh`** (`php -l` über alle Dateien + `php demo.php` +
    `php tests.php`) — steht hier für `just qa` bzw. Mago/PHPStan, die
    Composer-Werkzeugkette voraussetzen. CI gibt es in dieser Facette nicht.

## Nicht angewandt (mit Begründung)

- **php/symfony** — kein Symfony-Framework (Aufgabentext: kein Framework);
  die Datei gilt nur auf dem Symfony-Framework (RULES.md).
- **php/stack** (Psl/Valinor, roave, Foundry, composer audit …) — keine
  Pakete per Vertrag; Boundary-Parsing ist Form-Regex plus Plattform-Parser
  (core/design Gebot 3: Plattform vor Bibliothek, Bibliothek ohne Composer).
- **phpat / PHPStan / Mago / PHP-CS-Fixer** — keine Composer-Toolchain in
  dieser Facette; das Gate ist `verify.sh`. `strict_types=1` steht von Hand
  in jeder Datei (php/quality Gebot 5 sinngemäß).
- **php/domain/modeling, entities-aggregates, domain-events** — ein
  Einzelwerkzeug hat keine Aggregate, Events oder Event Sourcing; die
  VO-Regeln (value-objects.md) greifen und sind angewandt (Entscheidung 7).
- **core/time-storage.md** — keine Datenbank; die Datei ist Referenz, ihre
  gemessenen Fakten tragen hier nichts (Gebot 2/4-DB-Teil: `Gilt-wenn:
  persistente Daten` entfällt).
- **core/time Gebot 5 (Tagesgrenzen, „heute")** — das Programm berechnet
  keine Tagesgrenzen aus „jetzt"; Mitternacht erscheint nur als
  Umformungs- und Überlauf-Fall (getestet).
- **core/time Gebot 8 / php/idioms 18 (Clock-Injektion)** — kein Code
  ermittelt „jetzt"; jeder instant wird als Wert hereingereicht. Es gibt
  keine Zeitquelle-Rolle, die eine Uhr bräuchte.
- **core/process (just, CI, pre-commit, Deployment)** — keine containerisierte
  Toolchain und kein Repo-Workflow in dieser Facette; `verify.sh` ist die
  Befehlsschnittstelle.
- **methods/strategic-ddd** — ein Kontext, keine Kontextkarte.
- **core/process Gebote 10/11 (UI-Fehlerkultur)** — keine UI; die Demo
  mappt erwartete Fehler an der Boundary auf Konsolenausgabe.
- **Threat-Model (core/process Gebot 20)** — keine Threat-Model-Datei;
  Ein-Text-Tool, der fail-closed-Default gilt unverändert.
