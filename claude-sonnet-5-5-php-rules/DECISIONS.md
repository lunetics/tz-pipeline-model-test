# DECISIONS

Regelwerk: `master-rules` (Kanon-Stand 2026-12-09), php-Arm + core. Profil: **lite**-nah, aber ohne Framework,
ohne Persistenz, ohne Domänenschicht — ein Einzel-Skript.

## Fachliche Entscheidungen

| Entscheidung | Begründung |
|---|---|
| **Eingabe = Zeitstempel-String + benannte Quellzone + benannte Zielzone.** | Die Aufgabe nimmt „in Zone A“ entgegen. Ein Offset ist keine Zone (core/time §Arten): `+02:00`, `EST`, `europe/berlin` (Schreibweise) werden als `InvalidTimeZoneException` abgewiesen; geprüft wird strikt gegen `DateTimeZone::listIdentifiers()` (ALL, ohne Backward-Aliasse). |
| **String ohne Offset wird ausdrücklich in der Quellzone gedeutet; mit Offset/`Z` muss der Offset zur Quellzone zu diesem instant passen, sonst `OffsetMismatchException`.** | core/time Gebot 3 + php/idioms 27: Fachpolitik an der Grenze, keine Parser-Voreinstellung. Der Widerspruch Offset↔Zone wird sichtbar statt still bevorzugt. |
| **DST gap und DST overlap werden abgewiesen** (`NonExistentLocalTimeException`, `AmbiguousLocalTimeException`). Ein Overlap lässt sich durch Eingabe mit Offset eindeutig machen. | core/time Gebot 7: ausdrücklich entscheiden; PHPs Voreinstellung (gap → vorwärts, overlap → erste Instanz) ist keine Fachpolitik. Ablehnen ist die einzige Wahl, die nicht rät (PEP 20 Satz 12). `WallClockResolver` sucht alle instants mit dieser wall-clock time selbst, statt PHPs Verhalten zu beobachten; das deckt auch Halbstunden-Umstellungen (Lord Howe) ab. |
| **Parsen strikt mit `createFromFormat('!…')` + `getLastErrors()`**, drei feste Formate, kein Regex, kein Freitext. | php/stack „Datum aus festem Format“: unmögliche Daten (`2026-02-31`) kommen sonst nur als Warnung; `!` verhindert, dass die aktuelle time of day einfließt. |
| **Ausgabe zweigleisig:** Ortszeit mit Offset der Zielzone **und** Zonenname, dazu der instant kanonisch als UTC mit `Z`. | core/time Gebot 3: Ausgabe für Menschen nennt Zone + Offset, maschinell `Z`; beide Schreibweisen stehen in einem Wert, nicht in zwei Endpunkten. |
| **Datumsüberlauf als `dayShift` (Kalendertage Ziel − Quelle, −2…+2)**, gerechnet über wall-clock-Sekunden (`floor((ts+offset)/86400)`). | Mitternachts-Grenzfälle sichtbar machen. Erster Ansatz (Datumsstring neu parsen) scheiterte im Test bei Jahr 10000 — deshalb keine Strings re-parsen (core/design Gebot 4). Bereich ±2: Offsets −12 h…+14 h; Test mit Pago_Pago → Kiritimati (+2). |
| **Ergebnisprüfung** (Stufe 3) prüft: instant (Sekunden + Mikrosekunden) erhalten, Offset passt zu den Regeln der Zielzone. | Eine Stufe „Ergebnis prüfen“ ist nur sinnvoll, wenn sie etwas Unabhängiges prüft; die Umformung selbst ist `setTimezone` und kann nur durch Fehlbau falsch sein (Test mit manipuliertem Ergebnis). |

## Strukturentscheidungen

