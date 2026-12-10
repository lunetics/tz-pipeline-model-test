# DECISIONS — Timezone pipeline

One-shot run: every decision made independently and recorded here with
rationale. Ruleset: `~/Projekte/master-rules`
(router `RULES.md`, arms `core/` and `python/`).

## Architecture decisions

**D1 — Flat single artifact, no uv/src layout/`[project]`.**
The prompt requires only stdlib without pip, artifacts in
this folder and the entry points `python3 demo.py` resp.
`python3 -m unittest discover`. `python/stack` (uv as the single
tool, src layout, pyproject as the only config source with
`[project]`) applies to projects; here only the tool-config part
of the pyproject.toml remains (ruff/mypy). Rationale: prompt
beats arm default; without dependencies there is nothing for deptry and
import-linter to check.

**D2 — `line-length = 100`.** German explanatory comments and docstrings
are longer than 88 characters. Pattern: flumeline chose 120 for the
same reason; python/quality §Ruff demands the rationale at the config
entry (it is there).

**D3 — Stage chain as an explicitly typed chaining.** Every stage
is its own class (`PipelineStage` base with `validate()` =
input contract, `compute()` = computation, `run()` = template).
`TimestampPipeline.run` applies the four stages one after another.
A generic stage loop (`Sequence[PipelineStage[Any, Any]]`)
would need `Any`-casts without return — deletion test per
core/design rules 1/2 passed.

**D4 — Value model: the timestamp is an instant.** Zone A and zone
B are IANA names, not offsets (core/time: an offset is not a zone).
Input contract `TimestampRequest` = ISO-8601 string + zone A + zone B.
An input WITHOUT an offset is interpreted in zone A — decided explicitly at
the boundary, not as a parser preset (core/time rule 3);
an input with an offset keeps its offset. Both zones are always
checked (fail-fast), even when the offset already disambiguates the
instant. `ZoneName`, `ParsedTimestamp`, `ConvertedTimestamp` and
`RenderedTimestamp` are frozen dataclasses: constructors throw
(instead of patching), check-invariants in `__post_init__`
(python/idioms pass 3 rule 2); attaching the zone to a
naive wall-clock time (`replace`, not `astimezone`) happens in the
parsing stage — normalization in the factory, not in the constructor.

**D5 — DST policy decided at the boundary (core/time rule 7).**
Overlap (wall-clock time occurs twice): fold=0, the earlier
(summer-time) instance. Gap (wall-clock time does not exist):
shifted forward — the fold=0 semantics of Python, made here
and documented instead of inherited. Both cases are tests. Rejected:
"reject the multiple instance" — the pipeline is a timestamp converter,
not a scheduler; PEP 20 "refuse the temptation to guess" is fulfilled by
a fixed, named choice, not by rejection.

**D6 — Exceptions as the only error signal** (python/idioms
pass 4 rule 1): named domain exceptions with context as
attributes (`field`, `zone`, `raw`, `value`, `expected_zone`,
`original`, `converted`), `PipelineError` as the common base;
translation with `raise … from err`. No result/either type
(pass 4: `returns`/`result`/`oxide` not in the canon).

**D7 — Verification and comparison in UTC** (python/idioms pass 7
rule 3): `ResultCheckStage` compares original and result via
`astimezone(UTC)` — fold instances and zone boundaries do not trick it.
Additionally the stage checks that the result carries the target zone.

**D8 — Two output spellings per boundary** (core/time rule 3):
machine form canonical UTC with `Z` (RFC-3339), human form with
the offset of the target zone and the zone named. No instant in two
spellings of the same boundary.

**D9 — No clock injection.** The pipeline never determines "now":
the input brings the time value in (core/time rule 8 — code
that holds an instant receives it as a parameter). An injected clock
would have made an object on duty without needing it.

**D10 — `enum` unused.** The library list of the prompt
(`datetime`, `zoneinfo`, `dataclasses`, `enum`) is permissive, not
mandatory; the domain model yielded no closed
value set for which an enum would be the right type.

## Rules not applied (rationale)

- **core/time-storage** and **core/time rule 2** (instant column type):
  no persistent data (`Applies when: persistent data` missing).
- **python/stack**: uv/uv.lock/src layout/`[project]`/pinning —
  there are no dependencies, the artifact is flat (D1).
- **python/quality §deptry, §import-linter, pip-audit**: one module,
  no dependencies; import-linters' `Applies when: multi-package
  layering` missing.
- **python/testing pytest form** (importlib mode, testpaths,
  intent markers, xfail, pytest-timeout, mutmut): the prompt mandates
  `python3 -m unittest discover`; the building blocks are pytest
  plugins without a unittest counterpart. The test discipline from
  **core/testing** (test names, red/green question, boundary tests) applies
  and is kept. Mutation testing is opt-in and not activated for
  this smallest module.
- **core/process §just/CI/hook**: `run.sh` and `verify.sh` are the
  fixed scaffolding of the run; the artifact folder is not a git repo.
- **python/quality §ty**: ty is not installed on the host; for
  a single script mypy strict suffices as the mandatory gate. mypy runs
  here via `uvx mypy@2.4.1` (the host binary is broken without the module).
- **The `gate:ruff:DTZ` exception for tests** stays in effect, but is empty
  at this test level (fixed comparison values, no `now()` call);
  the exception is recorded with rationale in the config.

## Test coverage (mandatory list of the prompt)

| Required case | Tests |
|---|---|
| Empty input | `TestEmptyInput` (4) |
| Invalid timezone | `TestInvalidZone` (5) |
| DST/summer-time transition | `TestDSTTransition` (4: overlap fold policy, explicit offsets, gap, day without midnight) |
| Date overflow (midnight) | `TestDateOverflow` (2: Feb 30, midnight edge case Tokyo→Berlin) |
| additionally | `TestNaiveInterpretation` (2), `TestEndToEnd` (2), `TestStageInvariants` (7) — 26 total |