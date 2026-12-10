# Entscheidungen

One-Shot ohne Rückfragen: Jede Entscheidung steht hier mit Begründung.
Regelwerk: `~/Projekte/master-rules`, **Kanon-Stand: 2026-12-09 · 8607e0a**.
Begriffe nach `GLOSSARY.md` §Time and date (instant, wall-clock time, calendar
date, time of day, duration, calendar step, DST gap, DST overlap).

## Fachliche Entscheidungen

### E1 — Was hereinkommt: wall-clock time plus IANA-Zone, Offset optional

**Entscheidung:** Die Eingabe ist eine wall-clock time („was die Uhr in Zone A
zeigt“), die Quellzone und die Zielzone als IANA-Namen. Ein Offset in der
Eingabe ist erlaubt. Er muss zu einer Lesart in Zone A passen und wählt im DST
overlap die Instanz.
**Begründung:** „Zeitstempel in Zone A“ beschreibt eine Ablesung in einer
benannten Zone, keinen bloßen instant. Ohne Offset wird der Text ausdrücklich
in Zone A gedeutet; das ist Fachpolitik an der Grenze, keine Voreinstellung
eines Parsers (core/time Gebot 3). Der Offset ist der einzige Weg, einen DST
overlap je Eingabe statt je Pipeline zu entscheiden; ein Offset, der zu Zone A
nicht passt (z. B. `Z` für Berlin im Juli), wird abgewiesen statt umgedeutet.

### E2 — Eigene Grammatik statt `datetime.fromisoformat`

**Entscheidung:** Genau eine Schreibweise: `JJJJ-MM-TTThh:mm[:ss[.ffffff]]`
mit optionalem `Z` oder `±hh:mm`. Das Trennzeichen ist nur `T`, es gibt keine
Basisform (`20261025T1000`), kein Wochendatum, kein Entfernen von Leerraum,
nur ASCII-Ziffern (`re.ASCII`). Die Werte entstehen direkt über `date(...)`
und `time(...)`.
**Begründung:** Gemessen: `fromisoformat("2026-10-25T24:00")` wirft unter
Python 3.11.13, 3.12.11 und 3.13.5 einen `ValueError`, unter 3.14.4 liefert es
still den 26.10. 00:00. Die Aufgabe sagt ≥ 3.11 zu; dieselbe Eingabe muss auf
allen zugesagten Versionen gleich behandelt werden (master-rules RULES.md
§Versions-Voraussetzung: maßgeblich ist die zugesagte Mindestversion). Eine
deklarierte Schreibweise je Grenze verlangt core/time Gebot 3; jede weitere
Schreibweise wäre ein eigener input channel mit eigenen Tests (core/testing
Gebot 1). Nebeneffekt: Ein naives `datetime` entsteht nirgends, auch nicht
kurzzeitig (python/idioms Durchgang 7 Gebot 1). Prior Art (core/design
Gebot 3) wurde in der vorgeschriebenen Reihenfolge geprüft: Die Plattform hat
nur `fromisoformat` (verworfen, s. o.), eine Bibliothek ist ausgeschlossen
(nur Standardbibliothek). Der Grund steht einzeilig am Docstring von
`ParseStage`.

### E3 — Was die Grammatik bewusst abweist

| Eingabe | Grund |
|---|---|
| `2026-10-25` (ohne Uhrzeit) | Ein calendar date ist nicht Mitternacht eines instant (core/time Gebot 1). |
| `…T24:00` | Bezeichnet eine Tagesgrenze, keine Ablesung; die Versionen behandeln es verschieden (E2). |
| `…T23:59:60` | `datetime` kennt keine Schaltsekunde. |
| `…-00:00` | RFC 3339 §4.3: „Offset unbekannt“. Raten verbietet core/time Gebot 7. |
| `…+24:00`, `…+01:60` | Außerhalb des Offset-Bereichs von `tzinfo` (strikt unter 24 h). |
| Leerraum-only | Gilt als leer (`EmptyInputError`), nicht als ungültiges Format. |

### E4 — Gültige Zonen

