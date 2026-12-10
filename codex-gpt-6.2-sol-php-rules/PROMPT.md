# Aufgabe: Zeitzonen-Pipeline als Schritt-Kette

Baue ein eigenständiges PHP-Programm. Die Verarbeitung ist eine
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
  Demo: `php demo.php` · Tests: `php tests.php`

## Sprachvorgabe

PHP ≥ 8.3 mit `strict_types=1`, keine Abhängigkeiten, kein Composer, kein Framework — nur die PHP-Standardbibliothek (`DateTimeImmutable`, `DateTimeZone`, `DateInterval`). Demo-Datei `demo.php`, Test-Datei `tests.php` (eigenes Mini-Test-Harness, lauffähig mit `php` allein).

## Regelwerk

**Verbindlich:** Lies `~/Projekte/master-rules/RULES.md` (Router) und wende den `php/`-Arm (`php/*.md`) sowie `core/*.md` an, soweit sie für ein Einzel-Skript ohne Framework Sinn ergeben — besonders `core/time.md` und `core/time-storage.md`, da das Thema Zeitzonen ist. Nicht Anwendbares in `DECISIONS.md` kurz begründen.
