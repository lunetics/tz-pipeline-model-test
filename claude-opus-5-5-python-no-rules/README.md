# Time-zone pipeline as a step chain

A timestamp is received as local time in **zone A**, run through a chain of
individual stages, and emitted as local time in **zone B**.
Python ≥ 3.11, standard library only (`datetime`, `zoneinfo`, `dataclasses`,
`enum`, `abc`, `typing`, `argparse`, `unittest`).

## Entry points

| Purpose | Command |
|---|---|
| Demo (commented scenarios) | `python3 demo.py` |
| Tests | `python3 -m unittest discover` |
| Single conversion (CLI) | `python3 demo.py "2026-12-31T23:30" Europe/Berlin Asia/Tokyo` |
| CLI with DST policy | `python3 demo.py "2026-10-25T02:30" Europe/Berlin UTC --ambiguous later` |
| Full check (compile + demo + tests) | `bash verify.sh` |

CLI exit codes: `0` success · `1` domain error (typed `PipelineError`, message
on stderr) · `2` wrong arguments.

Prerequisite: the system's IANA time-zone database (present on Linux/macOS;
on Windows `zoneinfo` would need the `tzdata` package, which is deliberately
not installed here).

## The chain

```
ConversionRequest ──parse──▶ ParsedRequest ──localize──▶ LocalizedTime
   (raw strings)              (naive wall time,         (unique instant
                               ZoneInfo A/B,             in zone A + resolution
                               optional offset)          note)
      ──convert──▶ ConvertedTime ──verify──▶ VerifiedConversion ──format──▶ FormattedResult
                   (instant in zone B,      (verified + day      (ISO text + display
                    not yet verified)        shift day_shift)     line for zone B)
```

| # | Stage (`name`) | Class | Validates (input) | Computes |
|---|---|---|---|---|
| 1 | `parse` | `ParseStage` | no field empty/whitespace-only | parse ISO-8601 (time required), resolve zones |
| 2 | `localize` | `LocalizeStage` | wall time is naive | wall time → instant; DST gap/repeated hour via policy; check offset against zone |
| 3 | `convert` | `ConvertStage` | instant carries `ZoneInfo` | `astimezone(zone B)`; catch range overflow |
| 4 | `verify` | `VerifyStage` | source/target carry `ZoneInfo` | cross-check: right zone, same instant, canonical local time; `day_shift` |
| 5 | `format` | `FormatStage` | `ZoneInfo` present, `day_shift` consistent | ISO string + display line incl. „+1 Tag“ and DST hint |

Every stage inherits from `Stage[In, Out]` and implements exactly `validate()`
and `compute()`; `Stage.run()` calls both in a fixed order and writes the
stage name into every domain error (`error.stage`).

The steps from the task – *validate input → convert → check result →
output* – map to `parse`+`localize` → `convert` → `verify` → `format`. Why
"validate input" is two stages is explained in [DECISIONS.md](DECISIONS.md).

## Use as a library

```python
from tzpipeline import (
    AmbiguousTimePolicy,
    ConversionRequest,
    PipelineError,
    build_pipeline,
)

pipeline = build_pipeline(ambiguous=AmbiguousTimePolicy.LATER)
try:
    result = pipeline.run(ConversionRequest("2026-12-31T23:30", "Europe/Berlin", "Asia/Tokyo"))
    print(result.display)  # 2027-01-01 07:30:00 JST (UTC+09:00) [Asia/Tokyo], +1 Tag
    print(result.iso)  # 2027-01-01T07:30:00+09:00
    print(result.conversion.day_shift)  # 1
except PipelineError as error:
    print(type(error).__name__, error.stage, error.message)
```

Custom chains can be assembled type-safely; the type checker rejects a wrong
order (e.g. `convert` directly after `parse`):

```python
from tzpipeline import Pipeline
from tzpipeline.stages import ConvertStage, LocalizeStage, ParseStage

partial = Pipeline.start(ParseStage()).then(LocalizeStage()).then(ConvertStage())
```

## Input format

