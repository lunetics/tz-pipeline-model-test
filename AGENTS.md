# AGENTS.md

Guide for coding agents working in this repo.

## What this is

A controlled comparison: **5 models × 2 languages (php/python) × 2
rule facets (rules/no-rules) = 20 one-shot runs** of the same task — a
time-zone pipeline as a step chain. Each facet
(`<model>-<language>-<rules|no-rules>/`) is its own run with its own
prompt (`PROMPT.md`), runner (`run.sh`), verifier (`verify.sh`) and the
model's artifacts. `compare.md` carries the metrics and the
qualitative assessment.

## Replaying a facet

```bash
cd <facet folder>
bash run.sh        # exact model invocation of this run (prompt via stdin)
bash verify.sh     # lint + demo + tests, standalone (cd "$(dirname "$0")")
```

Prerequisites:

- **rules facets** need master-rules under `$HOME/Projekte/master-rules`
  (claude/codex/omp receive it via `--add-dir`).
- **codex runs** need `.codex-home/auth.json` + `.codex-home/config.toml`
  (symlinks to `~/.codex/`, not tracked).
- claude and codex runs receive the prompt via **stdin** — `--add-dir` is
  variadic and eats trailing arguments.

## Repo-wide

```bash
bash bin/scaffold.sh   # regenerate PROMPT.md/run.sh/verify.sh of all facets (idempotent)
bash bin/metrics.sh    # per-facet metrics for compare.md
```

## Conventions

- Facet artifacts are **data**: do not "repair" model output in place
  — it is the measurement.
- One commit per facet after the run; repo-wide changes in their own commits.
- `run.log`/`verify.log` are run logs (evidence) and stay tracked.