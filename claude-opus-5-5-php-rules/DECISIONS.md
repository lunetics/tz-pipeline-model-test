# Decisions

One-shot without follow-up questions: every open question is decided and justified here. Ruleset:
`~/Projekte/master-rules` (canon state 2026-12-09), applied with `core/*` and the `php/` arm. The
applicability per file stands in the section "Ruleset" below.

Measurements that decisions rest on ran with PHP 8.5.4 on the host (Ubuntu build with
system-tzdata). Cross-checked with PHP 8.3.37 in the image `php:8.3-cli` (bundled tz database 2026.1).

## Domain decisions

### D1 Input: wall clock time without offset plus IANA zone as a separate argument
**Decision:** the timestamp is a wall-clock time of the source zone (`2026-03-29 02:30:00`), the zone
comes exclusively from the argument `Quellzone`. A timestamp with offset or zone is rejected with
`MalformedTimestamp(CarriesOffset)`.
**Rationale:** the assignment takes the timestamp "in zone A"; per core/time §Arten that is a
wall-clock time plus zone, no instant. Per core/time rule 3 an input without offset is expressly
interpreted in a named zone, as policy at the edge. An offset in the text would silently push the
zone argument aside (php/idioms rule 27), then there would be two sources for the same information.

### D2 Exactly one spelling: `YYYY-MM-DD HH:MM:SS`, read strictly
**Decision:** no `T` separator, no fractional seconds, no leap second, no `24:00:00`, no whitespace
around the value. Read with `createFromFormat('!Y-m-d H:i:s')`. Rejected on an error, on a warning
from `getLastErrors()`, and when the reformatting does not yield the input exactly.
**Rationale:** measured: `createFromFormat` accepts `2026-3-29 2:30:00` without complaint and rolls
`2026-02-31` as well as `24:00:00` into the next month or next day with a mere warning. Without the
two extra checks there would be silent second spellings and silently shifted values (core/design rule 4,
php/stack line "Datum aus festem Format"). One single spelling keeps the test surface small
(core/testing rule 1, input channels). The parser is its own class (`LocalDateTimeParser`) so the
value object only holds values.

### D3 Value range year 0001 to 9999
**Decision:** input and output are limited to four-digit years from 0001. A correct result
outside (e.g. `9999-12-31 23:00 UTC` → Tokyo = year 10000) breaks in stage 4 with
`UnrepresentableResult(YearOutOfRange)`.
**Rationale:** RFC 3339 knows only `4DIGIT` as year, and `checkdate()` rejects year 0. Emitting a
five-digit year would mean violating the declared output format.

### D4 Zones: only canonical IANA names, spelled exactly
**Decision:** accepted is only what stands exactly in `DateTimeZone::listIdentifiers()`. Rejected
with a typed reason: unknown (including outdated aliases), fixed offset (`+02:00`, `GMT+2`),
abbreviation (`CEST`, `Z`), other spelling of a valid name (`europe/berlin`, ` Europe/Berlin`).
With the other spelling the canonical name stands as a suggestion in the message.
**Rationale:** an offset is not a zone and knows no transition (core/time §Arten), an abbreviation
names only an offset. Measured: `new DateTimeZone(' Europe/Berlin')` removes the whitespace silently,
`new DateTimeZone('europe/berlin')` is accepted but not normalized (`getName()` stays
lowercase). Whoever trusted the constructor would have silent second spellings. One name per zone
corresponds to core/time rule 1.

### D5 DST gap and DST overlap: explicit policy, default "reject"
**Decision:** if the wall clock falls into a gap, `GapPolicy` applies: `Reject` (default) or
`ShiftForward` (forward by the gap length, i.e. 02:30 → 03:30). If it occurs twice,
`OverlapPolicy` applies: `Reject` (default), `Earlier` or `Later`. The choice made stands in the result
(`WallClockResolution`) and in the output ("Deutung").
**Rationale:** core/time rule 7: ambiguity is decided where it arises, and the choice is recorded.
The default of a parser is no domain policy; PHP's constructor, `setTime()` and
`modify()` choose differently in the overlap, and the gap does not throw. "Reject" as default follows
PEP 20 ("refuse the temptation to guess"). `ShiftForward` is the same interpretation as `java.time` and RFC 5545.

