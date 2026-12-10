# Aufgabe: Zeitzonen-Pipeline als Schritt-Kette

Baue ein eigenständiges Python 3-Programm. Die Verarbeitung ist eine
**Folge von Funktionen** (Pipeline/Verkettung): jede Stufe ist eine eigene
Klasse bzw. Methode, die nacheinander aufgewendet wird.

**Thema:** Zeit berechnen und umformen über Zeitzonen. Ein Zeitstempel wird
in Zone A entgegengenommen, durch die Pipeline geführt — Eingabe validieren →
in die Zielzone umformen → Ergebnis prüfen → ausgeben — und in Zone B
ausgegeben.

## Verpflichtend

- **Schritt-Kette:** jede Pipeline-Stufe = eigene Klasse/Methode mit
  (a) Berechnung und (b) Validierung ihrer Eingabe.
- **Validatoren** für jede Stufe; Fehler werden sichtbar (typisierte
  Exception / Result-Typ), kein stilles Schlucken.
- **Gute Qualität:** starke Typen, klar benannt, testbar, keine God-Klasse.
- **Tests** decken mindestens ab: ungültige Zeitzone, DST-/Sommerzeit-
  Übergang, Datumsüberlauf (Mitternacht), leere Eingabe.
- **One-Shot:** keine Rückfragen — Entscheidungen selbst treffen und in
  `DECISIONS.md` festhalten (Entscheidung + Begründung).
- Artefakte bleiben in diesem Ordner. Bereits vorhanden: `PROMPT.md`
  (diese Aufgabe), `run.sh`, `verify.sh` — Artefakte daneben ablegen,
  nicht darin.
- Einstiegspunkte in `README.md` dieses Ordners dokumentieren:
  Demo: `python3 demo.py` · Tests: `python3 -m unittest discover`

## Sprachvorgabe

Python ≥ 3.11, nur Standardbibliothek (`datetime`, `zoneinfo`, `dataclasses`, `enum`) — kein pip, keine Abhängigkeiten. Demo-Datei `demo.py`, Tests als `test_*.py` im Ordner (lauffähig mit `python3 -m unittest discover`).

## Regelwerk

**Verbindlich:** Lies `~/Projekte/master-rules/RULES.md` (Router) und wende den `python/`-Arm (`python/*.md`) sowie `core/*.md` an, soweit sie für ein Einzel-Skript ohne Framework Sinn ergeben — besonders `core/time.md` und `core/time-storage.md`, da das Thema Zeitzonen ist. Nicht Anwendbares in `DECISIONS.md` kurz begründen.
