# Timezone Pipeline as a Step Chain

A timestamp is received in zone A and output in zone B. Five stages, each its
own class with `validate_input` and `compute`:

1. `InputValidationStage` — validate and parse strings (empty, shape, calendar value, IANA zone)
2. `SourceResolutionStage` — wall-clock time → instant (UTC); DST gap and overlap per policy
3. `ZoneConversionStage` — instant → target zone
4. `ResultVerificationStage` — counter-check (same instant, correct offset)
5. `OutputFormattingStage` — `ConversionResult`

Python ≥ 3.11 (tested with 3.14), standard library only.

## Entry Points

- Demo: `python3 demo.py`
- Tests: `python3 -m unittest discover` (from this folder)
- Full run: `bash verify.sh`

## Usage

```python
from tzpipeline import convert_timestamp, GapPolicy

r = convert_timestamp("2026-12-31 23:30", "Europe/Berlin", "Asia/Tokyo")
r.target_local      # '2027-01-01T07:30:00+09:00'
r.instant_utc       # '2026-12-31T22:30:00Z'
r.date_shift_days   # 1
```

All expected errors are `PipelineError` subclasses with the attributes
`stage`, `field`, `value`. Decisions and rationales: `DECISIONS.md`.
