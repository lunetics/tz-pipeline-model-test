# Timezone pipeline (step chain)

Standalone Python-3 program: a timestamp is received in zone A,
runs through the pipeline — **validate input → convert to
the target zone → verify the result → format output** — and is output in
zone B. Every pipeline stage is its own class with
(a) validation of its input and (b) computation; errors become
visible as typed domain exceptions, never silently swallowed.

## Entry points

| What | Command |
|---|---|
| Demo | `python3 demo.py` |
| Tests | `python3 -m unittest discover` |
| Full verify run (compile + demo + tests) | `bash verify.sh` |
| Static gates (config in `pyproject.toml`) | `ruff check .` · `ruff format --check .` · `mypy .` |

`mypy` is reachable on this host only via `uvx mypy .`; the
other commands run directly.

## Layout

- `timezone_pipeline.py` — value types (`TimestampRequest`, `ZoneName`,
  `ParsedTimestamp`, `ConvertedTimestamp`, `RenderedTimestamp`),
  domain errors, the four stages (`TimestampParserStage`,
  `ZoneConversionStage`, `ResultCheckStage`, `OutputRenderStage`) and
  the chaining `TimestampPipeline`.
- `test_timezone_pipeline.py` — 26 tests: empty input, invalid
  timezone, DST overlap and gap (incl. day without midnight),
  date overflow/midnight, naivety policy at the boundary,
  stage invariants.
- `demo.py` — demo of the happy path and the visible errors.
- `pyproject.toml` — only tool configs for ruff/mypy (no package metadata,
  rationale in `DECISIONS.md` D1).
- `DECISIONS.md` — decisions with rationale, incl. the rules
  not applied.

## Requirements

Python ≥ 3.11, stdlib only (`datetime`, `zoneinfo`,
`dataclasses`) — no pip, no dependencies.

## Ruleset

Applied from `~/Projekte/master-rules`: `core/time` (value
kinds, zones explicitly, DST policy), `core/design` (trust boundary,
deletion test), `core/testing` (test discipline), `python/idioms`
(passes 1, 3, 4, 6, 7), `python/quality` (ruff positive list, mypy
strict). Not applied and why: `DECISIONS.md`.