# Decisions

The task was explicitly to be solved without follow-up questions. Every open
question was therefore decided independently. Each entry below gives the
**decision** and its **rationale**.

---

## Architecture

### D1 – Four stages, each its own final class with the same shape
**Decision:** `InputValidationStage`, `ZoneConversionStage`,
`ResultVerificationStage` and `OutputFormattingStage` are all built the same
way:

- `public validate(In): void`: (b) validates the input and throws a
  stage-specific exception.
- `private compute(In): Out`: (a) the computation. It assumes a successful
  validation.
- `public apply(In): Out`: calls `validate()` and then `compute()`.

**Rationale:** This makes the requirement "computation + validation per
stage" directly visible in the code. `compute()` is private so nobody can
bypass the validation. `validate()` is public so it can be tested in
isolation.

### D2 – Explicit, statically typed chaining instead of a generic stage list
**Decision:** `TimezonePipeline::run()` calls the four stages one after
another. The output type of one stage is the parameter type of the next.
There is no `array_reduce` over a `list<Stage>`.

**Rationale:** PHP has no generics. A common `Stage` interface would have to
accept and return `mixed` or `object`. Type errors would then only surface at
runtime, and every stage would need `instanceof` checks. With the explicit
chain, a miswired pipeline cannot even be built, and a static analyzer can
check every transition. The stages remain independent, interchangeable
units.

### D3 – Each stage validates its own input, even when the previous stage already guarantees it
**Decision:** Example: stage 2 checks again whether the zones are
rule-based IANA zones, even though stage 1 already ensured that.

**Rationale:** The stages and the DTOs are public. Each stage can therefore
be called individually and fed with hand-built inputs, and that is exactly
how it is tested. A stage that relies on its predecessor would not be safely
usable on its own. The task also explicitly requires validators for *every*
stage.

### D4 – DTOs are `final readonly` and do not validate themselves (exception: `LocalDateTime`)
**Decision:** `ConversionRequest`, `ValidatedRequest`, `ConvertedTime`,
`VerifiedConversion`, `ConversionReport` and `ZonedTimeView` are pure
data carriers. Only the value object `LocalDateTime` checks calendar and
time rules in its constructor.

**Rationale:** Per the task statement, validation belongs in the stages.
If it also sat in the constructors, the rules would exist twice. Faulty
intermediate results could then no longer be built. But the tests need that
– e.g. a manipulated `ConvertedTime` to check stage 3. `ConversionRequest`
even has to be able to hold invalid raw data, otherwise stage 1 could not
report it. `LocalDateTime` is the exception: it is a real value object with
fixed rules, and its constructor is the only place those rules live. The
parser translates its `InvalidArgumentException` into `INVALID_DATE_TIME`.

### D5 – Small, injectable helper classes instead of one big stage
**Decision:** Stage 1 delegates to `LocalDateTimeParser` (format),
`TimeZoneCatalog` (zone whitelist) and `LocalTimeResolver` (DST resolution).
They are passed in via the constructor and have default values.

**Rationale:** This avoids a god class: every class has exactly one job and
can be tested in isolation (own test files for parser and resolver). Thanks
to the defaults, `new InputValidationStage()` suffices in the normal case.

### D6 – No interfaces per stage
**Decision:** The stages are `final class` without their own interface.

**Rationale:** Right now there is exactly one implementation per stage
(YAGNI). The tests call the stages directly with hand-built DTOs and need no
fakes. If a stage should become interchangeable later, an interface can be
introduced afterwards without changing the callers.

### D7 – `CalendarDays` and `SupportedYears` as static helper classes
**Decision:** Both offer only static methods without state.

**Rationale:** They are pure functions (day difference, year range). They
have no dependencies that would need swapping. Stages 2 and 3 use the same
definition of "day shift". That way stage 3 can detect a wrong value in
`ConvertedTime`.

---

## Error handling

### D8 – Typed exceptions instead of a result type
**Decision:** There is an abstract `PipelineException` and a final subclass
per stage (`InputValidationException`, `ConversionException`,
`VerificationException`, `OutputException`). Every exception carries a value
from the `ErrorCode` enum and knows its stage (`stage()`).

**Rationale:** In PHP, exceptions are the usual way to break a chain.
Each stage can simply throw without passing errors along by hand. A
`Result<T, E>` would be only weakly typed without generics. The class tells
you the stage and lets you catch selectively; the enum gives the exact
reason. Tests check the code, not the message text. Errors are never
swallowed anywhere: the demo only catches them to print them visibly.

