# Comparison: 5 models × 2 languages × 2 rule facets

Controlled one-shot comparison of the same task — a time-zone pipeline as
a step chain ([TASK.md](TASK.md)). Setup and reproduction:
[README.md](README.md) and [AGENTS.md](AGENTS.md). This document carries
the metrics and the assessment.

As of: 2026-12-10 · all 20 runs verified (lint + demo + tests,
VERIFY_RC=0 across the board).

## Models

| Model | Runner | Pin | Note |
|---|---|---|---|
| claude-opus-5-5 | `claude -p --safe-mode` | claude-opus-5-5[1m] | |
| claude-sonnet-5-5 | `claude -p --safe-mode` | claude-sonnet-5-5[1m] | |
| codex-gpt-6.2-sol | `codex exec` | gpt-6.2-sol | |
| codex-gpt-6.1-terra | `codex exec` | gpt-6.1-terra | |
| omp-qwen-3-32b | `omp -p` | qwen3-32b (vllm-host) | "qwen 4" was not in the catalogue — substitution |

## Metrics

`bash bin/metrics.sh` produces the table. Test cases = runtime counts
from `verify.log` (covers data-driven registration and nested
harnesses). `Ruleset ref` = artifact files (excluding `PROMPT.md`) with
a master-rules reference.

| Facet | Files | LOC | Test LOC | Test cases | Verify | Ruleset ref |
|---|---|---|---|---|---|---|
| claude-opus-5-5-php-no-rules | 39 | 2053 | 731 | 82 | 0 | 0 |
| claude-opus-5-5-php-rules | 67 | 3699 | 1843 | 87 | 0 | 1 |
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
| omp-qwen-3-32b-php-no-rules | 25 | 1787 | 632 | 48 | 0 | 0 |
| omp-qwen-3-32b-php-rules | 15 | 744 | 212 | 12 | 0 | 2 |
| omp-qwen-3-32b-python-no-rules | 3 | 827 | 343 | 40 | 0 | 0 |
| omp-qwen-3-32b-python-rules | 3 | 690 | 266 | 26 | 0 | 2 |

## Required cases

All 20 facets cover the four required cases: invalid zone, DST
transition, midnight/date overflow, empty input. Test names vary by
language (German under claude/qwen, English under codex —
`test_unknown_zone`, `test_spring_transition`, `test_date_rollover`).

## Effect of the rules

### Traces in decisions and code

- **10/10 rules facets** cite master-rules in `DECISIONS.md` —
  4× with canon state + commit hash (`8607e0a`); qwen even checks
  identifiers against the canon ("`returns`/`result`/`oxide` not in the
  canon"). **0/10 no-rules facets** carry a ruleset trace — the
  separation holds.
- Rules facets work with rule citations (core/time rules 3/7/8,
  php/idioms 27, python/idioms pass 4 …), carry applicability analyses
  ("Not applied — with rationale") and document tooling deviations
  (no Composer/PHPUnit/PHPStan — the task requires an in-house build).
- Depth ranking (php-rules): sonnet (rule citations + per-rule n/a
  table) ≈ qwen (canon checks + config rationales) ≈ sol (applicability
  section + red-run log) > terra (explicit lite-profile cut).

### Measurable changes

- **Structure**: rules grows under claude/codex — opus-php 39→67
  files (full domain layers: stages, value objects, domain enums like
  `GapPolicy`/`OverlapPolicy`, typed exceptions), sonnet-php
  10→30, sol-php 3→6. terra stays at 3.
- **Reversal under qwen**: php 25→15 files, 1787→744 LOC, 48→12 tests.
  The ruleset's lite profile gave qwen a scaling principle
  ("without Application/Infrastructure/UserInterface layers") —
  no-rules inflated instead.
- **Tests**: rules ≥ no-rules under claude/codex (sonnet-php 25→60,
  sol-php 11→16, opus-php 82→87). qwen-php gets smaller but delivers an
  explicit required-cases table (required case → test class).

### What rules do not change

The core semantics converge independently of the rules: every facet
decides DST gap/overlap explicitly instead of guessing, uses typed
exceptions instead of result types, validates per stage, computes over
UTC and makes the day shift visible in the result. Task shape and model
training carry that; the rules sharpen rationale and structure but do
not replace model quality.

### DST policy (deliberate diversification)

| Policy | Facets |
|---|---|
| Reject (gap + overlap → error) | sonnet ×4, terra ×4, sol ×4, opus-php-rules, opus-python (RAISE default) |
| Configurable policy, default reject | opus-php-nr (Reject + Earlier/Later, choice in the report), opus-python-nr (RAISE/EARLIER/LATER + SHIFT_FORWARD, RFC 5545) |
| Resolve and report | omp-php-nr |
| Named choice (earlier instance + forward) | omp-php-rules, omp-python-rules, omp-python-nr (fold=0) |

## Model character

**claude-opus-5-5** — hardest-working builder: 22–67 files, 82–119
tests, `DECISIONS.md` with 21–26 numbered decisions including rejected
alternatives. Own algorithms instead of platform presets
(`LocalTimeResolver` with a `getTransitions` window; Lord Howe and
Samoa 2011 cases). Rules maximize the structure (67 files) — the line
to over-structuring is crossed. Slowest runner.

**claude-sonnet-5-5** — balanced: compact in no-rules (3–10 files),
clean structure in rules (30 php files, 60 tests), deepest rule
citations + per-rule n/a table. In-house `WallClockResolver` with
rationale (core/design rule 3: use the platform, deliver the domain
policy yourself).

**codex-gpt-6.2-sol** — densest: 404 LOC php-no-rules in 3 files,
11–18 tests, red-run log in the DECISIONS ("The red run with a neutral
stub failed on all 16 tests"). Rules lead to 6 files plus an
applicability analysis. Efficiency winner per LOC.

**codex-gpt-6.1-terra** — minimalist: 159–214 LOC, 3 files in both
facets, 7–11 tests, compact harness. Rules deliver +30 LOC, canon state
+ commit hash and an explicit lite-profile cut with a rationale per
excluded rule group.

**omp-qwen-3-32b** — most variable: php-no-rules inflates (25 files,
1787 LOC, 48 tests with 41 DST cases), php-rules becomes compact
(15/744/12) — the rules' lite profile gave a scaling principle.
python solid (827/690 LOC, 40/26 tests). Canon name checks and config
rationales (`line-length = 100` per python/quality §Ruff) evidence
real ruleset fidelity.

## Process notes

- **earlyoom** killed runner chains during the 20-run peak load
  (free < 10 % of 125 GiB); herdr-core brought the terminals back. Two
  opus-no-rules runs (php/python) were completed manually: model output
  complete (final message in `run.log`), verify + marker added
  afterwards (`MODEL_EXIT=0` noted).
- 4 claude-rules facets ran once more (prompt-per-stdin fix after a
  variadic `--add-dir` bug in the first runner).
- Test cases are runtime counts; harness granularity differs
  (data-driven registration counts as one site but delivers n cases).
- **1 sample per cell** — no repetitions; spread between identical runs
  is not measured.
- **Comment + doc translation pass (2026-12-10):** the models had
  chosen German comments + docs (opus D11 "Messages in German, codes in
  English"; sonnet: English identifiers, German documentation); this
  pass translates comments + docs to English — string literals
  (exception texts, test names, demo output) remain German as a
  documented model decision; `run.log`/`final-message.md` remain German
  run records.

## Reproduction

```bash
bash <facet>/run.sh      # re-run a single facet (prompt via stdin)
bash <facet>/verify.sh   # check lint + demo + tests
bash bin/metrics.sh      # this table
```