- **Timestamp:** ISO 8601 with time, e.g. `2026-03-29T14:30`,
  `2026-03-29 14:30:15.250`, `20260329T1430`. A bare date is rejected
  (no silent assumption of 00:00).
- **Optional offset:** `2026-10-25T02:30+01:00` pins the instant
  (this disambiguates the repeated hour). The offset must match zone A,
  else `OffsetMismatchError`.
- **Zones:** IANA names in exact spelling (`Europe/Berlin`, `UTC`),
  matched against `zoneinfo.available_timezones()` – equally strict on all
  platforms (also on macOS, whose file system would otherwise ignore
  case). Surrounding whitespace is removed in all fields.

## Errors (typed, never silently swallowed)

```
PipelineError                         .stage = name of the failed stage
├── InputError                        fixable by the caller
│   ├── EmptyInputError               .field_name
│   ├── InvalidTimestampError         .value, .reason
│   ├── InvalidTimezoneError          .field_name, .zone_name, .reason
│   ├── OffsetMismatchError           .given_offset, .zone_offset
│   └── LocalTimeError                .wall_time, .zone_key, .offset_before/.offset_after
│       ├── NonexistentLocalTimeError DST gap (spring forward)
│       └── AmbiguousLocalTimeError   repeated hour (fall back)
├── DateOverflowError                 result outside year 1 … 9999
├── StageContractError                stage got contract-violating data
└── ResultVerificationError           result check found an inconsistency
```

Policies for DST transitions (each defaulting to `RAISE`):

- `AmbiguousTimePolicy`: `RAISE` · `EARLIER` (first occurrence, `fold=0`) · `LATER` (second, `fold=1`)
- `NonexistentTimePolicy`: `RAISE` · `SHIFT_FORWARD` (forward by the gap length, 02:30 → 03:30)

When a policy is applied, the result notes it (`LocalTimeResolution`) and the
display line contains a hint.

## Project structure

```
demo.py                     scenario demo + mini CLI
tzpipeline/
  __init__.py               public API
  errors.py                 error hierarchy
  models.py                 carriers between the stages, policies
  stage.py                  abstract stage (validate + compute, Template Method)
  pipeline.py               immutable, type-safe chaining
  factory.py                build_pipeline(): standard chain
  timemath.py               pure time helper functions
  stages/
    parse.py  localize.py  convert.py  verify.py  format.py
test_parse_stage.py         stage 1: empty input, invalid zone, formats
test_localize_stage.py      stage 2: DST gaps, repeated hours, offsets
test_convert_stage.py       stage 3: midnight/date change, range overflow
test_verify_stage.py        stage 4: cross-check, day shift
test_format_stage.py        stage 5: output format
test_pipeline.py            chaining + end-to-end required cases
test_timemath.py            helper functions
test_demo.py                demo/CLI
```

## Coverage of the required test cases

| Required case | Where |
|---|---|
| invalid time zone | `test_parse_stage.InvalidTimezoneTest` (unknown, wrong spelling, directory, path traversal, absolute path, non-TZif file, unreadable file); `test_pipeline.RequiredScenariosEndToEndTest.test_invalid_*` |
| DST/summer-time transition | `test_localize_stage.DaylightSavingGapTest` / `DaylightSavingAmbiguityTest` (Berlin, New York, Sydney, Lord Howe with 30 min, Samoa 2011, Dublin); `ExplicitOffsetTest`; `test_convert_stage.TargetSideDaylightSavingTest`; end-to-end `test_spring_forward_*`, `test_fall_back_*` |
| date rollover (midnight) | `test_convert_stage.MidnightRolloverTest` (±1 day, year change, leap day, −2 days across the date line, exactly 00:00); `DateRangeOverflowTest` (year 9999/1); `test_verify_stage` (`day_shift`); end-to-end `test_midnight_rollover_*`, `test_rollover_*` |
| empty input | `test_parse_stage.EmptyInputTest` (`""`, `" "`, `"\t\n "` per field); end-to-end `test_empty_timestamp`, `test_blank_zone` |
