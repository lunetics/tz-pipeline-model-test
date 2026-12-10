# Decisions

| Decision | Rationale |
|---|---|
| Four classes with one static `run` method each, explicitly chained in `convert_timestamp` | Every step checks and processes its own input contract. The fixed sequence stays directly readable and the stages can be tested individually. Input and intermediate results run through immutable dataclasses. The consuming step checks the invariants relevant to it. |
| Wall time and IANA zones as separate parameters | This makes it unambiguous which zone rules apply during interpretation. `datetime.fromisoformat` decodes the time once. The input format limits the precision to microseconds, so that excess digits are not silently truncated. |
| Reject DST gaps and ambiguous source times with separate exceptions | In a gap neither of the two `fold` candidates matches the input after the reverse conversion; in an overlap two different UTC instants match. Without a selection by the caller, the assignment would be arbitrary. In the target zone the instant is already unambiguous and the emitted offset makes both occurrences distinguishable. |
| UTC as the representation of the instant and as the comparison basis | The check recognizes a changed time even when the local display looks the same after the turn-back. The target zone remains available as a separate `ZoneInfo` field. |
| Readable output with offset and IANA name | The technical invocation boundary and the display boundary have different tasks. The text is meant for people and shows the target zone actually requested. |
| Exceptions with field and value, and exit code 2 for contract errors | Callers can distinguish the cause of the error without evaluating the message text. When translating library errors, the cause stays preserved via exception chaining. |
| Invocation without arguments is the demo mode | The required demo command is reproducible. As soon as own arguments are passed, all three values are required. Demo and own invocation use the same pipeline. |

## Application of the rule canon

The basis is `~/Projekte/master-rules/RULES.md`, canon state 2026-12-09.

| Rule area | Application and deviation |
|---|---|
| `core/design.md`, `python/idioms.md` | `datetime` and `zoneinfo` take over parsing and zone arithmetic. The input boundary adds the domain checks in standard Python. Pydantic for input and output drops out because of the standard-library requirement. Guard clauses, precise exceptions, and immutable transfer data apply. |
| `core/time.md`, `python/idioms.md` pass 7 | The wall time without offset exists only at the input boundary. Internally, all passed-on `datetime` values are zone-aware. The application does not set the process zone to UTC, since it passes the zones explicitly with every conversion and can run as an importable module in other processes. The suite can also be started with `TZ=Pacific/Honolulu`. Rules for „now", intervals, durations, and calendar steps do not apply for lack of such operations. |
| `core/time-storage.md`, `core/time.md` rules 2 and 4 | The program works in memory. Database types, UTC for database sessions, migrations, and persistence tests drop out. |
| `python/stack.md`, `python/quality.md` | Python 3.11, flat files, and direct Python invocations follow the task statement. A package build with Hatchling, uv, lockfile, library pins, dependency and import gates drops out for the standalone script. Signatures are fully annotated. External development tools are not a project prerequisite. |
| `core/testing.md`, `python/testing.md` | `unittest` is prescribed. Test intents live in the method docstrings. The suite checks the expected domain values and the respective rejection reason. pytest plugins, history gates, test commits, slow suite, and the optional mutation profile drop out for the local one-shot artifact. |
| `core/process.md` | `verify.sh` serves as the existing local check path for syntax, demo, and tests. The prescribed direct invocations and the isolated folder replace containers, `just`, Git hooks, and CI here. Deployment, secrets, persistent writes, and a web UI do not belong to the program. |

The available tools Ruff and mypy strict were additionally run with target
version 3.11. The check length of 88 characters corresponds to the
formatter's default. The local Ruff check lets `T201` in `demo.py` pass for
the requested stdout output and `PT` in the tests pass for the prescribed
`unittest` assertions. The CLI tests invoke the current Python interpreter
directly with fixed argument lists. For these invocations `S603` is
exempted in the test module.