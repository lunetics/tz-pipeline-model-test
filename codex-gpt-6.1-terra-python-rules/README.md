# Timezone Pipeline

Prerequisites: Python 3.11 or newer and an IANA timezone database available on the operating system. No additional Python packages.

```sh
python3 demo.py
python3 -m unittest discover
```

The function `convert(Request(timestamp, source_zone, target_zone))` takes a local ISO timestamp **without offset** and two IANA zone names, for example `Request("2024-01-01T12:00", "Europe/Berlin", "UTC")`. It returns an ISO timestamp with offset and zone name. Invalid inputs and errors in the stages are reported as subclasses of `PipelineError`. Non-existent or ambiguous local times are rejected.

The stages `ValidateInput`, `ConvertTime`, `VerifyResult` and `FormatOutput` each validate their input. The result check compares the instants in UTC and checks the target zone.
