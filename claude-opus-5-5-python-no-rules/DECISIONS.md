# Decisions

The task was implemented without follow-up questions. Every non-obvious
decision is recorded here with its rationale and, where useful, the rejected
alternative.

---

## Architecture

### D1 – Stage = class with `validate()` + `compute()`, joined by `run()`

**Decision:** abstract base class `Stage[In, Out]` (`tzpipeline/stage.py`).
Every stage implements exactly `validate(data) -> None` and
`compute(data) -> Out`. The concrete method `run()` calls both in a fixed
order (Template Method).

**Rationale:** the task requires per stage „(a) computation and (b)
validation of its input". Two separate methods make both visible and
individually testable. `run()` ensures no stage can skip the validation, and
is the only place where errors get annotated with the stage name.

**Rejected:** separate validator class per stage (twice as many classes
without added value, since each validator belongs to exactly one stage) and
plain functions (they would lose the stage name and the policy
configuration).

### D2 – Own, immutable data type between every two stages

**Decision:** `ConversionRequest → ParsedRequest → LocalizedTime →
ConvertedTime → VerifiedConversion → FormattedResult`, all as
`@dataclass(frozen=True, slots=True)`.

**Rationale:** every type describes what is already guaranteed at that point
(e.g. „zones resolved", „instant unique", „verified"). A stage can only be
hooked in where its input type is produced. Immutability prevents a stage
from changing another stage's data after the fact.

**Rejected:** one shared, growing context object or dict (convenient, but
untyped, and every stage would see everything – one step to a god class).

### D3 – Type-safe chaining `Pipeline.start(a).then(b)…`

**Decision:** `Pipeline[Source, Result]` is immutable. `then()` accepts only
`Stage[Result, Next]` and returns a new `Pipeline[Source, Next]`.

**Rationale:** the type checker rejects a wrong order. Verified with
`mypy --strict`: `Pipeline.start(ParseStage()).then(ConvertStage())` yields
*incompatible type "ConvertStage"; expected "Stage[ParsedRequest, …]"*.
Immutability makes pipelines reusable and safely shareable.

**Note:** at runtime the pipeline holds the stages as
`tuple[Stage[Any, Any], ...]`. Type safety comes solely from the signatures
of `start`/`then`. Whoever calls the constructor directly gives it up.

### D4 – Five stages instead of four: „validate input" = `parse` + `localize`

**Decision:** the prescribed chain *validate → convert → check → output* is
implemented as `parse → localize → convert → verify → format`.

**Rationale:** „validate input" covers two fundamentally different tasks:
syntactic (is this a date, is this a zone?) and domain (does this wall time
exist in this zone at all, is it unique?). The domain check needs
configurable policies and is the most complex part of the program. In one
shared class, this stage would have two reasons to change.

### D5 – Output stage returns text but does not print

**Decision:** `FormatStage` produces `FormattedResult(iso, display)`. The
`print` is done by `demo.py`.

**Rationale:** side effects at the end of the chain would force tests to
redirect stdout and tie the pipeline to the console. Every stage stays a
pure function of its input (apart from reading the zone database).

---

## Error handling

### D6 – Typed exceptions instead of a Result type

**Decision:** a hierarchy under `PipelineError` (see README), fail-fast at
the first error.

**Rationale:**
- Idiomatic in Python. The standard library (incl. `zoneinfo`) works the
  same way; a Result type would be a foreign body.
- An exception cannot be ignored by accident. A `Result` the caller does not
  unpack swallows the error silently – exactly what the task forbids.
- The hierarchy allows coarse (`except InputError`) as well as fine
  (`except AmbiguousLocalTimeError`) catching. The errors carry structured
  attributes (`field_name`, `zone_key`, `offset_before` …), so nobody has to
  parse message texts.

**Rejected:** collecting all input errors and reporting them together. The
stages build on each other (no DST check without a valid zone). Collecting
would therefore only work within `parse` and would produce two error models
side by side.

### D7 – Stage name is written onto the error in `Stage.run()`

**Decision:** `PipelineError.stage` starts as `None`. `Stage.run()` sets it
while passing through, if not already set (the innermost stage wins).
`str(error)` then reads `"[localize] …"`.

**Rationale:** callers see *where* in the chain it failed without every
`raise` site repeating the name.

**Rejected:** a wrapper exception `StageFailed(stage, cause)`. It would break
`except InvalidTimezoneError` at the caller, because the actual type would
only live in `__cause__`.

### D8 – Only domain errors are handled; programming errors pass through

**Decision:** `Stage.run()` catches exclusively `PipelineError`. Any other
exception (e.g. a `ZeroDivisionError` from a bug) is neither wrapped nor
renamed. Expected standard exceptions are translated at the point of
origin: `OverflowError → DateOverflowError`,
`ZoneInfoNotFoundError/ValueError/OSError → InvalidTimezoneError`, each with
`raise … from error` so the cause is preserved.

**Rationale:** no silent swallowing, but also no `except Exception` masking
bugs as „domain errors".

### D9 – Every stage checks real runtime invariants (`StageContractError`)

**Decision:** the `validate()` methods check only what the type checker
cannot express: naive vs. aware, `ZoneInfo` vs. fixed offset, consistent
`day_shift`. There are no plain `isinstance` checks on the dataclass itself.

**Rationale:** in the standard chain these contracts always hold. But every
stage is usable and testable standalone, and a foreign predecessor could
e.g. hand over a naive `datetime`. The check sits in the stage and not in
the `__post_init__` of the dataclasses, because the task explicitly demands
validation *per stage* and the carriers should stay dumb.

---

## Domain decisions (time)

### D10 – DST conflicts as errors by default, resolution only via explicit policy

**Decision:** `AmbiguousTimePolicy` (`RAISE`/`EARLIER`/`LATER`) and
`NonexistentTimePolicy` (`RAISE`/`SHIFT_FORWARD`), both defaulting to
`RAISE`. Every applied policy is noted in the result (`LocalTimeResolution`)
and printed as a hint in the display.

**Rationale:** 02:30 on 29.03.2026 does not exist in Berlin, 02:30 on
25.10.2026 occurs twice. Picking one variant silently (as
`datetime.replace(tzinfo=…)` does with `fold=0`) would be exactly the silent
swallowing the task forbids. The policies cover the usual wishes. `EARLIER` +
`SHIFT_FORWARD` matches the behaviour of RFC 5545 (iCalendar).

### D11 – `SHIFT_FORWARD` shifts by the gap length (02:30 → 03:30)

**Decision:** the wall time is interpreted with the offset *before* the
transition and then normalized.

**Rationale:** distances are preserved („30 minutes after 02:00" stays 30
minutes after the transition instant). This matches RFC 5545 and
`java.time.ZonedDateTime`. It also works for unusual gaps (Lord Howe: 30
min, Samoa 2011: a whole day) without a special case.

**Rejected:** rounding to the start of the gap (03:00). That would collapse
several inputs onto the same instant and lose information.

### D12 – Gap and repeated hour are detected via offsets, not DST flags

**Decision:** gap = the wall time does not survive the way via UTC and back.
Repeated hour = `fold=0` and `fold=1` yield different offsets (PEP 495).

**Rationale:** that catches every offset change, not just summer time: zone
changes (Samoa 2011) and Ireland's „negative summer time" in tzdata. Both
cases are tested.

### D13 – Explicit UTC offset in the timestamp is allowed, but must fit

**Decision:** `2026-10-25T02:30+01:00` with zone `Europe/Berlin` is valid and
unique (the second 02:30). If the offset does not fit the zone (e.g. `+01:00`
in July), `OffsetMismatchError` follows.

**Rationale:** ISO timestamps from logs/APIs often carry an offset. It is the
natural way to resolve the repeated hour without a policy. Silently discarding
a contradicting offset or silently preferring one would both be an
assumption. An offset cannot make a gap time „exist". That too is a
contradiction and is reported as such.

### D14 – Bare date without time is rejected

**Decision:** `"2026-03-29"` leads to `InvalidTimestampError("Uhrzeit fehlt")`.

**Rationale:** `datetime.fromisoformat` silently appends 00:00. In a
time-zone conversion that is almost never meant and shifts the date.

### D15 – Input format ISO 8601 via `datetime.fromisoformat`

**Decision:** no own format and no locale formats like `29.03.2026 14:00`.

**Rationale:** ISO 8601 is unambiguous (no day/month mix-up) and fully
supported by `fromisoformat` from Python 3.11 on (incl. `Z`, basic format
`20260329T1430`, fractional seconds). An own parser would be extra code
without gain.

### D16 – Zone names: exact IANA spelling, matched with `available_timezones()`

**Decision:** before `ZoneInfo(name)`, the name is checked exactly against
the (once-cached) list `zoneinfo.available_timezones()`. Surrounding
whitespace is removed in all fields; case matters.

**Rationale:** `ZoneInfo("europe/berlin")` fails under Linux but loads on
macOS (case-insensitive file system). Without the match, the behaviour (and a
test) would depend on the file system. As a side effect, paths like
`../../etc/passwd` or files like `zone.tab` are filtered out before the file
system is touched. The scan costs about 20 ms once.

**Known limit:** valid is whatever the system's zone database knows. Under
Debian/Ubuntu that includes the system link `localtime`. It is not excluded
specially.

### D17 – Date overflow in two meanings

**Decision:**
1. **Midnight/date change** is not an error but a result:
   `VerifiedConversion.day_shift` (−2 … +2) and in the display „+1 day" resp.
   „-2 days".
2. **Range overflow** (result before year 1 or after 9999, e.g.
   9999-12-31 23:00 UTC → Kiritimati UTC+14) is an error (`DateOverflowError`)
   instead of a bare `OverflowError`.

**Rationale:** the required test case „date rollover (midnight)" means the
date change. The real range overflow is the same mechanism at the edge and
would otherwise end as an unhandled `OverflowError`. The ±2-day range follows
necessarily from the offset limits (`|offset| < 24 h`). A separate
plausibility check for it would be unreachable code and was therefore
omitted.

### D18 – Result check (`verify`) recomputes independently

**Decision:** `VerifyStage` checks (1) target zone = requested zone, (2)
same instant via integer microseconds since the epoch, (3) that the target
wall time exists and carries the canonical `fold`.

**Rationale:** on (2): `==` between `datetime` values with the *same*
`tzinfo` compares only wall times in Python and ignores `fold`. The two
02:30 instants on 25.10. are considered equal there (see test). The
microsecond computation uses only `timedelta` and cannot overflow at the
range boundaries. The stage thereby catches errors of a foreign or faulty
`convert` stage. That is the point of „check the result".

### D19 – Output format

**Decision:** two forms – `iso` (machine-readable,
`2027-01-01T07:30:00+09:00`) and `display`
(`2027-01-01 07:30:00 JST (UTC+09:00) [Asia/Tokyo], +1 Tag`). Offsets with a
seconds part (historic LMT, e.g. `+00:53:28`) are printed in full.

**Rationale:** abbreviations like `CST` are ambiguous, so the offset and the
IANA key always stand next to them.

---

## Quality, tests, environment

### D20 – Tests with `unittest`, one file per stage, required cases additionally end-to-end

**Decision:** `test_<stage>.py` tests each stage in isolation with
hand-built inputs. `test_pipeline.py` tests the chaining mechanics with
helper stages as well as the four required cases through the full chain. Test
data are fixed dates from 2026 (past, rules settled) resp. historic cases.

**Rationale:** isolated stage tests cover the edge cases precisely.
End-to-end tests prove the chain passes them through correctly. Fixed past
dates keep the tests deterministic even if future tzdata versions change
rules for coming years (e.g. abolishing summer time in the EU). The
`OSError` branch when loading a zone is not portable to reproduce and is
simulated with `unittest.mock`.

### D21 – Standard library only, Python ≥ 3.11

**Decision:** generics via `TypeVar`/`Generic` (not the 3.12 syntax
`class Stage[In, Out]`), plus `typing.assert_never` (exhaustiveness of the
`match` branches over the policies) and `datetime.UTC`, both from 3.11.

**Rationale:** requirement of the task. Statically checked with
`mypy --strict --python-version 3.11` and `ruff` (both only local as a tool,
no project dependency, no config file in the folder).

### D22 – Language

**Decision:** identifiers in English, comments, docstrings, error messages
and documentation in German.

**Rationale:** English identifiers follow the Python convention and the
standard library. The task and its audience are German-speaking.

### D23 – `demo.py` is demo and mini CLI at once

**Decision:** without arguments, 15 commented scenarios run (exit 0, even
when scenarios deliberately show errors). With arguments, a single timestamp
is converted (exit 1 on domain error).

**Rationale:** `verify.sh` calls `python3 demo.py` without arguments and
expects exit 0. The CLI makes the pipeline tryable without Python code.
`main()` takes `argv`/`out`/`err` as parameters and is thereby testable
without a process start.
