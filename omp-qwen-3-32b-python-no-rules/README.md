# Timezone pipeline

A timestamp is received in zone A, led through a chain of
steps — **validate input → convert to the target zone →
verify the result → format output** — and output in zone B. Same instant,
two representations.

## Entry points

| Entry | Command |
|---|---|
| Demo | `python3 demo.py` |
| Tests | `python3 -m unittest discover` |
| Full check (compile + demo + tests) | `bash verify.sh` |

## Files

- `tz_pipeline.py` — implementation: stages, errors, data types, chaining.
- `demo.py` — demo runs incl. error cases.
- `test_tz_pipeline.py` — unittest suite (40 tests).
- `DECISIONS.md` — decisions made with rationale.
- `PROMPT.md`, `run.sh`, `verify.sh` — already present.

## The stages

Every stage is its own class with `validate()` (validation of its
input) and `transform()` (computation); `apply()` combines both.
`TimestampPipeline.run()` applies the stages in order:

1. `ParseStep` — `str` → aware `datetime` in the source zone (zone A).
2. `ConvertStep` — `datetime` → `Conversion`: the same instant in the target zone (zone B).
3. `CheckStep` — `Conversion` → `CheckedConversion`: instant invariant plus `TransitionReport`.
4. `FormatStep` — `CheckedConversion` → human-readable string.

Errors are typed (`PipelineError` family: `EmptyInputError`,
`MalformedTimestampError`, `UnknownZoneError`, `NaiveTimestampError`,
`InvariantError`) and are never silently swallowed.

## Usage

```python
from tz_pipeline import TimestampPipeline

pipeline = TimestampPipeline.standard("Europe/Berlin", "America/New_York")
print(pipeline.run("2026-03-29T01:30:00"))
# source: Europe/Berlin    2026-03-29 01:30:00+01:00 [CET, DST: no]
# target: America/New_York 2026-03-28 20:30:00-04:00 [EDT, DST: yes]
# offset: +01:00 -> -04:00 (delta -05:00, backward) | date shift: -1 day(s)
```

## Requirements

Python ≥ 3.11, standard library only (`datetime`, `zoneinfo`,
`dataclasses`, `enum`, `typing`). The IANA times come from the
system-wide tzdata.