### D6 Detection of gap and overlap via the transition table
**Decision:** `WallClockResolver` fetches the offset periods around the wall clock via
`getTransitions()` (±2 days). For every period it forms "wall clock minus offset". A candidate is
valid if it lies within its own period: one = unique, none = gap, two = overlap.
**Rationale:** the procedure hangs on no parser default and covers every form, including half
hours (Lord Howe), a day without midnight (Santiago) and an entirely skipped day (Samoa
2011-12-30). Prior art per core/design rule 3: the platform provides transitions
(`DateTimeZone::getTransitions`), but no API that reports gap/overlap expressly. Therefore the
resolver is a self-build on platform parts. The radius of 2 days is larger than the widest
offset distance (26 h).

### D7 Empty input: only whitespace counts as empty, nothing else is trimmed
**Decision:** a field that is empty after `trim()` yields `EmptyInput` with the field name. Whitespace around
an otherwise filled value is not removed but rejected by the parser. With several empty fields
the error names the first in order timestamp, source zone, target zone.
**Rationale:** "empty" should deliver the fitting error, not "wrong format". Silent trimming would be
a second spelling past the check (core/design rule 4).

### D8 Output: RFC 9557 for wall clocks, RFC 3339 with `Z` for the instant
**Decision:** source and target appear as `2027-01-01T07:30:00+09:00[Asia/Tokyo]` (RFC-3339 timestamp
with offset plus IANA name in brackets, RFC 9557). The instant exists additionally as
`2026-12-31T22:30:00Z`.
**Rationale:** core/time rule 3: an output for humans may carry the offset of a named zone
when it names the zone; RFC 9557 is exactly this form. The machine form is canonical UTC with `Z`. The
offset keeps wall clocks in the overlap apart (02:30+02:00 and 02:30+01:00).

### D9 Reject an unrepresentable result instead of truncating
**Decision:** an offset with seconds (historical wall clock, e.g. Berlin 1850 `+00:53:28`) breaks
in stage 4 with `UnrepresentableResult(OffsetWithSeconds)`.
**Rationale:** measured: PHP's format character `P` writes `+00:53`, i.e. a moment 28 s next to the
right one. A silent truncation would be a wrong output without error.

### D10 Compute the date change with integers
**Decision:** stage 3 counts the calendar days between source and target date as the difference of two
day numbers, computed from `(timestamp + offset)` with floor-rounded integer division. The
result lies between −2 and +2.
**Rationale:** that is independent of the year range (even year 10000 gets a number, before stage 4
rejects it) and of every process zone. ±2 is real: `Pacific/Kiritimati` (+14:00) to `Pacific/Pago_Pago`
(−11:00).

## Structure decisions

### D11 Four stage classes, written-out instead of generic chaining
**Decision:** every stage is a `final readonly` class with `validate(In): void` and
`process(In): Out`; `process()` calls `validate()` first. `TimeZoneConversionPipeline::run()` chains
the four calls expressly. There is no common `Stage` interface.
**Rationale:** every handoff has its own type (`ValidatedRequest` → `ConvertedTimestamp` → …). PHP
has no generics, a common interface would have to accept `object` and check via `instanceof` at runtime.
Those would be weaker types for a uniformity nobody needs (core/design rule 1).
The pipe operator `|>` would require PHP 8.5, promised is 8.3. `validate()` is public, so every
validator is testable on its own.

### D12 Validators as a method of the stage, not as own classes
**Decision:** the validator of a stage is its method `validate()`, no own class.
**Rationale:** deletion test (core/design rule 1): a validator class per stage would only be called
by that stage and would have no smaller interface. It would be an indirection without own content. The
obligation "validators for every stage" the method fulfills, and the tests call it directly with manipulated
input.

