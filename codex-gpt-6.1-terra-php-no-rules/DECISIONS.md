# Decisions

- **Fixed input format and IANA timezones:** `YYYY-MM-DD HH:MM:SS` and named zones avoid ambiguous date formats and hardcoded daylight-saving rules. `UTC` is also allowed.
- **Reject non-existent and ambiguous local times:** at daylight-saving transitions a local time can correspond to no instant or to two. An implicit choice would be surprising. The available zone transitions provide the possible offsets; a round-trip comparison identifies valid instants.
- **Immutable values:** `DateTimeImmutable` and `readonly` carriers make the handoffs between stages traceable and independent of later mutations.
- **Typed errors:** `PipelineException` makes domain input and check errors visible; the demo prints them on stderr.
- **Four small invokable stages:** input validation, conversion, result check and output are separately invokable. The function `convertTimezone` chains them without additional infrastructure.
- **Own test harness:** a single PHP invocation checks regular conversions, edge cases and errors and returns a non-zero exit status on failure.
