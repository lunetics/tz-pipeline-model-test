# Timezone Pipeline

The program converts a local time from an IANA source zone into an
IANA target zone. It requires Python 3.11 or newer and an IANA timezone
database of the operating system. Python packages do not need to be
installed for it.
[Python documentation on the timezone data](https://docs.python.org/3.11/library/zoneinfo.html#data-sources)

## Running

Run from the directory of this file.

```sh
python3 demo.py
python3 -m unittest discover
```

The demo outputs `2026-03-29T03:30:00+02:00 [Europe/Berlin]`. For your own
conversion, three arguments follow in the order **wall time, source zone,
target zone**.

```sh
python3 demo.py 2026-12-31T23:45:12.123456 Europe/London Asia/Kolkata
```

The result is `2027-01-01T05:15:12.123456+05:30 [Asia/Kolkata]`.

The input has the format `YYYY-MM-DDTHH:MM`, optionally with `:SS` and then
a dot and exactly six decimal places. The separately passed source zone
determines the offset. Skipped and doubled wall times in the source zone
are each reported with their own error type. The command line writes
input errors to stderr and delivers exit code 2.

## Processing

1. `ParseInput` checks required fields, format, and zones and determines the
   unique UTC instant.
2. `ConvertTime` checks the UTC reference and the target zone and computes
   the target wall time.
3. `VerifyResult` checks the target zone and the local representation via
   reverse conversion and compares the result instant with the original
   UTC instant.
4. `FormatOutput` checks the zone information needed for the display and
   delivers the wall time with UTC offset and IANA zone name. `demo.py`
   writes it to stdout.

For invocations from Python, `convert_timestamp` accepts a `ConversionRequest`
and returns the formatted text. The subclasses of `PipelineError` carry the
affected field and the associated value in `field` and `value`.

## Coverage

| Contract | Test |
|---|---|
| Invalid source and target zones | `test_rejects_unavailable_or_malformed_zone` |
| Empty required fields | `test_rejects_empty_fields`, `test_explicit_empty_argument_fails` |
| Daylight saving start and fall-back in the target zone | `test_crosses_spring_transition_in_target_zone`, `test_distinguishes_both_occurrences_in_target_zone` |
| Gap and doubled time in the source zone | `test_rejects_gap_in_source_zone`, `test_rejects_overlap_in_source_zone` |
| Day and year change | `test_crosses_midnight_and_preserves_microseconds` |
| Conversion outside the representable year range | `test_conversion_range_error_is_typed` |
| Input contract of every stage | `test_rejects_invalid_timestamp_formats`, `test_converter_requires_utc_instant`, `test_verifier_rejects_wrong_zone_with_same_offset`, `test_verifier_rejects_wrong_occurrence_in_overlap`, `test_verifier_rejects_nonexistent_target_label`, `test_formatter_requires_named_zone` |
| Command line entry point and missing argument | `test_demo_outputs_expected_time`, `test_explicit_arguments_run_the_same_pipeline`, `test_missing_argument_does_not_run_demo` |

The domain and technical decisions are in [DECISIONS.md](DECISIONS.md).