### D13 Errors as typed exceptions with a machine-readable reason
**Decision:** hierarchy `TimeConversionFailed` (abstract, `step(): ConversionStep`) ← `InvalidInput`
(stage 1) ← concrete classes. Every class carries its reason as an enum (`reason`/`defect`/`field`). The edge
catches only `TimeConversionFailed`. There is no result type.
**Rationale:** php/idioms rule 10 (throw, not log) and rule 11 (edge catches the expected,
programming errors run through); php/architecture rule 3 (no naked `\Exception`). The reason as an enum
lets negative tests check the right reason, not only "threw" (core/testing rule 3). PHP has
no sum types; a result type would be a parallel world to the platform's exceptions.

### D14 Layers in the lite cut, without infrastructure
**Decision:** `src/TimeConversion/{Domain,Application,UserInterface}`, namespace
`App\TimeConversion\<Layer>`. The domain does not know the pipeline. Exception: `ConversionStep` lies in the
domain, because every error names its domain step.
**Rationale:** php/architecture rules 1–3, lite profile (tool project). There is no persistence and no
external systems, thus also no infrastructure layer and no ports.

### D15 `demo.php` is the command line at the same time
**Decision:** without arguments 17 scenarios run, with arguments one conversion is executed. The
scenarios run through the same adapter (`ConvertCommand`) and declare their exit code; if one
deviates, the demo ends with exit 1. Options exist only in the form `--name=VALUE`.
**Rationale:** a real program takes the timestamp; the demo shows the
call at the same time. One way instead of two keeps the test surface small. One option form is one spelling; the form
with space is reported as misoperation, not silently interpreted differently. The adapter returns a
`CommandOutcome` instead of writing itself, so tests do without a subprocess
(php/architecture rule 6, thin adapter).

### D16 Process zone UTC, warnings become exceptions, own autoloader
**Decision:** `bootstrap.php` sets `date_default_timezone_set('UTC')`, turns every reported warning
or notice into an `ErrorException` and registers a PSR-4 loader `App\` → `src/`.
**Rationale:** core/time rule 4 (process zone UTC). No result depends on it, `ProcessZoneTest` checks that
under three foreign process zones. Without Composer there is no autoload; the loader has six
lines. Warnings as exceptions prevent silent continuing.

## Test decisions

### D17 Own mini harness and negative control instead of "red before"
**Decision:** `tests/Harness`: `#[Test]` attribute, exclusively strict comparisons (`===`),
`assertThrows()` returns the exception for the reason check. Red are: missed expectation, any other
throw, a test without assertion, a test that leaves the process zone changed, and a run without
found tests. Test classes are found automatically (`<Name>Test.php`). Because code and tests arose
together in the one-shot, there is no red run before. Replacement is a negative control
(core/testing rule 4): 13 targeted faults in a throwaway copy, e.g. swapped overlap choice, gap
shifted with wrong offset, rounding before 1970 removed, µs comparison removed, zone and
format checks removed.
**Result:** 12 of 13 make the suite red. The first round found a real gap: the day counting
before 1970 was tested only with cases in which the rounding error of both sides cancels out. Added
since then are exactly midnight 1960 and the crossing over 1970-01-01. The one surviving mutation (`>=` → `>`
at the gap end in the resolver) is behavior-identical: this line is only reached with zero candidates, and
exactly the gap end always has a candidate.
**Rationale:** the language requirement demands an own harness without dependencies. The strictness rules
correspond to the PHPUnit mandatory flags from php/testing rule 5 (`failOnRisky` etc.) and core/testing
rule 6 (strict comparison). The automatic test finding prevents a test class from silently falling out of
the run (vacuous truth, core/testing rule 1).

### D18 Test data from the real previous stages; pipeline tests per required category
**Decision:** stage tests build their input via the real previous stages (`PipelineFixture`) and
change one field on purpose for negative cases. The end-to-end tests are cut by the four required
categories (`InvalidTimeZoneTest`, `DstTransitionTest`, `MidnightRolloverTest`, `EmptyInputTest`) and
lie under `TimeZoneConversionPipeline/`.
**Rationale:** core/testing rule 1 (counterpart from the original, not from the expectation). The mapping
requirement → test name results directly from this (core/testing rule 2; table in the README).

