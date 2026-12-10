# Zeitzonen-Pipeline (Schritt-Kette)

Eigenständiges Python-3-Programm: Ein Zeitstempel wird in Zone A
entgegengenommen, durchläuft die Pipeline — **Eingabe validieren → in
die Zielzone umformen → Ergebnis prüfen → ausgeben** — und wird in
Zone B ausgegeben. Jede Pipeline-Stufe ist eine eigene Klasse mit
(a) Validierung ihrer Eingabe und (b) Berechnung; Fehler werden als
typisierte Domänen-Exceptions sichtbar, nie still geschluckt.

## Einstiegspunkte

| Was | Befehl |
|---|---|
| Demo | `python3 demo.py` |
| Tests | `python3 -m unittest discover` |
| Kompletter Verify-Lauf (Compile + Demo + Tests) | `bash verify.sh` |
| Statische Gates (Config in `pyproject.toml`) | `ruff check .` · `ruff format --check .` · `mypy .` |

`mypy` ist auf diesem Host nur über `uvx mypy .` erreichbar; die
übrigen Befehle laufen direkt.

## Aufbau

- `timezone_pipeline.py` — Value-Types (`TimestampRequest`, `ZoneName`,
  `ParsedTimestamp`, `ConvertedTimestamp`, `RenderedTimestamp`),
  Domänen-Fehler, die vier Stufen (`TimestampParserStage`,
  `ZoneConversionStage`, `ResultCheckStage`, `OutputRenderStage`) und
  die Verkettung `TimestampPipeline`.
- `test_timezone_pipeline.py` — 26 Tests: leere Eingabe, ungültige
  Zeitzone, DST-Überlap und -Lücke (inkl. Tag ohne Mitternacht),
  Datumsüberlauf/Mitternacht, Naivitäts-Politik an der Grenze,
  Stufen-Invarianten.
- `demo.py` — Demo des Happy Path und der sichtbaren Fehler.
- `pyproject.toml` — nur Tool-Configs für ruff/mypy (kein Paket-Metadatum,
  Begründung in `DECISIONS.md` D1).
- `DECISIONS.md` — Entscheidungen mit Begründung, inkl. der nicht
  angewandten Regeln.

## Voraussetzungen

Python ≥ 3.11, nur Standardbibliothek (`datetime`, `zoneinfo`,
`dataclasses`) — kein pip, keine Abhängigkeiten.

## Regelwerk

Angewandt aus `~/Projekte/master-rules`: `core/time` (Wert-Arten,
Zonen ausdrücklich, DST-Politik), `core/design` (Vertrauensgrenze,
Deletion-Test), `core/testing` (Test-Disziplin), `python/idioms`
(Durchgänge 1, 3, 4, 6, 7), `python/quality` (Ruff-Positivliste, mypy
strict). Nicht Angewandtes und warum: `DECISIONS.md`.