# DECISIONS — Zeitzonen-Pipeline

One-Shot-Run: alle Entscheidungen selbst getroffen und hier mit
Begründung festgehalten. Regelwerk: `~/Projekte/master-rules`
(Router `RULES.md`, Arme `core/` und `python/`).

## Architektur-Entscheidungen

**D1 — Flaches Einzel-Artefakt, kein uv/src-Layout/`[project]`.**
Der Prompt verlangt nur Standardbibliothek ohne pip, Artefakte in
diesem Ordner und die Einstiegspunkte `python3 demo.py` bzw.
`python3 -m unittest discover`. `python/stack` (uv als einziges
Werkzeug, src-Layout, pyproject als einzige Konfigquelle mit
`[project]`) gilt für Projekte; hier bleibt nur der Tool-Config-Anteil
der pyproject.toml (ruff/mypy). Begründung: Prompt schlägt
Arm-Default; ohne Abhängigkeiten gibt es für deptry und
import-linter nichts zu prüfen.

**D2 — `line-length = 100`.** Deutsche Erklär-Kommentare und -Docstrings
sind länger als 88 Zeichen. Muster: flumeline wählte 120 aus demselben
Grund; python/quality §Ruff verlangt die Begründung am Config-Eintrag
(steht dort).

**D3 — Stufen-Kette als explizit typisierte Verkettung.** Jede Stufe
ist eine eigene Klasse (`PipelineStage`-Basis mit `validate()` =
Eingabevertrag, `compute()` = Berechnung, `run()` = Template).
`TimestampPipeline.run` wendet die vier Stufen nacheinander an.
Ein generischer Stufen-Loop (`Sequence[PipelineStage[Any, Any]]`)
bräuchte `Any`-Casts ohne Gegenleistung — Deletion-Test nach
core/design Gebot 1/2 bestanden.

**D4 — Wertmodell: der Zeitstempel ist ein instant.** Zone A und Zone
B sind IANA-Namen, kein Offset (core/time: ein Offset ist keine Zone).
Eingabevertrag `TimestampRequest` = ISO-8601-String + Zone A + Zone B.
Ein Eingang OHNE Offset wird in Zone A gedeutet — ausdrücklich an der
Grenze entschieden, nicht als Parser-Voreinstellung (core/time Gebot 3);
ein Eingang mit Offset behält seinen Offset. Beide Zonen werden immer
geprüft (Fail-fast), auch wenn der Offset den Zeitpunkt bereits
eindeutigt. `ZoneName`, `ParsedTimestamp`, `ConvertedTimestamp` und
`RenderedTimestamp` sind frozen dataclasses: Konstruktoren werfen
(statt zu flicken), Prüf-Invarianten in `__post_init__`
(python/idioms Durchgang 3 Gebot 2); das Anheften der Zone an eine
naive wall-clock time (`replace`, nicht `astimezone`) passiert die
Parsen-Stufe — Normalisierung in der Fabrik, nicht im Konstruktor.

**D5 — DST-Politik an der Grenze entschieden (core/time Gebot 7).**
Überlap (wall-clock time tritt zweimal auf): fold=0, die frühere
(Sommerzeit-)Instanz. Lücke (wall-clock time existiert nicht):
vorwärts verschoben — die fold=0-Semantik von Python, hier getroffen
und dokumentiert statt geerbt. Beide Fälle sind Tests. Verworfen:
„mehrfache Instanz ablehnen" — die Pipeline ist ein Zeitstempel-Umrechner,
kein Terminplaner; PEP 20 „refuse the temptation to guess" wird durch
eine festgelegte, benannte Wahl erfüllt, nicht durch Ablehnung.

**D6 — Exceptions als einziges Fehlersignal** (python/idioms
Durchgang 4 Gebot 1): benannte Domänen-Exceptions mit Kontext als
Attribute (`field`, `zone`, `raw`, `value`, `expected_zone`,
`original`, `converted`), `PipelineError` als gemeinsame Basis;
Übersetzung mit `raise … from err`. Kein Result-/Either-Typ
(Durchgang 4: `returns`/`result`/`oxide` nicht im Kanon).

