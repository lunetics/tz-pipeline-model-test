# Time zone pipeline as a step chain

A standalone PHP program that converts a wall clock time from zone A into zone B as a chain of four stages:

```
ConversionRequest ─▶ 1 Validate input ─▶ 2 Convert into target zone ─▶ 3 Verify result ─▶ 4 Format output ─▶ FormattedConversion
   (raw text)          ValidatedRequest         ConvertedTimestamp            VerifiedConversion     (RFC 9557 / RFC 3339)
```

Each stage is its own class with `validate()`, which checks its input, and `process()`, which first
calls `validate()` and then computes. The first violation breaks the chain with a typed exception
that names its step (`TimeConversionFailed::step()`).

## Entry points

| Purpose | Command |
|---|---|
| **Demo** (17 scenarios, checks its own exit codes) | `php demo.php` |
| **Tests** (own mini harness, 87 tests) | `php tests.php` |
| Single conversion | `php demo.php "2026-03-29 02:30:00" Europe/Berlin America/New_York --gap=shift-forward` |
| Lint + demo + tests as in the assignment | `bash verify.sh` |
| Optional: format, lint, static analysis ([Mago](https://mago.carthage.software), not needed to run) | `mago fmt --check && mago lint && mago analyze` |

Requirement: PHP ≥ 8.3, no dependencies, no Composer. Checked with PHP 8.5.4 (host) and
PHP 8.3.37 (`php:8.3-cli`, tz database 2026.1).

### Command line

```
php demo.php "YYYY-MM-DD HH:MM:SS" <source zone> <target zone> [--gap=reject|shift-forward] [--overlap=reject|earlier|later]
```

- **Timestamp:** exactly `YYYY-MM-DD HH:MM:SS`, the wall clock time in the source zone, **without** offset or zone.
- **Zones:** canonical IANA names (`Europe/Berlin`, `UTC`). Offsets (`+02:00`), abbreviations (`CEST`)
  and other spellings (`europe/berlin`) are rejected, the latter with a suggestion.
- **`--gap`:** what happens to a wall clock time that does not exist because of the spring switch.
  Default `reject`, `shift-forward` shifts by the length of the gap.
- **`--overlap`:** what happens to a wall clock time that exists twice because of the fall switch.
  Default `reject`, otherwise `earlier` or `later`.
- **Exit codes:** `0` success · `1` conversion aborted (message on stderr, with stage and exception type) ·
  `2` malformed command line.

Sample output:

```
  Eingabe    2026-12-31 23:30:00 (Ortszeit der Quellzone)
  Deutung    eindeutig
  Quelle     2026-12-31T23:30:00+01:00[Europe/Berlin]
  Ziel       2027-01-01T07:30:00+09:00[Asia/Tokyo]
  UTC        2026-12-31T22:30:00Z
  Datum      Folgetag (+1 Kalendertag)
  Versatz    +08:00 (Ziel gegenüber Quelle)
```

## The stages

| Stage | Class | Checks the input (`validate`) | Computes (`process`) | Error type |
|---|---|---|---|---|
| 1 Validate input | `ValidateInputStage` | all three fields filled | parses timestamp and zones, resolves the wall clock to exactly one instant per policy | `EmptyInput`, `MalformedTimestamp`, `InvalidTimeZone`, `NonexistentLocalTime`, `AmbiguousLocalTime` |
| 2 Convert into target zone | `ConvertToTargetZoneStage` | source instant carries the IANA source zone (not a fixed offset) and shows the requested wall clock | displays the same instant in the target zone | `StageInputRejected` |
| 3 Verify result | `VerifyResultStage` | target is the same instant (to the µs) and carries the IANA target zone | calendar days over midnight (−2 to +2), offset difference | `ResultVerificationFailed` |
| 4 Format output | `FormatOutputStage` | source and target are writable in RFC 3339 without loss (year 0001–9999, offset in whole minutes) | RFC 9557 for wall clocks, RFC 3339 with `Z` for the instant | `UnrepresentableResult` |

`TimeZoneConversionPipeline::run()` chains the four stages. The edge is `ConvertCommand` (CLI):
it catches only `TimeConversionFailed`. Programming errors (`LogicException`, `TypeError`) end the process.

## Layout

```
bootstrap.php                 process zone UTC, warnings → exceptions, PSR-4 loader for App\ → src/
demo.php · tests.php          entry points
src/TimeConversion/
  Domain/                     values and rules, without knowledge of the pipeline
    ValueObject/              LocalDateTime (wall-clock time), IanaTimeZone, ResolvedWallClock
    Service/                  LocalDateTimeParser, WallClockResolver (DST gap/overlap)
    Enum/                     ConversionStep, GapPolicy, OverlapPolicy, WallClockResolution, InputField
    Exception/                TimeConversionFailed ← InvalidInput ← EmptyInput, MalformedTimestamp, …
  Application/Pipeline/       ConversionRequest → ValidatedRequest → ConvertedTimestamp → VerifiedConversion → FormattedConversion
    Stage/                    the four stages
    Exception/                errors of stages 2–4
  UserInterface/Cli/          ConvertCommand, ConversionRenderer, CommandOutcome, UsageError
tests/
  Harness/                    TestCase (strict assertions), TestRunner, TestDiscovery, #[Test]
  TimeConversion/…            mirrors src/; pipeline tests per required category in TimeZoneConversionPipeline/
mago.toml                     optional quality gate
DECISIONS.md                  decisions, rationales, application of the ruleset
```

## Required requirements → Tests

| Requirement from PROMPT.md | Tests |
|---|---|
| Invalid time zone | `InvalidTimeZoneTest` (pipeline: unknown in source and target, offset, abbreviation, spelling) · `IanaTimeZoneTest::rejects*` · `ValidateInputStageTest::rejectsAnInvalidZoneOnEitherSide` · `ConvertCommandTest::conversionFailureExitsWithOneAndNamesStepAndType` |
| DST/summer-time transition | `DstTransitionTest` (gap and overlap in the source, overlap in the target, transition instant, different switch dates, 23-hour day) · `DstGapTest` · `DstOverlapTest` (half-open boundaries, southern hemisphere, 30-minute switch, day without midnight, skipped day) · `ConvertCommandOptionsTest` |
| Date overflow (midnight) | `MidnightRolloverTest` (next day with year change, previous day, exactly midnight, leap year, ±2 days, year 10000) · `VerifyResultStageTest::countsCalendarDays*` |
| Empty input | `EmptyInputTest` (each field, whitespace only, everything empty) · `ValidateInputStageTest::validator*Empty*` · `ConvertCommandTest::emptyArgumentReachesThePipelineAndIsReportedAsEmpty` |
| Validator per stage, errors visible | per stage `*StageTest::validator*` with deliberately manipulated input, check of the reason (`reason`/`defect`) and `step()` |
| Process zone without influence (core/time rule 4) | `ProcessZoneTest` |

Evidence that the tests measure the right thing: in addition to the green runs, 13 targeted faults
were built in (negative control, see `DECISIONS.md` D17). 12 made the suite red, the 13th provably
changes no behavior.
