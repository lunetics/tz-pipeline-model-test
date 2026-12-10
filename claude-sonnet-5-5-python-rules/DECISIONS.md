# DECISIONS

Ruleset: `master-rules` (core/time, core/time-storage, core/design,
python/idioms passes 1, 4, 7). Format: decision — rationale.

## Input and Boundary

1. **Input = ISO-8601 string + source zone (IANA name) + target zone.** Without
   an offset, the wall-clock time is explicitly interpreted in the source zone
   (core/time rule 3: domain policy at the boundary, no parser default).
2. **With an offset (`+02:00`, `Z`) the value is an instant; the offset must fit
   the source zone at this moment**, otherwise `OffsetZoneMismatchError`. An
   offset is not a zone (core/time); silently overriding would be guessing.
   The offset is also the way to name a DST overlap unambiguously.
3. **Strict shape via regex before `fromisoformat`.** `fromisoformat` accepts bare
   dates and reads `24:00` as midnight of the next day in Python 3.14
   (found out when the test for it turned red). The contract requires date + time
   00–23. Built in-house with reason (core/design rule 3: the platform does not
   cover the strictness).
4. **Empty input fails** (`EmptyInputError`), no substitute value
   (core/design rule 4, fail fast). Whitespace counts as empty.
5. **Zone names**: `ZoneInfo` errors (`ZoneInfoNotFoundError`, `ValueError`,
   `OSError` for directory names/paths) are caught narrowly and translated as
   `InvalidTimeZoneError … from err` (idioms pass 1 rule 2). No broad catch.

## Time Semantics

6. **Only aware values except the reading `wall_time`.** It is deliberately naive
   (local appointment) and lives only in `ValidatedInput`; stage 2 turns it into
   an aware UTC instant immediately. No `datetime.now()`/`date.today()` in the code.
7. **DST gap and overlap are explicit policies** (`GapPolicy`,
   `OverlapPolicy`), default `REJECT` (core/time rule 7, „refuse the temptation
   to guess“). Options: gap `SHIFT_FORWARD`; overlap `EARLIEST`/`LATEST`.
   Detection via `fold=0` against `fold=1`: offset(fold0) > offset(fold1) ⇒ overlap,
   smaller ⇒ gap. The policy is in the request, so it is visible per call.
8. **Conversion and comparisons always via UTC** (idioms pass 7 rules 2, 3):
   the counter-check compares `astimezone(UTC)`, never zone-equal (there `==`
   ignores the `fold`).
9. **Midnight overflow** is not handled separately; it falls out of the
   instant computation; `date_shift_days` makes it visible in the result.
   Outside `datetime.min/max`, `astimezone` throws `OverflowError` →
   `TimestampRangeError`.
10. **Output**: `instant_utc` canonical with `Z` (machine), `target_local` with
    the offset of the target zone, plus `target_zone` and `target_offset_seconds`
    (core/time rule 3: exactly one declared notation per purpose, the zone is named).
11. **No clock dependency.** The pipeline never determines „now“, it receives every
    time value as input (core/time rule 8) — hence no clock injection needed.

## Structure and Errors

12. **Exceptions instead of a result type** (idioms pass 4 rule 1; the task allowed
    both). Hierarchy under `PipelineError`, context as attributes
    `stage`/`field`/`value`. No silent swallowing, no broad `except`.
13. **Stages = `Stage[In, Out]` base class** (ABC with `Generic`/`TypeVar`, so the
    floor is 3.11) with a template in `__call__`: first `validate_input`, then
    `compute`. The order is not circumventable. Each stage validates its own
    input, even when the preceding stage already secured it (stage contract,
    testable in isolation).
14. **`TimezonePipeline` is a frozen dataclass with five typed fields**
    instead of a list of heterogeneous stages: mypy sees every handoff, stages
    are interchangeable (deletion test: without the class, wiring and order would
    be lost). `convert_timestamp` is a thin entry point that builds the
    default chain.
15. **No god class**: errors, models, stages and chain in four modules.

## Deviations from the Ruleset (Not Applied)

16. **Not applied:** `core/time-storage`, python/idioms pass 7 rule 6,
    core/time rules 2 and 4 (database part) — no persistent data.
    Process zone: the code uses it nowhere, tests do not depend on it.
17. **Test layout**: the task requires `unittest` and `test_*.py` in the folder;
    python/testing (pytest, `tests/`, intent markers, time watchdog, mutation
    testing) drops out. Likewise uv/pyproject, ruff, mypy, deptry, import-linter
    (python/stack, python/quality): „no pip, no dependencies“. Type annotations
    are written mypy-strict-ready but not checked per tool here.
    The `assert`s in `stages.py` are pure type narrowing for mypy after a check
    has already happened, with `noqa: S101`; no input validation (core/design
    rule 4).
