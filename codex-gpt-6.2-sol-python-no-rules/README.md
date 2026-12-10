# Timezone Pipeline

The program converts a local time from one IANA timezone into another
and outputs the timestamp with UTC offset and target zone.
It requires Python 3.11 or newer and an IANA timezone database of the
operating system. Python packages do not need to be installed for it.

## Running

| Action | Command |
| --- | --- |
| Run the demo with example conversions | `python3 demo.py` |
| Run the tests | `python3 -m unittest discover` |

Your own timestamps can be converted via the function `convert_timestamp`.

```python
from timezone_pipeline import convert_timestamp

print(convert_timestamp("2024-12-31T23:30:00", "America/New_York", "Europe/Berlin"))
# 2025-01-01T05:30:00+01:00 [Europe/Berlin]
```

The input uses `JJJJ-MM-TTThh:mm:ss` with an optional fractional second
from a dot and 1 to 6 digits. The source zone is the second argument.
For a source time skipped or doubled by a time change, the pipeline reports
`NonexistentTimeError` or `AmbiguousTimeError`, respectively.
Callers can handle all pipeline errors via `PipelineError`.

## Processing

1. `validate_input` checks the timestamp and the zone names and determines a unique UTC instant.
2. `convert_to_target` checks the instant and the target zone and computes the local target time.
3. `verify_result` checks the target zone, the UTC instant, and the validity of the local target time.
4. `format_output` checks the timezone specification and formats the timestamp as text.