**D7 — Prüfung und Vergleich in UTC** (python/idioms Durchgang 7
Gebot 3): `ResultCheckStage` vergleicht Original und Ergebnis über
`astimezone(UTC)` — fold-Instanzen und Zonen-Grenzen tricksen nicht.
Zusätzlich prüft die Stufe, dass das Ergebnis die Zielzone trägt.

**D8 — Zwei Ausgabeschreibweisen je Grenze** (core/time Gebot 3):
maschinelle Form kanonisch UTC mit `Z` (RFC-3339), Menschen-Form mit
dem Offset der Zielzone und der Zone beim Namen. Kein Instant in zwei
Schreibweisen derselben Grenze.

**D9 — Keine Clock-Injektion.** Die Pipeline ermittelt nie „jetzt":
der Eingang bringt den Zeitwert herein (core/time Gebot 8 — Code, der
einen instant hält, bekommt ihn als Parameter). Eine injizierte Uhr
hätte ein Objekt vom Dienst abhängig gemacht, ohne es zu brauchen.

**D10 — `enum` unbenutzt.** Die Bibliotheksliste des Prompts
(`datetime`, `zoneinfo`, `dataclasses`, `enum`) ist zulassend, nicht
verpflichtend; im Domain-Modell ergab sich kein geschlossener
Wertevorrat, für den ein Enum der richtige Typ wäre.

## Nicht angewandte Regeln (Begründung)

- **core/time-storage** und **core/time Gebot 2** (instant-Spaltentyp):
  keine persistenten Daten (`Gilt-wenn: persistente Daten` fehlt).
- **python/stack**: uv/uv.lock/src-Layout/`[project]`/Pinning —
  Abhängigkeiten gibt es keine, das Artefakt ist flach (D1).
- **python/quality §deptry, §import-linter, pip-audit**: ein Modul,
  keine Dependencies; import-linters `Gilt-wenn: mehrpaketige
  Schichtung` fehlt.
- **python/testing pytest-Form** (importlib-Mode, testpaths,
  Intent-Marker, xfail, pytest-timeout, mutmut): der Prompt verordnet
  `python3 -m unittest discover`; die Bausteine sind pytest-Plugins
  ohne unittest-Gegenstück. Die test-Disziplin aus **core/testing**
  (Testnamen, rote/grüne Frage, Boundary-Tests) gilt und ist
  eingehalten. Mutation-Testing ist Opt-in und für dieses Kleinstmodul
  nicht aktiviert.
- **core/process §just/CI/Hook**: `run.sh` und `verify.sh` sind das
  fixierte Gerüst des Runs; der Artefakt-Ordner ist kein Git-Repo.
- **python/quality §ty**: ty ist auf dem Host nicht installiert; für
  ein Einzel-Skript genügt mypy strict als Pflicht-Gate. mypy läuft
  hier über `uvx mypy@2.4.1` (das Host-Binary ist ohne Modul defekt).
- **`gate:ruff:DTZ`-Ausnahme für Tests** bleibt wirksam, ist aber bei
  diesem Teststand leer (feste Vergleichswerte, kein `now()`-Aufruf);
  die Ausnahme steht mit Begründung im Config.

## Testabdeckung (Pflichtliste des Prompts)

| Pflichtfall | Tests |
|---|---|
| Leere Eingabe | `TestEmptyInput` (4) |
| Ungültige Zeitzone | `TestInvalidZone` (5) |
| DST-/Sommerzeit-Übergang | `TestDSTTransition` (4: Überlap-Falt-Politik, explizite Offsets, Lücke, Tag ohne Mitternacht) |
| Datumsüberlauf (Mitternacht) | `TestDateOverflow` (2: 30. Februar, Mitternachts-Grenzfall Tokio→Berlin) |
| zusätzlich | `TestNaiveInterpretation` (2), `TestEndToEnd` (2), `TestStageInvariants` (7) — gesamt 26 |