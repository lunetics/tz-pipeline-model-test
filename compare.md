# Vergleich: 5 Modelle × 2 Sprachen × 2 Regel-Facetten

Kontrollierter One-Shot-Vergleich zum selben Task — Zeitzonen-Pipeline als
Schritt-Kette ([TASK.md](TASK.md)). Setup und Reproduktion:
[README.md](README.md) und [AGENTS.md](AGENTS.md). Dieses Dokument trägt
die Metriken und die Bewertung.

Stand: 2026-12-10 · alle 20 Runs verifiziert (Lint + Demo + Tests,
VERIFY_RC=0 ausnahmslos).

## Modelle

| Modell | Runner | Pin | Anmerkung |
|---|---|---|---|
| claude-opus-5-5 | `claude -p --safe-mode` | claude-opus-5-5[1m] | |
| claude-sonnet-5-5 | `claude -p --safe-mode` | claude-sonnet-5-5[1m] | |
| codex-gpt-6.2-sol | `codex exec` | gpt-6.2-sol | |
| codex-gpt-6.1-terra | `codex exec` | gpt-6.1-terra | |
| omp-qwen-3-32b | `omp -p` | qwen3-32b (vllm-host) | „qwen 4" war nicht im Katalog — Substitution |

## Metriken

`bash bin/metrics.sh` erzeugt die Tabelle. Testfälle = Laufzeit-Zahl aus
`verify.log` (deckt data-driven Registrierung und verschachtelte Harnesses).
`Regel-Ref` = Artefakt-Dateien (ohne `PROMPT.md`) mit master-rules-Bezug.

| Facette | Dateien | LOC | Test-LOC | Testfälle | Verify | Regel-Ref |
|---|---|---|---|---|---|---|
| claude-opus-5-5-php-no-rules | 39 | 2051 | 731 | 82 | 0 | 0 |
| claude-opus-5-5-php-rules | 67 | 3697 | 1843 | 87 | 0 | 1 |
| claude-opus-5-5-python-no-rules | 22 | 2536 | 1302 | 119 | 0 | 0 |
| claude-opus-5-5-python-rules | 18 | 1852 | 878 | 61 | 0 | 1 |
| claude-sonnet-5-5-php-no-rules | 10 | 478 | 90 | 25 | 0 | 0 |
| claude-sonnet-5-5-php-rules | 30 | 1064 | 333 | 60 | 0 | 1 |
| claude-sonnet-5-5-python-no-rules | 3 | 320 | 108 | 18 | 0 | 0 |
| claude-sonnet-5-5-python-rules | 7 | 732 | 258 | 36 | 0 | 1 |
| codex-gpt-6.1-terra-php-no-rules | 3 | 159 | 42 | 11 | 0 | 0 |
| codex-gpt-6.1-terra-php-rules | 3 | 189 | 81 | 10 | 0 | 1 |
| codex-gpt-6.1-terra-python-no-rules | 3 | 214 | 61 | 8 | 0 | 0 |
| codex-gpt-6.1-terra-python-rules | 3 | 202 | 54 | 7 | 0 | 1 |
| codex-gpt-6.2-sol-php-no-rules | 3 | 404 | 178 | 11 | 0 | 0 |
| codex-gpt-6.2-sol-php-rules | 6 | 307 | 106 | 16 | 0 | 1 |
| codex-gpt-6.2-sol-python-no-rules | 3 | 308 | 123 | 15 | 0 | 0 |
| codex-gpt-6.2-sol-python-rules | 3 | 463 | 209 | 18 | 0 | 2 |
| omp-qwen-3-32b-php-no-rules | 25 | 1789 | 632 | 48 | 0 | 0 |
| omp-qwen-3-32b-php-rules | 15 | 744 | 212 | 12 | 0 | 2 |
| omp-qwen-3-32b-python-no-rules | 3 | 827 | 343 | 40 | 0 | 0 |
| omp-qwen-3-32b-python-rules | 3 | 690 | 266 | 26 | 0 | 2 |

## Pflicht-Szenarien

Alle 20 Facetten decken die vier Pflichtfälle ab: ungültige Zone,
DST-Übergang, Mitternachts-/Datumsüberlauf, leere Eingabe. Die
Test-Namen variieren sprachlich (deutsch bei claude/qwen, englisch bei
codex — `test_unknown_zone`, `test_spring_transition`,
`test_date_rollover`).

## Regel-Effekt

### Spuren in Entscheidungen und Code