### D9 – Fail fast: the first error breaks off
**Decision:** No combined report with multiple violations is created.

**Rationale:** The stages build on each other. Without a valid zone, e.g. no
DST check is possible. Fail fast is simpler and unambiguous.
The check order is fixed: emptiness checks first, then format, then zones,
then DST.

### D10 – PHP warnings become exceptions
**Decision:** `bootstrap.php` installs an error handler that turns every
warning, notice and deprecation into an `ErrorException`.

**Rationale:** "No silent swallowing" should also hold for the PHP level
itself. A warning that would otherwise only land in the log breaks off
visibly instead.

### D11 – Messages in German, codes in English
**Decision:** Exception texts are German and name the concrete value
(e.g. „Tag 30 existiert im Monat 02/2024 nicht"). `ErrorCode` values are
English constants (`INVALID_DATE_TIME`). For zones with wrong
casing, the message suggests the correct name.

**Rationale:** The texts target humans, the codes target programs
(stable, easy to grep).

---

## Domain decisions

### D12 – Input format `YYYY-MM-DDTHH:MM[:SS]` without offset, with its own strict parser
**Decision:** Only this format is allowed, with `T` or a space as separator
and optional seconds. An offset or `Z` is rejected with a targeted hint.
Fractional seconds, free text, unpadded fields and leading or trailing
spaces are not allowed. Parsing uses regex and `checkdate()`, **not**
`new DateTimeImmutable($string)`.

**Rationale:** The built-in DateTime parser is too lenient for a validation
stage. It accepts free text ("tomorrow"), silently turns 30.02. into 01.03.,
and an offset in the string would override the given zone A. That would be
silent swallowing. Zone A is given separately, so an offset in the timestamp
would be redundant and could contradict the zone. Inputs are not silently
trimmed. But an input consisting only of whitespace counts as "empty"
(`EMPTY_INPUT`), because that is the more helpful message.

### D13 – IANA zones only, in exact spelling
**Decision:** Valid are exactly the names from
`DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC)`, with exact
casing. Fixed offsets (`+02:00`) and abbreviations (`CEST`, `EST`, `utc`)
are rejected (`UNKNOWN_TIME_ZONE`). Stages 2 and 3 reject `DateTimeZone`
objects without rules (`UNSUPPORTED_TIME_ZONE_TYPE`).

**Rationale:** Offsets and abbreviations know no daylight-saving rules.
Abbreviations are also ambiguous ("IST" stands for India, Ireland and
Israel). A DST-correct conversion is therefore not possible. The whitelist
is needed because `new DateTimeZone()` reacts inconsistently:
`'europe/berlin'` is accepted but keeps the wrongly cased name;
`' Europe/Berlin'` is silently trimmed; `'utc'` becomes an abbreviation
instead of a rule zone. Note: which legacy aliases apply is determined by
PHP's tzdata. The test build lacks e.g. `US/Eastern`.

### D14 – A DST gap is always an error
**Decision:** A local time that does not exist (e.g. 2024-03-31 02:30 in
Europe/Berlin) leads to `NONEXISTENT_LOCAL_TIME`.

**Rationale:** Otherwise PHP silently shifts such times forward (02:30 becomes
03:30). That would be a wrong answer that does not show up as an error.
There is no sensible default correction, and it would be an assumption about
the user's intent.

### D15 – DST ambiguity: policy defaulting to `Reject`
**Decision:** `AmbiguityPolicy::Reject` is the default
(`AMBIGUOUS_LOCAL_TIME`; the message names both offsets). With `Earlier` or
`Later` the choice is made deliberately. The choice made is carried through
as a `LocalTimeKind` into the report and shown there.

**Rationale:** At the fall-back there are two 02:30s, and both instants are
valid. Only the caller knows which one is meant. PHP 8.5 silently picks the
later variant (observed); other systems pick the earlier one. A silent
choice would therefore be at least surprising. Because the choice is in the
report, it stays traceable even in the success case.

### D16 – Own algorithm for local-time resolution
**Decision:** `LocalTimeResolver` collects all offsets the zone has within
a window of ±2 days (`getTransitions`). For each offset it forms the
candidate "wall clock − offset". A candidate is kept only if it shows
exactly this wall-clock time again in the zone. Result: 0 candidates = gap,
1 = unambiguous, 2 = ambiguous.

**Rationale:** The procedure does not depend on PHP's correction behaviour
and works generally: with 30-minute transitions (Australia/Lord_Howe), with
a fully skipped calendar day (Pacific/Apia, 30.12.2011) and in the southern
hemisphere. The window is larger than the largest possible offset difference
(26 h). If transition data is missing, a `RuntimeException` is thrown instead
of silently continuing.

### D17 – Day shift from the calendar data, as an `int`
**Decision:** `dayShift` is the local date in zone B minus the local date in
zone A, in days (−2 … +2). It is computed via day numbers, not via an hour
difference.

**Rationale:** Whether a conversion crosses midnight is a question of the
date, not of the duration. With a 25-hour offset difference
(Pacific/Pago_Pago → Pacific/Kiritimati) the date jumps by two days.

### D18 – Stage 3 checks four independent invariants
**Decision:** Checked:
1. the same absolute instant, down to the microsecond (`U.u`);
2. the result lies in the *requested* zone, not merely with the same
   offset (Asia/Seoul ≠ Asia/Tokyo, although both have +09:00);
3. the stated day shift matches the calendar data;
4. the target year lies within 0001–9999.

**Rationale:** These are the properties a correct result must have. Every
check is tested with a manipulated `ConvertedTime`. There is deliberately no
round-trip check (target → source): if the instant is equal (check 1), PHP
guarantees the round trip. The check would therefore be dead code that
cannot be tested.

### D19 – Supported year range 0001–9999
**Decision:** The input must lie within 0001–9999. If the conversion leads
out of this range (9999-12-31 23:00 Berlin → 10000-01-01 Kiritimati, or
0001-01-01 00:00 UTC → year 0000 in New York), stage 3 reports
`YEAR_OUT_OF_RANGE`. Stage 4 checks the same boundary once more as a
precondition for its format.

**Rationale:** ISO 8601 provides for four-digit years absent a special
agreement. PHP would silently keep computing and printing "10000-01-01", and
no ISO parser can read that unambiguously. This is the date overflow at the
outermost limit.

### D20 – The output stage writes nothing itself
**Decision:** `OutputFormattingStage` produces a `ConversionReport` with
structured fields (ISO 8601 with offset, zone, abbreviation, offset,
daylight-saving flag, day shift) and a one-line summary `summary`. Writing
to STDOUT is handled by `demo.php`.

**Rationale:** A pure function can be tested without output buffering, and
callers can process the fields further instead of parsing text. If the
abbreviation equals the zone name ("UTC"), it is not shown twice.

### D21 – No leap seconds, no fractional seconds
**Decision:** `:60` and `.123` are rejected.

**Rationale:** PHP's DateTime knows no leap seconds. Fractions are not needed
for the task and would soften the format. Better the pipeline rejects
honestly than rounds silently.

---

## Technique and tests

### D22 – Minimal PSR-4 autoloader in `bootstrap.php`
**Decision:** The namespace `TzPipeline\` is mapped to `src/`, with one
class per file.

**Rationale:** Composer is not allowed. A ten-line autoloader is simpler than
a list of `require` statements and follows the usual convention.

### D23 – Own mini test harness
**Decision:** `tests/Harness/` contains `TestSuite` (register, run, name
filter), `Assert` (`same`, `true`, `contains`, `throws`, `pipelineError`)
and `AssertionFailed`. Every test file returns a closure that registers its
tests. Many cases are data-driven (tables of inputs).

**Rationale:** The tests run with `php` alone. A failed test does not break
the others. Unexpected exceptions are reported with class, message and
location. If no test runs (e.g. a typo in the filter), that counts as a
failure so a green output does not deceive.
`pipelineError()` checks the exception class (= stage) **and** the
`ErrorCode` in one step.

### D24 – Double parsing in stage 1 is deliberately accepted
**Decision:** `validate()` parses the timestamp to check it, and `compute()`
parses it again.

**Rationale:** This keeps `validate()` free of side effects and callable in
isolation, without storing intermediate state in the stage. The cost (one
regex) is negligible.

### D25 – Target version PHP 8.3
**Decision:** The code uses language features up to PHP 8.3 (typed class
constants, `#[\Override]`, `readonly` classes) and none from 8.4+ (property
hooks, `new` without parentheses, `array_find`). `mbstring` is not assumed
either: the column width in the demo is counted with PCRE.

**Rationale:** The task requires PHP ≥ 8.3. Development and testing used
PHP 8.5.4. A PHP 8.3 binary was not available, so 8.3 compatibility is
secured only by checking the language features used.

### D26 – Test cases with stable data
**Decision:** The DST tests use 2024 (EU, USA, Australia); special cases use
long-past events (Samoa 2011).

**Rationale:** The results depend on the tzdata PHP ships with. Past,
well-documented transitions practically never change with tzdata updates.
Planned future rules, however, could still change.