**Entscheidung:** Erlaubt sind nur Namen aus `zoneinfo.available_timezones()`,
mit exakter Groß-/Kleinschreibung. `localtime` und `Factory` sind
ausdrücklich ausgeschlossen. Abkürzungen (`CEST`) und Offsets (`+01:00`) sind
keine Zonen.
**Begründung:** Gemessen: `ZoneInfo("localtime")` lädt die Systemzone des
Rechners und steht in `available_timezones()`. Das würde die Rechnerzone über
einen Namen in die Pipeline tragen, was core/time Gebot 4 ausschließt.
`Factory` ist der IANA-Platzhalter für „keine Zone gesetzt“. `posixrules` lädt
`ZoneInfo`, es steht aber nicht in `available_timezones()` und fällt deshalb
heraus. Pfade (`../`, absolut) weist schon die Mitgliedschaftsprüfung ab. Die
Prüfung ist LBYL mit fachlichem Inhalt („ist ein Ortsname“), ohne zusätzliches
`except` für denselben Fehlschlag (python/idioms Durchgang 1 Gebot 3).

### E5 — DST gap und DST overlap: Voreinstellung „abweisen“

**Entscheidung:** `GapPolicy.REJECT | SHIFT_FORWARD` und
`OverlapPolicy.REJECT | EARLIER | LATER`, Voreinstellung jeweils `REJECT`.
Die Politik gilt je Pipeline (`build_pipeline(...)`), je Eingabe wählt der
Offset (E1). Ein Offset hat Vorrang vor `OverlapPolicy`. Eine wall-clock time
in der DST gap bleibt auch mit Offset ungültig, `SHIFT_FORWARD` greift dann
nicht: Die Eingabe behauptet eine exakte Ablesung, die es nicht gibt.
**Begründung:** core/time Gebot 7 verlangt, dass die Mehrdeutigkeit dort
entschieden wird, wo sie entsteht, und nicht von der Voreinstellung des
Parsers. Python nimmt `fold=0` an und akzeptiert die DST gap stillschweigend.
`SHIFT_FORWARD` verschiebt um die Länge der Lücke (Berlin `02:30` →
`03:30+02:00`, Lord Howe um 30 Minuten). Umgesetzt ist das über die
dokumentierte PEP-495-Semantik (`fold=0` deutet in der Lücke mit dem Offset vor
der Umstellung), getestet mit festen Erwartungswerten. Eine Rückwärts-Option
gibt es nicht: Dafür fehlt ein Anwendungsfall.

### E6 — Lesarten bestimmen statt `fold` vertrauen

**Entscheidung:** `LocalizeStage` bildet beide `fold`-Varianten, rechnet sie
nach UTC und zurück und behält nur die Varianten, die dieselbe wall-clock time
ergeben. Das Ergebnis sind 0 (DST gap), 1 oder 2 Lesarten (DST overlap),
dedupliziert über den UTC-Wert und früheste zuerst.
**Begründung:** Diese Rundreise funktioniert für jede Zone und jede
Lückenlänge (getestet mit Berlin, Santiago ohne Mitternacht und Lord Howe mit
30 Minuten). Die Deduplizierung läuft in UTC, weil `==` bei gleicher `tzinfo`
`fold` ignoriert (python/idioms Durchgang 7 Gebot 3).

### E7 — Fünf Stufen statt vier

**Entscheidung:** Parse → Localize → Convert → Verify → Format. Die Aufgabe
nennt vier Schritte; „Eingabe validieren“ ist hier auf Parse (Vertrauensgrenze)
und Localize (Verankerung in Zone A) verteilt.
**Begründung:** Parse prüft Text ohne Zonenwissen. Localize trifft die
DST-Entscheidung, hat eigene Politiken und eigene Fehlerklassen und braucht
die geladene Zone. Zusammengelegt hätte eine Stufe zwei Gründe, sich zu
ändern.

### E8 — Stufenvertrag: `run` = `validate` + `_compute`, Typ je Übergang

