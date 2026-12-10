# Time-zone pipeline

Reshape a wall-clock time from zone A (IANA name) into zone B, as a chain of
five stages. Every stage checks its input first and computes only then.
Python ≥ 3.11, standard library only. Decisions and rule application are
recorded in [DECISIONS.md](DECISIONS.md).

## Entry points

The invocation site is this folder.

| Purpose | Command |
|---|---|
| Demo | `python3 demo.py` (exit 0 when all 12 scenarios run as expected) |
| Tests | `python3 -m unittest discover` |

Optional static checks (tools not part of the delivery, configuration in
`pyproject.toml`): `ruff check .` · `ruff format --check .` · `mypy .`

## Usage

```python
from tzpipeline import OverlapPolicy, RawInput, build_pipeline

pipeline = build_pipeline(overlap_policy=OverlapPolicy.EARLIER)
result = pipeline.run(RawInput("2026-10-25T02:30", "Europe/Berlin", "Asia/Tokyo"))
result.target  # '2026-10-25T09:30:00+09:00[Asia/Tokyo]'
result.instant_utc  # '2026-10-25T00:30:00Z'
result.day_shift  # 0
```

Input: `JJJJ-MM-TTThh:mm[:ss[.ffffff]]`, optionally with `Z` or `±hh:mm`.
An offset must match the source zone and selects the instance in the DST
overlap. Every rejection is a subclass of `PipelineError`; the attribute
`stage` names the stage, further attributes (`field`, `value`, `offsets` …)
the reason.

## Stages

| # | Stage | Class | `validate` rejects | Output |
|---|---|---|---|---|
| 1 | Validate input | `ParseStage` | empty fields (`EmptyInputError`); while parsing: notation, calendar value (`InvalidWallClockError`), zone (`InvalidTimeZoneError`) | `ParsedInput` |
| 2 | Anchor in zone A | `LocalizeStage` | DST gap (`NonexistentWallClockError`), DST overlap (`AmbiguousWallClockError`), ill-fitting offset (`OffsetMismatchError`), value range (`DateRangeError`) | `LocalizedTime` |
| 3 | Reshape into target zone | `ConvertStage` | value range (`DateRangeError`) | `ConvertedTime` |
| 4 | Check result | `VerifyStage` | wrong zone, different instant, non-normalized reading (`ResultCheckError`) | `VerifiedConversion` |
| 5 | Output | `FormatStage` | zone without IANA name (`UnnamedZoneError`) | `FormattedResult` |

```
tzpipeline/
  chain.py      Stage (validate → _compute) and Pipeline (type-safe chaining)
  model.py      transition types and policies (GapPolicy, OverlapPolicy, Resolution)
  errors.py     error hierarchy with attributes
  build.py      build_pipeline(): the finished chain
  stages/       parse · localize · convert · verify · format
test_*.py       one file per stage, test_pipeline.py for the whole chain
```

## Required cases → Tests

| Required case of the task | Tests |
|---|---|
| invalid time zone | `test_pipeline.InvalidTimeZoneAcceptanceTest` · `test_parse_stage.ZoneNameTest` |
| DST/summer-time transition | `test_pipeline.DstTransitionAcceptanceTest` · `test_localize_stage.DstGapTest` · `test_localize_stage.DstOverlapTest` · `test_convert_stage.ConversionTest.test_target_never_lands_in_the_dst_gap_of_the_target_zone` · `…test_both_instances_of_the_target_overlap_keep_their_offset` |
| date rollover (midnight) | `test_pipeline.MidnightOverflowAcceptanceTest` · `test_convert_stage.ConversionTest.test_midnight_overflow_into_the_next_day_and_year` · `…previous_day_and_year` · `…test_leap_day_is_reached_and_left` · `test_verify_stage.DayShiftTest` |
| empty input | `test_pipeline.EmptyInputAcceptanceTest` · `test_parse_stage.EmptyInputTest` |
| step chain, validation before computation | `test_pipeline.ChainTest` |
| errors become visible, not swallowed | every negative test checks class and attributes; `test_pipeline.ChainTest.test_verify_stops_a_wrong_conversion_before_output` |
