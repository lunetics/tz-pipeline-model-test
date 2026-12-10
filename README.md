# tz-pipeline-model-test — Model comparison: time-zone pipeline

Controlled comparison: **5 models × 2 languages × 2 rule facets = 20
one-shot runs**. Identical task (`TASK.md`), each run in its own
herdr pane, fresh context, without global CLAUDE.md/AGENTS.md, maximally
parallel, under git version control.

| Model | Runner | Model pin |
|---|---|---|
| OMP | `omp -p` | `qwen3-32b` (vllm-host) |
| Claude | `claude -p --safe-mode` | `opus` → claude-opus-5-5[1m] · `sonnet` → claude-sonnet-5-5[1m] |
| Codex | `codex exec` | `gpt-6.2-sol` · `gpt-6.1-terra` |

## Task

Time-zone pipeline as a step chain ("chain of functions"): every
processing stage is its own class/method with **computation +
validation**; good quality; with tests (incl. invalid zone, DST
transition, midnight overflow, empty input). Full text: `TASK.md`.

## Facets

`<model>-<language>-<rules|no-rules>/` — 20 folders, each with:

- `PROMPT.md` — rendered prompt (TASK.md + language/facet block)
- `run.sh` — exact model invocation (reproducible: `bash run.sh`)
- `verify.sh` — lint + demo + tests, isolated in the folder
- `run.log`, `verify.log`, `.run-done` — record of the run
- artifacts + `DECISIONS.md` + `README.md` — produced by the model

**rules** — the model reads `~/Projekte/master-rules/RULES.md` (router)
and applies the php/ or python/ arm + `core/` (accessible via
`--add-dir`); especially `core/time.md` + `core/time-storage.md`
(the time-zone topic).
**no-rules** — `master-rules/**` may not be read or applied.

## Clean Context

- **claude:** `--safe-mode` — no CLAUDE.md (not even the global one),
  no skills/plugins/hooks/MCP; auth, model and tools stay.
- **codex:** own `CODEX_HOME=.codex-home` (repo root) — no
  `~/.codex/AGENTS.md`; `auth.json` + `config.toml` via symlink.
- **omp:** loads neither the global CLAUDE.md nor AGENTS.md (checked via
  `omp render-system`).

## Running

```bash
bash <facet>/run.sh      # re-run/reproduce a single run
bash <facet>/verify.sh   # check lint + demo + tests
bash bin/scaffold.sh     # regenerate all PROMPT.md/run.sh/verify.sh (idempotent)
```

Runs started in parallel via herdr-core: `hc run --bg --name <facet> 'bash run.sh'`.

## Comparison

[compare.md](compare.md) — metrics and assessment across all 20 runs.

## License

MIT — see [LICENSE](LICENSE).