**Entscheidung:** Die abstrakte Basis `Stage[In, Out]` hat ein `@final run()`,
das immer zuerst `validate()` und dann `_compute()` aufruft. `_compute` ist
geschützt; einen öffentlichen Weg an der Prüfung vorbei gibt es nicht.
`Pipeline.then()` nimmt nur eine Stufe an, deren Eingabetyp zum bisherigen
Ausgangstyp passt; das prüft mypy. Jeder Übergang hat einen eigenen Typ. So
nimmt `FormatStage` nur eine `VerifiedConversion` an: Ungeprüftes zu
formatieren schlägt schon in der Typprüfung fehl.
**Begründung:** Würde man die Basisklasse streichen (Deletion-Test,
core/design Gebot 1), müsste jede Stufe die Reihenfolge selbst einhalten und
könnte sie vergessen. Die Klasse bündelt also eine Regel und reicht nicht nur
durch. Eine Komfortfunktion `convert(text, a, b)` gibt es bewusst nicht: Sie
würde nur `RawInput` und `build_pipeline()` durchreichen (core/design
Gebot 2).

### E9 — Was jede Stufe validiert

| Stufe | `validate` | Begründung |
|---|---|---|
| Parse | Pflichtfelder nicht leer | Die Inhaltsprüfung ist das Parsen selbst („Parse, don't validate“, core/design Gebot 4). Vorher zu prüfen und danach erneut zu dekodieren wäre „Prüfung vor der Dekodierung“. |
| Localize | Wertebereich; gap, overlap und Offset auflösbar | `_resolve` läuft in `validate` und in `_compute`. Das ist bewusst doppelt, weil die Funktion rein und billig ist. Ließe man `validate` ein Ergebnis liefern, bräche das den Stufenvertrag. |
| Convert | Quellwert und instant im umrechenbaren Bereich | Sonst entstünde in `astimezone` ein roher `OverflowError` statt eines typisierten Fehlers. |
| Verify | Zielzone = angeforderte Zone; gleicher instant (in UTC); Lesart = Anzeige der Zone | Prüft das Ergebnis der Vorstufe und ist mit handgebauten `ConvertedTime` testbar. In der Kette nachgewiesen mit einer absichtlich falschen Convert-Stufe. |
| Format | Zone hat einen IANA-Namen | Eine Ausgabe für Menschen nennt ihre Zone (core/time Gebot 3). `ZoneInfo.from_file` liefert `key = None`; typeshed führt `key` als `str`. |

### E10 — Wertebereich 0001-01-02 bis 9999-12-30

**Entscheidung:** Werte mit Datum außerhalb dieses Bereichs weist Localize
(wall-clock time) bzw. Convert (Quellwert und instant) mit `DateRangeError` ab.
**Begründung:** Jeder Offset liegt strikt unter 24 h, also hält ein Tag
Abstand zu `date.min`/`date.max` jede Umrechnung im darstellbaren Bereich.
Exakt je Zone zu rechnen hieße, erst umzurechnen und dann den Überlauf zu
fangen. Die Regel ist bewusst konservativ und für reale Daten ohne Belang.

### E11 — Ausgabe: RFC 9557 für Menschen, RFC 3339 mit `Z` für den instant

**Entscheidung:** `source` und `target` werden als
`2026-10-25T02:30:00+01:00[Europe/Berlin]` geschrieben (RFC 9557:
RFC-3339-Zeitstempel plus IANA-Zone in Klammern), `instant_utc` als
`2026-10-25T01:30:00Z`. Sekundenbruchteile erscheinen nur, wenn sie vorhanden
sind (`isoformat`, RFC 3339 erlaubt das).
**Begründung:** core/time Gebot 3: Eine Ausgabe für Menschen trägt den Offset
einer benannten Zone und nennt die Zone, ein instant hat kanonisch `Z`. Die
Zielangabe allein wäre doppeldeutig, weil `01:30` in New York am 01.11.
zweimal vorkommt. Erst Offset und Zone zusammen machen sie eindeutig. Für die
Kombination gibt es mit RFC 9557 einen Standard statt einer Hausnotation.

### E12 — `day_shift` ist ein Abstand von calendar dates, keine duration

**Entscheidung:** `day_shift = target.date() - source.date()` aus den
wall-clock-Daten in Zone A und Zone B. Werte von −2 bis +2 kommen vor
(Pago Pago → Kiritimati: +2).
**Begründung:** Ein calendar date aus einem instant entsteht nur in einer
benannten Zone (core/time Gebot 5); hier sind es genau Quell- und Zielzone.
Aus UTC-Daten berechnet wäre der Wert falsch; eine Mutationsprobe bestätigt,
dass die Tests das fangen.

### E13 — Keine Uhr

**Entscheidung:** Die Pipeline fragt nie nach „jetzt“, nimmt keine Uhr an und
liest die Prozesszone nicht.
**Begründung:** Keine Stufe trifft eine Entscheidung, die von „jetzt“ abhängt.
core/time Gebot 8 und python/idioms Durchgang 7 Gebot 4 kommen damit nicht zum
Zug.

### E14 — Fehlersignal: Exceptions mit Attributen, kein Result-Typ

**Entscheidung:** Die Aufgabe erlaubt Exception oder Result-Typ; gewählt ist
die Hierarchie `PipelineError` → neun konkrete Klassen. Jede trägt `stage` und
ihre fachlichen Werte als Attribute (`field`, `value`, `offsets`, `valid`,
`check` …). Der Meldungstext ist deutsch.
**Begründung:** python/idioms Durchgang 4 Gebot 1 (Exceptions sind das einzige
Fehlersignal) und Gebot 2 (Kontext in Attributen, nicht nur im Text). Gefangen
wird eng: in `ParseStage` nur der `ValueError` der Konstruktoren, übersetzt
mit `raise … from err`. `demo.py` fängt am Rand der work unit nur
`PipelineError`, zeigt die Abweisung an und endet mit Exit 1, wenn der Verlauf
nicht der Erwartung entspricht (core/process Gebot 19). Ein `except Exception`
gibt es nirgends.

## Regelwerk: angewandt, abgewichen, nicht anwendbar

### core/time.md

| Gebot | Status | Umsetzung |
|---|---|---|
| 1 Eine Art, eine Darstellung | angewandt | Je Übergang ein Typ; `WallClockTime` (calendar date + time of day ohne Zone), ab Localize aware `datetime` in IANA-Zone; ein calendar date wird nie zu Mitternacht (E3). |
| 2 Speicherung eines instant | nicht anwendbar | `Gilt-wenn: persistente Daten`; es wird nichts gespeichert. |
| 3 Grenze mit Offset | angewandt | Eingang ohne Offset wird ausdrücklich in Zone A gedeutet, mit Offset wird er geprüft (E1); Ausgang in einer deklarierten Schreibweise (E11). Vertragstests: `test_parse_stage`, `test_format_stage`. |
| 4 Prozesszone UTC | **Abweichung, deklariert** | Ein Skript setzt die Prozesszone seines Aufrufers nicht um (`os.environ["TZ"]` in `demo.py` wäre eine Nebenwirkung). Das Ziel des Gebots („jeder Pfad deutet gleich“) ist stattdessen direkt belegt: `ProcessZoneIndependenceTest` rechnet unter vier Prozesszonen und verlangt identische Ergebnisse; eine Mutation, die die Prozesszone liest, macht genau diesen Test rot. Die Session-Zone einer Datenbank ist nicht anwendbar. |
| 5 „Heute“, Tagesgrenzen | angewandt | Kein „heute“; `day_shift` aus den benannten Zonen (E12); Tag ohne Mitternacht (`America/Santiago`) getestet; intervals gibt es nicht. |
| 6 duration ≠ calendar step | angewandt | Die Umformung ist reine Zeitachse (`astimezone`), es gibt keine `timedelta`-Arithmetik auf Zonenwerten. Wo Tests Abstände messen, laufen sie über UTC. |
| 7 Mehrdeutige wall-clock time | angewandt | E5/E6; Tests für DST gap und DST overlap am Eingang und in der Zielzone. |
| 8 Zeitquelle | nicht anwendbar | E13. |

### core/time-storage.md

Nicht anwendbar: eine Referenz zu Datenbank-Zeittypen, und das Programm hat
keine Datenbank. Geprüft wurde, ob ihre Lehre ohne Datenbank trägt: Zone und
Offset werden nie aus einem Text mit Offset „zurückgelesen“ (E1, E11).

### python/idioms.md

| Durchgang | Status | Umsetzung |
|---|---|---|
| 1 EAFP/LBYL, `is None` | angewandt | `.get` für die Ausschlussliste (Fehlen ist dort der Normalfall); `0 if second is None else int(second)` statt `or`; die Zonenprüfung ist LBYL mit Fachinhalt (E4). |
| 2 `match` | angewandt | `match` mit `assert_never` über `GapPolicy` und `OverlapPolicy`; die Anzahl der Lesarten (offenes `int`) per `if`. |
| 3 Datenhaltung | teilweise | pydantic an der Grenze ist **nicht anwendbar**, weil nur die Standardbibliothek erlaubt ist; `ParseStage` übernimmt die Grenze von Hand. Kern: `dataclass(frozen=True, slots=True)`, `tuple` statt `list`, `__post_init__` nur prüfend. |
| 4 Exceptions | angewandt | E14. |
| 5 Comprehensions, 6 Guard Clauses | angewandt | Höchstens ein `for` und ein Filter; Vorbedingungen oben. |
| 7 Zeit | angewandt | G1: kein naives `datetime` (E2); G2: kein `timedelta` auf `ZoneInfo`-Werten; G3: Vergleiche und Deduplizierung in UTC; G4: nicht anwendbar (E13); G5: ein Text ohne Offset wird ausdrücklich gedeutet; G6: nicht anwendbar (keine Datenbank). |

### python/quality.md, python/stack.md, python/testing.md

- **Ruff:** angewandt mit der Positivliste aus python/quality in
  `pyproject.toml`; Ausnahmen mit Begründung am Eintrag. `ASYNC` fehlt
  (`Gilt-wenn: Async-Fläche`), `PT` fehlt, weil die Aufgabe `unittest`
  verlangt und `PT009` jedes `self.assertEqual` melden würde. `T201` ist nur
  für `demo.py` ausgenommen. Gelaufen: Ruff 0.16.8, `ruff check` und
  `ruff format --check` ohne Befund.
- **mypy strict:** angewandt, `python_version = "3.11"`, plus die
  `enable_error_code`-Liste des Kanons. Gelaufen: mypy 2.4.1
  (`uvx --offline mypy .`), 18 Dateien ohne Befund.
- **ty, deptry, import-linter, pip-audit:** nicht angewandt. ty ist lokal
  nicht installiert. deptry und pip-audit setzen Abhängigkeiten voraus, die es
  hier nicht gibt. import-linter hat `Gilt-wenn: mehrpaketige Schichtung`.
- **Gate-Runner `check.sh` und `just`:** nicht angelegt. Die Aufgabe gibt die
  Einstiegspunkte vor, und `verify.sh` ist der vorhandene Runner (darf nicht
  verändert werden). Die statischen Befehle stehen im README.
- **python/stack (uv, `[project]`, src-Layout, hatchling, `.python-version`):**
  nicht anwendbar. Die Aufgabe verlangt `python3 demo.py` und
  `python3 -m unittest discover` ohne Installation und ohne Abhängigkeiten;
  `unittest discover` findet Tests nur im Ordner selbst. `pyproject.toml`
  enthält deshalb nur Werkzeug-Konfiguration. Python ≥ 3.11 statt ≥ 3.12, weil
  die Aufgabe vorgeht; gelaufen auf 3.11.13, 3.12.11, 3.13.5 und 3.14.4.
- **python/testing (pytest, Marker, test intent, expected failure,
  test-history-Gate, pytest-timeout, mutmut):** nicht anwendbar, denn die
  Aufgabe schreibt `unittest` vor und ein One-Shot hat keinen
  Test-Commit-Ablauf. Ersatzweise lief einmalig eine **Handmutation**:
  21 gezielte Defekte in einer Kopie (Politik vertauscht, Prüfung entfernt,
  Prozesszone gelesen, `re.ASCII` entfernt …), alle 21 von der Suite gefangen.
  Ein Gate ist das nicht; die Messung gilt für diesen Stand.

### core/testing.md

| Gebot | Status | Umsetzung |
|---|---|---|
| 1 green question | angewandt | Für jede Prüfung gefragt: „Was macht den Test grün, ohne dass die Anforderung erfüllt ist?“ Gefundene Lücken wurden geschlossen: (a) ein Test, der nur „wirft nicht“ prüfte, prüft jetzt das Datum; (b) der Prozesszonen-Test hat eine Gegenprobe, dass der Zonenwechsel wirkt; (c) Verify ist in der Kette mit einer falschen Convert-Stufe belegt, nicht nur einzeln; (d) die Bereichsprüfung in Convert ist getrennt für Quellwert und instant getestet. Input channels: Eingabe mit und ohne Offset haben je Positiv- und Negativfälle. |
| 2 Akzeptanzkriterium ↔ Test | angewandt | Tabelle „Pflichtfälle → Tests“ im README. |
| 3 Rot aus dem richtigen Grund | angewandt | Jeder Negativtest prüft Klasse **und** Attribute (`field`, `value`, `check`, `offsets` …), nicht nur, dass etwas geworfen wurde. |
| 4, 5 test intent, expected failure | nicht anwendbar | Setzen den Test-Commit-Ablauf und das pytest-Plugin voraus. |
| 6 Typ und Wert | angewandt | Ausgaben werden als exakte Strings verglichen, Rückgabetypen prüft mypy strict. |
| 7 Langsames markieren | nicht anwendbar | Alle 61 Tests laufen in unter 0,1 s ohne Infrastruktur. |
| 8 git in Tests | nicht anwendbar | Kein Test startet git. |

### core/design.md, core/process.md

- **design Gebot 1/2 (Deletion-Test, kein pass-through):** angewandt, E8.
- **design Gebot 3 (Prior Art):** angewandt, `zoneinfo` aus der Plattform,
  RFC 3339/9557 als Notation; ein Eigenbau nur beim Parser (E2).
- **design Gebot 4 (Vertrauensgrenze):** angewandt; `ParseStage` ist die
  einzige Grenze, dahinter wird kein Rohtext mehr ausgelegt.
- **process Gebote 12/13 (Kommentare):** angewandt, Kommentare nur dort, wo
  sie eine falsche Änderung verhindern.
- **process Gebote 18/19 (Fehler verwerfen, breiter Fang):** angewandt, E14.
- **process Gebot 5 (keine Doku-Pfade im Code):** angewandt; Code und Tests
  nennen den Grund selbst, die Zuordnung zum Kanon steht nur in dieser Datei.
- **process Gebote 1–4, 6–11, 14–17, 20 (just, Commit-Gates, Git, CI,
  Deployment, Env, UI, Pflichtänderungen, gefährliche Aktionen, Threat-Model):**
  nicht anwendbar für ein Einzel-Skript ohne Repository-Workflow, Deployment
  und UI. Ein Commit war nicht beauftragt.

### Übrige Teile des Regelwerks

- **Non-Negotiable 1 (Tooling containerisiert):** Abweichung, deklariert. Die
  Aufgabe schreibt `python3` auf dem Host vor. Ruff (Binary) und mypy (uv-Cache,
  offline) liefen ebenfalls auf dem Host, nur als Entwicklungsprüfung.
- **Non-Negotiable 7 (Sprachregel):** angewandt, englische Identifier, deutsche
  Docstrings, Kommentare und Meldungen. Die Glossar-Begriffe sind als
  Identifier übernommen (`instant`, `wall_clock`, `calendar_date`,
  `time_of_day`); „timestamp“ allein wird vermieden.
- **methods/strategic-ddd.md:** nicht anwendbar, ein einziger, kleiner Kontext.
- **php/\*:** nicht anwendbar (Python).