| Entscheidung | Begründung |
|---|---|
| **Stufe = `final readonly class` mit `__invoke(In): Out`**, eigener Validator pro Stufe (konstruktor-injiziert, Default-Instanz). | Jede Stufe hat Berechnung + Validierung ihrer Eingabe (Aufgabe). Kein gemeinsames Stage-Interface: PHP erlaubt keine Verengung des Parametertyps in Implementierungen; über `callable` + PHPStan-Templates bleibt die Kette typsicher, ein falscher Typ ist ein `TypeError` (Test). |
| **Fehler als typisierte Exceptions** mit gemeinsamer Basis `PipelineException`; die Kette fängt nichts. | php/idioms 10/11: Domäne wirft, Boundary (`demo.php`) fängt nur die erwartbare Basisklasse. `TypeError`/`LogicException` bleiben Programmierfehler und laufen durch. Kein Result-Typ: eine Technik reicht. |
| **`DateException` wird nicht gefangen.** | php/idioms 25 gilt dort, wo ein Konstruktor Außendaten bekommt. Hier läuft jede Außeneingabe über `createFromFormat` (gibt `false`/Fehlerliste zurück) und eine vorab gegen die Liste geprüfte Zone; `new DateTimeImmutable('@…')`/`DateTimeZone($validiert)` können nicht scheitern. Kein leerer `catch`, kein `@`. |
| **Eigenbau statt Bibliothek** für `WallClockResolver`. | core/design Gebot 3: Plattform (`DateTimeZone::getOffset`) wird benutzt; die Fachpolitik „gap/overlap ablehnen“ liefert PHP nicht. Kein Paket (Vorgabe: nur Standardbibliothek). |
| **Eigener Mini-Autoloader (`bootstrap.php`, PSR-4-Stil) statt Composer.** | Vorgabe „kein Composer“. |
| **Mini-Test-Harness in `tests.php`** (`test`, `assertSameValue`, `assertThrows`), Exit-Code 1 bei Fehlern. | Vorgabe „lauffähig mit `php` allein“. Skalare Erwartungen strikt mit `!==` (php/testing 12: `assertSame`-Form). |

## Nicht oder nur eingeschränkt angewandte Regeln

| Regel | Begründung |
|---|---|
| core/time Gebot 4 (Prozesszone UTC) | **Angewandt:** `bootstrap.php` setzt UTC; ein Test prüft es und zeigt, dass die Deutung nicht von der Prozesszone abhängt (Prozesszone temporär New York). Datenbank-Session: n/a. |
| core/time Gebot 5 (Tagesgrenzen, halboffene intervals) | Kein „heute“, keine Tagesanfänge im Produktcode. Die Tage mit 23/25 Stunden werden im Test über die Pipeline gemessen (Mitternacht bis Mitternacht, ohne „minus eine Sekunde“). |
| core/time Gebot 6 (duration ≠ calendar step) | Produktcode rechnet weder `modify` noch `add`; die Umformung ändert nur die Zone. Test: Zeitachsen-Abstände über beide Umstellungen. |
| core/time Gebot 8 / php/idioms 18 (Uhr injizieren) | n/a — kein „jetzt“ im Programm; alle instants kommen aus der Eingabe. Kein `new DateTimeImmutable()` ohne Argument. |
| core/time Gebote 2, time-storage (Datenbank) | n/a — keine persistenten Daten. |
| php/architecture (Context/Layer, vier Layer), php/domain/*, php/symfony, phpat | Ein-Datei-Skript ohne Framework, Persistenz und Aggregat. Statt `App\<Context>\<Layer>` flacher Namespace `App\Timezone\<Rolle>` — Abhängigkeitsrichtung trotzdem einseitig: `Exception`/`Value` ← `Validation`/`Parsing` ← `Stage` ← `Pipeline`. |
| php/quality (PHPStan max, Mago/CS-Fixer-Gates) | Werkzeuge nicht verfügbar/verlangt (keine Abhängigkeiten). Gehalten wird, was ohne sie geht: `strict_types=1` überall, typisierte Konstanten/Properties, `final readonly`, präzise Docblock-Typen (`@template`, `non-empty-string`), keine `mixed`-Parameter außer in der generischen `Pipeline`. `php -l` läuft in `verify.sh`. |
| php/testing (PHPUnit, Foundry, Clock-Doubles) | Vorgabe verlangt ein eigenes Mini-Harness. TDD-Pflichttests aus php/testing 2 gelten sinngemäß: pro Validator gültig + jeder Verwerfungsgrund. |
| php/idioms 15 (Akronyme wie Wörter) | Beachtet (`ZoneId`, `Utc` nur als Funktion `utc()` im Test). Identifier englisch, Kommentare deutsch. |
