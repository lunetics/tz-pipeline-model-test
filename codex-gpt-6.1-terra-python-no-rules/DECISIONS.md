# Decisions

- **Local ISO-8601 input without offset, IANA zone names separate:** this states the source zone unambiguously and rules out a contradicting offset. Both date and time are required.
- **Reject non-existent and ambiguous local times:** at daylight-saving gaps no instant exists; at fall-backs there are two. An automatic choice could produce a wrong result. A UTC round trip with both `fold` values detects both cases.
- **Four separate stages and immutable data transfer objects:** each stage checks its input and has a limited job. The function `convert` chains them explicitly.
- **Typed exceptions instead of error values:** errors are not swallowed and can be handled at the API edge via `PipelineError`; the specializations distinguish input, zone, local-time and conversion errors.
- **Output with offset and IANA zone name:** it names the instant even when the target local time is ambiguous and preserves the target zone.
- **Operating-system timezone data:** `zoneinfo` requires the system's IANA data. No packages are installed; if the data is missing, the zone is reported as unknown.
