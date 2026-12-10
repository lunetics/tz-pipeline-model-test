# Timezone Pipeline

Standalone Python 3.11 program without external Python packages. Prerequisite: IANA timezone data available on the operating system (for `zoneinfo`).

- Demo: `python3 demo.py`
- Tests: `python3 -m unittest discover`

The API `convert(Request(zeitstempel, quellzone, zielzone))` expects a local ISO-8601 date-time without offset and two IANA zone names, e.g. `Europe/Berlin`. The result contains the ISO-8601 time, the UTC offset and the target zone. The demo shows a fixed example; the API can be called with own values.

The four stages `ValidateInput`, `ConvertZone`, `CheckResult` and `FormatOutput` each validate their input. Errors are visible as `PipelineError` and specialized subclasses. Decisions and handling of daylight saving time are documented in [DECISIONS.md](DECISIONS.md).
