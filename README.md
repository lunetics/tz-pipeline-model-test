# tz-pipeline-model-test — Modell-Vergleich: Zeitzonen-Pipeline

Kontrollierter Vergleich: **5 Modelle × 2 Sprachen × 2 Regel-Facetten = 20
One-Shot-Runs**. Identischer Task (`TASK.md`), jeder Run in einem eigenen
herdr-Pane, frischer Kontext, ohne globale CLAUDE.md/AGENTS.md, maximal
parallel, git-versioniert.

| Modell | Runner | Modell-Pin |
|---|---|---|
| OMP | `omp -p` | `qwen3-32b` (vllm-host) |
| Claude | `claude -p --safe-mode` | `opus` → claude-opus-5-5[1m] · `sonnet` → claude-sonnet-5-5[1m] |
| Codex | `codex exec` | `gpt-6.2-sol` · `gpt-6.1-terra` |

## Task

Zeitzonen-Pipeline als Schritt-Kette („Folge von Funktionen"): jede
Verarbeitungsstufe ist eine eigene Klasse/Methode mit **Berechnung +
Validierung**; gut quality; mit Tests (u.a. ungültige Zone, DST-Übergang,
Mitternachts-Überlauf, leere Eingabe). Volltext: `TASK.md`.

## Facetten

`<model>-<sprache>-<rules|no-rules>/` — 20 Ordner, je mit:

- `PROMPT.md` — gerenderter Prompt (TASK.md + Sprach-/Facetten-Block)
- `run.sh` — exakter Model-Aufruf (reproduzierbar: `bash run.sh`)
- `verify.sh` — Lint + Demo + Tests, isoliert im Ordner
- `run.log`, `verify.log`, `.run-done` — Protokollierung des Runs
- Artefakte + `DECISIONS.md` + `README.md` — vom Modell erzeugt

**rules** — Modell liest `~/Projekte/master-rules/RULES.md` (Router) und
wendet den php/- bzw. python/-Arm + `core/` an (per `--add-dir` zugänglich);
besonders `core/time.md` + `core/time-storage.md` (Zeitzonen-Thema).
**no-rules** — `master-rules/**` darf nicht gelesen/angewendet werden.

## Clean Context

- **claude:** `--safe-mode` — keine CLAUDE.md (auch nicht die globale),
  keine Skills/Plugins/Hooks/MCP; Auth, Modell, Tools bleiben.
- **codex:** eigenes `CODEX_HOME=.codex-home` (Repo-Root) — kein
  `~/.codex/AGENTS.md`; `auth.json` + `config.toml` per Symlink.
- **omp:** lädt weder globale CLAUDE.md noch AGENTS.md (geprüft via
  `omp render-system`).

## Ausführen

```bash
bash <facet>/run.sh      # Einzel-Run nachholen/reproduzieren
bash <facet>/verify.sh   # Lint + Demo + Tests prüfen
bash bin/scaffold.sh     # alle PROMPT.md/run.sh/verify.sh neu generieren (idempotent)
```

Runs starteten parallel via herdr-core: `hc run --bg --name <facet> 'bash run.sh'`.

## Vergleich

[compare.md](compare.md) — Metriken und Bewertung über alle 20 Runs.

## Lizenz

MIT — siehe [LICENSE](LICENSE).