- **10/10 rules-Facetten** zitieren master-rules in `DECISIONS.md` —
  4× mit Kanon-Stand + Commit-Hash (`8607e0a`); qwen prüft sogar
  Bezeichner gegen den Kanon („`returns`/`result`/`oxide` nicht im
  Kanon"). **0/10 no-rules-Facetten** haben eine Regelwerk-Spur —
  die Trenzung hält.
- Rules-Facetten arbeiten mit Gebot-Zitaten (core/time Gebot 3/7/8,
  php/idioms 27, python/idioms Durchgang 4 …), führen
  Anwendbarkeits-Analysen („Nicht angewandt — mit Begründung") und
  dokumentieren Tooling-Abweichungen (kein Composer/PHPUnit/PHPStan —
  die Aufgabe verlangt Eigenbau).
- Tiefe-Ranking (php-rules): sonnet (Gebot-Zitate + Per-Regel-n-a-Tabelle)
  ≈ qwen (Kanon-Checks + Config-Begründungen) ≈ sol (Anwendbarkeits-
  Abschnitt + Rotlauf-Protokoll) > terra (expliziter Lite-Zuschnitt).

### Messbare Veränderungen

- **Struktur**: rules vergrößert bei claude/codex — opus-php 39→67
  Dateien (volle Domain-Schichten: Stages, Value Objects, Domain-Enums
  wie `GapPolicy`/`OverlapPolicy`, typisierte Exceptions), sonnet-php
  10→30, sol-php 3→6. terra bleibt bei 3.
- **Umkehrung bei qwen**: php 25→15 Dateien, 1789→744 LOC, 48→12 Tests.
  Das Lite-Profil des Regelwerks gab qwen ein Skalierungsprinzip
  („ohne Application/Infrastructure/UserInterface-Schichten") —
  no-rules blähte dagegen auf.
- **Tests**: rules ≥ no-rules bei claude/codex (sonnet-php 25→60,
  sol-php 11→16, opus-php 82→87). qwen-php wird kleiner, liefert aber
  eine explizite Pflichtliste-Tabelle (Pflichtfall → Testklasse).

### Was Rules nicht verändern

Die Kernsemantik konvergiert unabhängig von den Rules: jede Facette
entscheidet DST-Lücke/Überlappung ausdrücklich statt zu raten, nutzt
typisierte Exceptions statt Result-Typen, validiert pro Stufe, rechnet
über UTC und macht die Tagesverschiebung im Ergebnis sichtbar.
Task-Form und Modell-Training tragen das; die Rules schärfen
Begründung und Struktur, ersetzen aber keine Modellqualität.

### DST-Politik (bewusste Diversifizierung)

| Politik | Facetten |
|---|---|
| Ablehnen (Lücke + Überlappung → Fehler) | sonnet ×4, terra ×4, sol ×4, opus-php-rules, opus-python (RAISE-Default) |
| Konfigurierbare Policy, Default reject | opus-php-nr (Reject + Earlier/Later, Wahl im Report), opus-python-nr (RAISE/EARLIER/LATER + SHIFT_FORWARD, RFC 5545) |
| Auflösen und melden | omp-php-nr |
| Benannte Wahl (frühere Instanz + vorwärts) | omp-php-rules, omp-python-rules, omp-python-nr (fold=0) |

## Modell-Charakter

**claude-opus-5-5** — fleißigster Builder: 22–67 Dateien, 82–119 Tests,
`DECISIONS.md` mit 21–26 nummerierten Entscheidungen inklusive verworfener
Alternativen. Eigene Algorithmen statt Plattform-Voreinstellungen
(`LocalTimeResolver` mit `getTransitions`-Fenster; Lord-Howe- und
Samoa-2011-Fälle). Rules maximieren die Struktur (67 Dateien) — die
Grenze zur Überstrukturierung ist überschritten. Langsamster Runner.

**claude-sonnet-5-5** — ausgewogen: kompakt in no-rules (3–10 Dateien),
saubere Struktur in rules (30 Dateien php, 60 Tests), tiefste Gebot-Zitate
+ Per-Regel-n-a-Tabelle. Eigenbau `WallClockResolver` mit Begründung
(core/design Gebot 3: Plattform benutzen, Fachpolitik selbst liefern).

**codex-gpt-6.2-sol** — dichtest: 404 LOC php-no-rules in 3 Dateien,
11–18 Tests, Rotlauf-Protokoll im DECISIONS („Der Rotlauf mit neutralem
Stub scheiterte bei allen 16 Tests"). Rules führen zu 6 Dateien plus
Anwendbarkeits-Analyse. Effizienz-Sieger pro LOC.

**codex-gpt-6.1-terra** — minimalistisch: 159–214 LOC, 3 Dateien in
beiden Facetten, 7–11 Tests, kompaktes Harness. Rules liefern +30 LOC,
Kanon-Stand + Commit-Hash und einen expliziten Lite-Zuschnitt mit
Begründung je ausgeschlossener Regelgruppe.

**omp-qwen-3-32b** — variabelster: php-no-rules bläht auf (25 Dateien,
1789 LOC, 48 Tests mit 41 DST-Fällen), php-rules wird kompakt
(15/744/12) — das Lite-Profil der Rules gab ein Skalierungsprinzip.
python solide (827/690 LOC, 40/26 Tests). Kanon-Name-Checks und
Config-Begründungen (`line-length = 100` nach python/quality §Ruff)
belegen echte Regeltreue.

## Prozess-Notizen

- **earlyoom** killte Runner-Ketten in der 20er-Peak-Last (free < 10 %
  von 125 GiB); herdr-core belebte Terminals wieder. Zwei
  opus-no-rules-Runs (php/python) wurden manuell abgeschlossen:
  Model-Output vollständig (finale Message in `run.log`), danach
  verify + Marker nachgetragen (`MODEL_EXIT=0` vermerkt).
- 4 claude-rules-Facetten liefen einmal neu (Prompt-per-stdin-Fix nach
  variadic-`--add-dir`-Bug im ersten Runner).
- Testfälle sind Laufzeit-Zahlen; die Harness-Granularität
  unterscheidet sich (data-driven Registrierung zählt eine Stelle,
  liefert aber n Fälle).
- **1 Sample pro Zelle** — keine Wiederholungen; Streuung zwischen
  identischen Runs ist nicht gemessen.

## Reproduktion

```bash
bash <facet>/run.sh      # Einzel-Run nachholen (Prompt per stdin)
bash <facet>/verify.sh   # Lint + Demo + Tests prüfen
bash bin/metrics.sh      # diese Tabelle
```