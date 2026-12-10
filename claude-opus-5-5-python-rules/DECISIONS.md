# Decisions

One-shot without follow-up questions: every decision stands here with its
rationale. Ruleset: `~/Projekte/master-rules`, **canon state: 2026-12-09 ·
8607e0a**. Terms follow `GLOSSARY.md` §Time and date (instant, wall-clock
time, calendar date, time of day, duration, calendar step, DST gap, DST
overlap).

## Domain decisions

### E1 — What comes in: wall-clock time plus IANA zone, offset optional

**Decision:** the input is a wall-clock time („what the clock in zone A
shows"), the source zone and the target zone as IANA names. An offset in the
input is allowed. It must match one reading in zone A and selects the
instance in the DST overlap.
**Rationale:** „timestamp in zone A" describes a reading in a named zone, not
a bare instant. Without an offset the text is explicitly interpreted in zone
A; that is domain policy at the boundary, no preset of a parser (core/time
rule 3). The offset is the only way to decide a DST overlap per input instead
of per pipeline; an offset that does not match zone A (e.g. `Z` for Berlin in
July) is rejected instead of reinterpreted.

### E2 — Own grammar instead of `datetime.fromisoformat`

**Decision:** exactly one notation: `JJJJ-MM-TTThh:mm[:ss[.ffffff]]` with
optional `Z` or `±hh:mm`. The separator is only `T`, there is no basic form
(`20261025T1000`), no week date, no whitespace removal, ASCII digits only
(`re.ASCII`). The values are produced directly via `date(...)` and
`time(...)`.
**Rationale:** measured: `fromisoformat("2026-10-25T24:00")` throws a
`ValueError` under Python 3.11.13, 3.12.11 and 3.13.5, while under 3.14.4 it
silently returns 26.10. 00:00. The task says ≥ 3.11; the same input must be
treated equally on all promised versions (master-rules RULES.md
§version requirement: the promised minimum version is authoritative). A
declared notation per boundary is required by core/time rule 3; every further
notation would be an own input channel with own tests (core/testing rule 1).
Side effect: a naive `datetime` is created nowhere, not even transiently
(python/idioms pass 7 rule 1). Prior art (core/design rule 3) was checked in
the prescribed order: the platform has only `fromisoformat` (rejected, see
above), a library is ruled out (standard library only). The reason stands in
one line at the `ParseStage` docstring.

### E3 — What the grammar deliberately rejects

| Input | Reason |
|---|---|
| `2026-10-25` (without time) | A calendar date is not midnight of an instant (core/time rule 1). |
| `…T24:00` | Denotes a day boundary, no reading; the versions treat it differently (E2). |
| `…T23:59:60` | `datetime` knows no leap second. |
| `…-00:00` | RFC 3339 §4.3: „offset unknown". Guessing is forbidden by core/time rule 7. |
| `…+24:00`, `…+01:60` | Outside the offset range of `tzinfo` (strictly below 24 h). |
| Whitespace only | Counts as empty (`EmptyInputError`), not as invalid format. |

### E4 — Valid zones

**Decision:** only names from `zoneinfo.available_timezones()` are allowed,
with exact case. `localtime` and `Factory` are explicitly excluded.
Abbreviations (`CEST`) and offsets (`+01:00`) are not zones.
**Rationale:** measured: `ZoneInfo("localtime")` loads the machine's system
zone and appears in `available_timezones()`. That would carry the machine
zone into the pipeline through a name, which core/time rule 4 rules out.
`Factory` is the IANA placeholder for „no zone set". `posixrules` loads
`ZoneInfo` but does not appear in `available_timezones()` and therefore falls
out. Paths (`../`, absolute) are already rejected by the membership check.
The check is LBYL with domain content („is a place name"), without an
additional `except` for the same failure (python/idioms pass 1 rule 3).

### E5 — DST gap and DST overlap: default „reject"

**Decision:** `GapPolicy.REJECT | SHIFT_FORWARD` and
`OverlapPolicy.REJECT | EARLIER | LATER`, default `REJECT` each. The policy
applies per pipeline (`build_pipeline(...)`), per input the offset decides
(E1). An offset takes precedence over `OverlapPolicy`. A wall-clock time in
the DST gap stays invalid even with an offset, `SHIFT_FORWARD` then does not
apply: the input claims an exact reading that does not exist.
**Rationale:** core/time rule 7 demands that the ambiguity be decided where
it arises, not by the parser's preset. Python assumes `fold=0` and accepts
the DST gap silently. `SHIFT_FORWARD` shifts by the length of the gap
(Berlin `02:30` → `03:30+02:00`, Lord Howe by 30 minutes). It is implemented
via the documented PEP 495 semantics (`fold=0` reads inside the gap with the
offset before the transition), tested with fixed expected values. A backward
option does not exist: there is no use case for it.

### E6 — Determine readings instead of trusting `fold`

**Decision:** `LocalizeStage` forms both `fold` variants, converts them to
UTC and back, and keeps only the variants that yield the same wall-clock
time. The result is 0 (DST gap), 1 or 2 readings (DST overlap), deduplicated
over the UTC value and earliest first.
**Rationale:** this round trip works for every zone and every gap length
(tested with Berlin, Santiago without midnight and Lord Howe with 30
minutes). Deduplication runs in UTC because `==` with the same `tzinfo`
ignores `fold` (python/idioms pass 7 rule 3).

### E7 — Five stages instead of four

**Decision:** parse → localize → convert → verify → format. The task names
four steps; „validate input" is split here between parse (trust boundary)
and localize (anchoring in zone A).
**Rationale:** parse checks text without zone knowledge. Localize makes the
DST decision, has own policies and own error classes and needs the loaded
zone. Merged, one stage would have two reasons to change.

### E8 — Stage contract: `run` = `validate` + `_compute`, type per transition

**Decision:** the abstract base `Stage[In, Out]` has a `@final run()` that
always calls `validate()` first and then `_compute()`. `_compute` is
protected; there is no public way past the check. `Pipeline.then()` accepts
only a stage whose input type matches the output type so far; mypy checks
this. Every transition has its own type. So `FormatStage` accepts only a
`VerifiedConversion`: formatting something unverified fails already in type
checking.
**Rationale:** were the base class removed (deletion test, core/design
rule 1), every stage would have to keep the order itself and could forget
it. The class thus bundles one rule and does not merely pass through. A
convenience function `convert(text, a, b)` deliberately does not exist: it
would only forward `RawInput` and `build_pipeline()` (core/design rule 2).

### E9 — What each stage validates

| Stage | `validate` | Rationale |
|---|---|---|
| Parse | required fields not empty | The content check is the parsing itself („Parse, don't validate", core/design rule 4). Checking beforehand and decoding again afterwards would be „checking before decoding". |
| Localize | value range; gap, overlap and offset resolvable | `_resolve` runs in `validate` and in `_compute`. That is deliberately doubled because the function is pure and cheap. Letting `validate` deliver a result would break the stage contract. |
| Convert | source value and instant inside the convertible range | Otherwise a raw `OverflowError` from `astimezone` would occur instead of a typed error. |
| Verify | target zone = requested zone; same instant (in UTC); reading = display of the zone | Checks the result of the previous stage and is testable with hand-built `ConvertedTime`. Proven in the chain with a deliberately wrong convert stage. |
| Format | zone has an IANA name | An output for humans names its zone (core/time rule 3). `ZoneInfo.from_file` returns `key = None`; typeshed types `key` as `str`. |

### E10 — Value range 0001-01-02 to 9999-12-30

**Decision:** values with a date outside this range are rejected by Localize
(wall-clock time) resp. Convert (source value and instant) with
`DateRangeError`.
**Rationale:** every offset is strictly below 24 h, so one day of distance to
`date.min`/`date.max` keeps every conversion inside the representable range.
Computing exactly per zone would mean converting first and then catching the
overflow. The rule is deliberately conservative and irrelevant for real
data.

### E11 — Output: RFC 9557 for humans, RFC 3339 with `Z` for the instant

**Decision:** `source` and `target` are written as
`2026-10-25T02:30:00+01:00[Europe/Berlin]` (RFC 9557: RFC 3339 timestamp plus
IANA zone in brackets), `instant_utc` as `2026-10-25T01:30:00Z`. Fractional
seconds appear only when present (`isoformat`, RFC 3339 allows that).
**Rationale:** core/time rule 3: an output for humans carries the offset of
a named zone and names the zone; an instant has canonically `Z`. The target
alone would be ambiguous because `01:30` occurs twice in New York on 01.11.
Only offset and zone together make them unique. For the combination there is
a standard, RFC 9557, instead of a house notation.

### E12 — `day_shift` is a distance of calendar dates, no duration

**Decision:** `day_shift = target.date() - source.date()` from the
wall-clock data in zone A and zone B. Values from −2 to +2 occur (Pago Pago →
Kiritimati: +2).
**Rationale:** a calendar date from an instant arises only in a named zone
(core/time rule 5); here exactly source and target zone. Computed from UTC
data the value would be wrong; a mutation probe confirms the tests catch
that.

### E13 — No clock

**Decision:** the pipeline never asks for „now", takes no clock and does not
read the process zone.
**Rationale:** no stage makes a decision that depends on „now". core/time
rule 8 and python/idioms pass 7 rule 4 therefore never come into play.

### E14 — Error signal: exceptions with attributes, no Result type

**Decision:** the task allows exception or Result type; chosen is the
hierarchy `PipelineError` → nine concrete classes. Each carries `stage` and
its domain values as attributes (`field`, `value`, `offsets`, `valid`,
`check` …). The message text is German.
**Rationale:** python/idioms pass 4 rule 1 (exceptions are the only error
signal) and rule 2 (context in attributes, not only in the text). Caught
tight: in `ParseStage` only the `ValueError` of the constructors, translated
with `raise … from err`. `demo.py` catches only `PipelineError` at the edge
of the work unit, shows the rejection and ends with exit 1 when the course
does not match the expectation (core/process rule 19). There is no
`except Exception` anywhere.

## Ruleset: applied, deviated, not applicable

### core/time.md

| Rule | Status | Implementation |
|---|---|---|
| 1 One kind, one representation | applied | One type per transition; `WallClockTime` (calendar date + time of day without zone), from Localize an aware `datetime` in an IANA zone; a calendar date never becomes midnight (E3). |
| 2 Storing an instant | not applicable | `Applies when: persistent data`; nothing is stored. |
| 3 Boundary with offset | applied | Input without offset is explicitly interpreted in zone A, with offset it is checked (E1); output in a declared notation (E11). Contract tests: `test_parse_stage`, `test_format_stage`. |
| 4 Process zone UTC | **deviation, declared** | A script does not rewrite its caller's process zone (`os.environ["TZ"]` in `demo.py` would be a side effect). The goal of the rule („every path interprets alike") is instead proven directly: `ProcessZoneIndependenceTest` computes under four process zones and demands identical results; a mutation that reads the process zone turns exactly this test red. The session zone of a database does not apply. |
| 5 „Today", day boundaries | applied | No „today"; `day_shift` from the named zones (E12); day without midnight (`America/Santiago`) tested; there are no intervals. |
| 6 duration ≠ calendar step | applied | The reshape is pure time axis (`astimezone`), there is no `timedelta` arithmetic on zone values. Where tests measure distances, they run via UTC. |
| 7 Ambiguous wall-clock time | applied | E5/E6; tests for DST gap and DST overlap at the input and in the target zone. |
| 8 Time source | not applicable | E13. |

### core/time-storage.md

Not applicable: a reference to database time types, and the program has no
database. It was checked whether their lesson holds without a database: zone
and offset are never „read back" from a text with offset (E1, E11).

### python/idioms.md

| Pass | Status | Implementation |
|---|---|---|
| 1 EAFP/LBYL, `is None` | applied | `.get` for the exclusion list (absence is the normal case there); `0 if second is None else int(second)` instead of `or`; the zone check is LBYL with domain content (E4). |
| 2 `match` | applied | `match` with `assert_never` over `GapPolicy` and `OverlapPolicy`; the number of readings (open `int`) via `if`. |
| 3 Data handling | partially | pydantic at the boundary is **not applicable** because only the standard library is allowed; `ParseStage` takes over the boundary by hand. Core: `dataclass(frozen=True, slots=True)`, `tuple` instead of `list`, `__post_init__` checking only. |
| 4 Exceptions | applied | E14. |
| 5 Comprehensions, 6 Guard Clauses | applied | At most one `for` and one filter; preconditions up top. |
| 7 Time | applied | G1: no naive `datetime` (E2); G2: no `timedelta` on `ZoneInfo` values; G3: comparisons and deduplication in UTC; G4: not applicable (E13); G5: a text without offset is explicitly interpreted; G6: not applicable (no database). |

### python/quality.md, python/stack.md, python/testing.md

- **Ruff:** applied with the positive list from python/quality in
  `pyproject.toml`; exceptions with rationale at the entry. `ASYNC` missing
  (`Applies when: async surface`), `PT` missing because the task requires
  `unittest` and `PT009` would flag every `self.assertEqual`. `T201` exempted
  for `demo.py` only. Ran: Ruff 0.16.8, `ruff check` and `ruff format
  --check` without findings.
- **mypy strict:** applied, `python_version = "3.11"`, plus the
  `enable_error_code` list of the canon. Ran: mypy 2.4.1 (`uvx --offline
  mypy .`), 18 files without findings.
- **ty, deptry, import-linter, pip-audit:** not applied. ty is not installed
  locally. deptry and pip-audit presuppose dependencies, of which there are
  none here. import-linter has `Applies when: multi-package layering`.
- **Gate runner `check.sh` and `just`:** not created. The task prescribes the
  entry points, and `verify.sh` is the existing runner (may not be changed).
  The static commands stand in the README.
- **python/stack (uv, `[project]`, src layout, hatchling, `.python-version`):**
  not applicable. The task requires `python3 demo.py` and
  `python3 -m unittest discover` without installation and without
  dependencies; `unittest discover` finds tests only in the folder itself.
  `pyproject.toml` therefore contains only tool configuration. Python ≥ 3.11
  instead of ≥ 3.12 because the task prescribes it; ran on 3.11.13, 3.12.11,
  3.13.5 and 3.14.4.
- **python/testing (pytest, markers, test intent, expected failure,
  test-history gate, pytest-timeout, mutmut):** not applicable, because the
  task prescribes `unittest` and a one-shot has no test-commit workflow.
  As a substitute, one **hand mutation** ran once: 21 targeted defects in a
  copy (policy swapped, check removed, process zone read, `re.ASCII` removed
  …), all 21 caught by the suite. That is not a gate; the measurement holds
  for this state.

### core/testing.md

| Rule | Status | Implementation |
|---|---|---|
| 1 Green question | applied | Asked for every check: „What makes the test green without the requirement being met?" Found gaps were closed: (a) a test that only checked „does not throw" now checks the date; (b) the process-zone test has a counter-check that the zone switch works; (c) verify is proven in the chain with a wrong convert stage, not only standalone; (d) the range check in convert is tested separately for source value and instant. Input channels: input with and without offset each have positive and negative cases. |
| 2 Acceptance criterion ↔ test | applied | Table „required cases → tests" in the README. |
| 3 Red for the right reason | applied | Every negative test checks class **and** attributes (`field`, `value`, `check`, `offsets` …), not only that something was thrown. |
| 4, 5 test intent, expected failure | not applicable | Presuppose the test-commit workflow and the pytest plugin. |
| 6 Type and value | applied | Outputs are compared as exact strings, return types are checked by mypy strict. |
| 7 Mark slow tests | not applicable | All 61 tests run in under 0.1 s without infrastructure. |
| 8 git in tests | not applicable | No test starts git. |

### core/design.md, core/process.md

- **design rules 1/2 (deletion test, no pass-through):** applied, E8.
- **design rule 3 (prior art):** applied, `zoneinfo` from the platform,
  RFC 3339/9557 as notation; a custom build only for the parser (E2).
- **design rule 4 (trust boundary):** applied; `ParseStage` is the only
  boundary, behind it no raw text is interpreted anymore.
- **process rules 12/13 (comments):** applied, comments only where they
  prevent a wrong change.
- **process rules 18/19 (discard errors, broad catch):** applied, E14.
- **process rule 5 (no doc paths in code):** applied; code and tests name the
  reason themselves, the mapping to the canon stands only in this file.
- **process rules 1–4, 6–11, 14–17, 20 (just, commit gates, git, CI,
  deployment, env, UI, mandatory changes, dangerous actions, threat model):**
  not applicable for a single script without repository workflow, deployment
  and UI. A commit was not commissioned.

### Remaining parts of the ruleset

- **Non-negotiable 1 (containerised tooling):** deviation, declared. The task
  prescribes `python3` on the host. Ruff (binary) and mypy (uv cache,
  offline) also ran on the host, only as development checks.
- **Non-negotiable 7 (language rule):** applied, English identifiers, German
  docstrings, comments and messages. The glossary terms were taken over as
  identifiers (`instant`, `wall_clock`, `calendar_date`, `time_of_day`);
  „timestamp" alone is avoided.
- **methods/strategic-ddd.md:** not applicable, a single small context.
- **php/\*:** not applicable (Python).