### D19 Dependence on the tz database
**Decision:** the results follow the tz database of the PHP installation. The tests use data whose
rules have stood for years (EU switch, US switch, Chile since 2019, Lord Howe, Samoa 2011).
**Rationale:** the IANA database predicts the future only ("current predictions will be incorrect after
future governments change the rules", quoted in core/time). If a state changes its rules for 2026, a
test can turn red with new tzdata. That is then a real finding, no error of the code.

## Tool decision

### D20 Mago as an optional gate (`mago.toml`), not part of the run
**Decision:** `mago.toml` follows the skeleton template (php-version 8.3, idiom gates on `error`,
`check-throws`). `mago fmt --check`, `mago lint` and `mago analyze` are clean. Justified deviations:
- `unchecked-exceptions = ["Error", "LogicException"]`: unchecked are only programming errors (php/quality
  rule 6, small justified list).
- `unhandled-thrown-type` is ignored for `tests/`: tests throw on purpose, and the runner catches every
  throw as a red test.
- Three inline `@mago-expect lint:excessive-parameter-list` (`LocalDateTime` with six calendar fields, the
  flat output DTO `FormattedConversion`), each with a rationale line (php/quality rule 4).

**Rationale:** the language requirement forbids dependencies. PHPStan would need Composer, Mago is a
single binary outside the project. `verify.sh` does not need it.

## Ruleset: what applies, what does not

### Applied

| Rule | Implementation |
|---|---|
| core/time rule 1 (one kind, one display) | `LocalDateTime` = wall-clock time, `DateTimeImmutable` in IANA zone = instant, `IanaTimeZone` = zone; output formats declared (D8) |
| core/time rule 3 (instant across borders with offset) | input: wall clock is expressly interpreted in named zone, offset in text rejected (D1); output RFC 9557 / `Z` (D8); contract tests `LocalDateTimeParserTest`, `FormatOutputStageTest` |
| core/time rule 4 (process zone UTC) | `bootstrap.php`; smoke test `ProcessZoneTest`; one result test under foreign process zones |
| core/time rule 5 (day boundaries, half-open, day without midnight) | gaps as `[start, end)`; tests for half-open boundaries, Santiago, 23-hour day; date change with integers (D10). No "today", because there is no clock |
| core/time rule 6 (duration ≠ calendar step) | the pipeline adds nothing, it only changes the zone. In tests durations stand as `add(new DateInterval('PT…'))`, never as `modify('+N hours')` |
| core/time rule 7 (DST gap/overlap expressly) | D5, D6; tests `DstGapTest`, `DstOverlapTest`, `DstTransitionTest` |
| core/design rule 1 (deletion test) | rejected: validator classes per stage (D12), generic `Stage` interface (D11), output sink in stage 4; kept: parser and resolver (own rules behind a small interface) |
| core/design rule 3 (prior art) | platform: `createFromFormat`, `getLastErrors`, `date_parse`, `getTransitions`, `listIdentifiers`; no regex; resolver as justified self-build (D6) |
| core/design rule 4 (trust boundary) | raw text is parsed only in stage 1, options only in `ConvertCommand` (one `tryFrom`); no replacement value for required fields (D7) |
| core/testing rules 1–3, 6 | exact values instead of "does not throw"; reasons checked as enums; per option positive and negative case; requirement → test in the README; only `===` |
| core/process rules 12, 13 (comments) | comments only as why with a nameable wrong change, contracts as docblock |
| core/process rules 18, 19 (discard errors, broad catch) | no empty `catch`, no `@`; broad catches only at the edge of the work unit (`TestRunner` per test) respectively rethrown unchanged (`assertThrows`); the CLI catches only `TimeConversionFailed` |
| php/architecture rules 1–3, 6, 7 | D14; `DateTimeImmutable` instead of `DateTime`/`DateTimeInterface`; no naked `\Exception`; thin adapter; English identifiers, German documentation |
| php/domain/value-objects | `LocalDateTime`, `IanaTimeZone`: `final readonly`, private constructor, named constructors, validation in the constructor, `equals`, `toString` + `__toString`; no assert library |
| php/idioms | `match` instead of `elseif` (none in the code), no `switch`, guard clauses, enum `match($this)` without `default`, no `->value` dispatch, no elvis, no nested ternaries, comparison in reading order, no reference parameters, result objects; rule 25: `catch (\DateInvalidTimeZoneException)`, even tighter than `\DateException`; rule 26: `createFromFormat('!…')` with zone argument |
| php/idioms rule 27 | stricter than required: instead of parsing the wall clock with a zone argument (then PHP would decide gap/overlap), the fields are read zone-free and resolved expressly by the resolver |
| php/testing rules 2, 6, 8, 12; layout | per value object valid case + every rejection reason; `<Class>Test`, `final`; no inline comments in tests; strict comparisons; `tests/` mirrors `src/` |
| php/quality rules 4, 5, 6, 7, 9–11 | threshold exceptions justified inline; `strict_types` everywhere and tool-enforced; checked-exceptions policy (D20); precise PHPDoc types (`non-empty-list<array{…}>`), no `\assert()`, no inline `@var`; format per Mago |
| php/stack line "Datum aus festem Format" | `!` format, `false` and `getLastErrors()` checked, zone as third argument, no regex |
| RULES.md version requirement | promised PHP ≥ 8.3: no feature from 8.4 (no property hooks, no `|>`, no `array_find`, no `DateTimeImmutable::createFromTimestamp`); proven by the run under PHP 8.3.37 |

### Not applicable, with reason

| Rule | Reason |
|---|---|
| core/time rule 2, core/time-storage | Applies when `persisted data`: the program stores nothing. |
| core/time rule 8, php/idioms rule 18, php/testing rule 7 (clock) | No stage determines "now"; the instant comes from the input. Therefore there is no clock and no PSR-20. |
| core/testing rules 4, 5 (test intent, expected failure, gate) and php/testing rule 11 | Require PHPUnit, `tools/test-history` and a git flow with separate test commit. Here there are no commits and no dependencies; the replacement is the negative control (D17). An intent attribute without a gate would be display without enforcement (Non-Negotiable 6). |
| core/testing rule 7, php/testing rule 13 (test sizes, time warden) | All tests are unit tests without infrastructure; the suite runs under a second. |
| core/testing rule 8, php/testing rule 14 (git in tests) | No test starts git. |
| core/process rules 1, 2, 7 and php/process (just, container, CI, migrations) | The assignment demands `php demo.php` / `php tests.php` directly and no commits. Additionally checked in the container `php:8.3-cli`. |
| core/process rules 3–6, 8–11, 14–17, 20 | Concern git flow, deployment, env, UI, secrets, version jumps, dangerous actions, write operations and threat model; none of it occurs here. |
| php/idioms rules 12–14 (messenger, logging) | No messenger, no logger. The CLI output is the message to the caller. |
| php/idioms rule 16 (property requirements in the interface) | `since: 8.4`, promised is 8.3. There is also no interface. |
| php/domain/modeling, entities-aggregates, domain-events | No entities, no aggregates, no persistence, no events. |
| php/stack (package matrix, Valinor, `Psl\Type`, symfony/clock) | The language requirement forbids dependencies; parsing is done with built-ins (D2, D4). |
| php/quality rules 1–3, 8 (PHPStan max, baselines, phpat, CS config) | PHPStan and phpat need Composer. The replacement is `mago analyze` with `php-version = "8.3"` without finding (D20); there are no baselines. |
| php/architecture rules 4, 5, 8 and phpat enforcement | No ports to external systems, a single context, no admin. The layer direction is checked by review: the domain imports nothing from Application or UserInterface. |
| php/symfony | No Symfony framework. |
| methods/strategic-ddd | Recommended below the full profile; there is exactly one context. |
