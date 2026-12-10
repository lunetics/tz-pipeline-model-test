# AGENTS.md

Guide für Coding-Agenten, die in diesem Repo arbeiten.

## Was das ist

Ein kontrollierter Vergleich: **5 Modelle × 2 Sprachen (php/python) × 2
Regel-Facetten (rules/no-rules) = 20 One-Shot-Runs** zum selben Task — einer
Zeitzonen-Pipeline als Schritt-Kette. Jede Facette
(`<modell>-<sprache>-<rules|no-rules>/`) ist ein eigener Run mit eigenem
Prompt (`PROMPT.md`), Runner (`run.sh`), Verifier (`verify.sh`) und den
Artefakten des Modells. `compare.md` trägt die Metriken und die
qualitative Bewertung.

## Facette neu abspielen

```bash
cd <facetten-ordner>
bash run.sh        # exakter Model-Aufruf dieses Runs (Prompt per stdin)
bash verify.sh     # Lint + Demo + Tests, selbständig (cd "$(dirname "$0")")
```

Voraussetzungen:

- **rules-Facetten** brauchen master-rules unter `$HOME/Projekte/master-rules`
  (claude/codex/omp bekommen es per `--add-dir` übergeben).
- **codex-Runs** brauchen `.codex-home/auth.json` + `.codex-home/config.toml`
  (Symlinks nach `~/.codex/`, nicht getrackt).
- claude- und codex-Runs bekommen den Prompt per **stdin** — `--add-dir` ist
  variadic und frisst nachgestellte Argumente.

## Repo-weit

```bash
bash bin/scaffold.sh   # PROMPT.md/run.sh/verify.sh aller Facetten neu erzeugen (idempotent)
bash bin/metrics.sh    # Pro-Facette-Metriken für compare.md
```

## Konventionen

- Facetten-Artefakte sind **Daten**: Model-Ausgaben nicht im Platz „reparieren"
  — sie sind die Messung.
- Ein Commit pro Facette nach dem Lauf; Repo-Weites in eigenen Commits.
- `run.log`/`verify.log` sind Run-Protokolle (Evidenz) und bleiben getrackt.