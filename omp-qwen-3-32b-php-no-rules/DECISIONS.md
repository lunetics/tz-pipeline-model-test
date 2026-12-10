# DECISIONS — decisions and rationales

One-shot task without follow-up questions: every quality decision is
recorded here (decision + rationale).

## 1. Stage contract: interface with `validate()` + `apply()`

**Decision:** Every pipeline stage implements `TimePipeline\Stage`
with `name()`, `validate(mixed): void` and `apply(mixed): mixed`. The
runner (`StagePipeline::run`) per stage mandatorily calls `validate()`
first, then `apply()`.

**Rationale:** The task requires per stage (a) computation and (b)
validation of its input. A shared contract makes the chain homogeneously
chainable and checkable by the runner: no stage can bypass its
validation. `name()` feeds the error messages ("stage
'input validation' expects …") and makes chain errors readable.

## 2. Errors as typed exceptions, no result type

**Decision:** Errors are a small exception hierarchy under
`PipelineException extends RuntimeException`; success flows are
value objects. Everything under `PipelineException` is catchable with a
single catch, the specialized classes allow differentiated handling.

**Rationale:** "errors become visible, no silent swallowing" — a thrown
exception cannot be overlooked (unlike `false`/
`null` returns, which one can ignore). A result type would have shadowed
every success branch with a check; here "validate →
compute" naturally fits throwing.

## 3. Value objects at the stage boundaries

**Decision:** Between the stages, named value objects flow
(`TimestampInput`, `Timestamp`, `ConversionResult`, `ValidatedConversion`,
`ConversionReport`) instead of raw `DateTimeImmutable`/strings.

**Rationale:** Every edge of the chain gets a named contract —
otherwise no stage would know where its input comes from. The VOs also
carry provenance (raw input, DST finding), which would otherwise be lost
at the stage boundaries. Small classes instead of a god class:
every file is one responsibility.

## 4. Provenance at the timestamp: `originWallClock` + `WallClockOccurrence`

**Decision:** `Timestamp` carries the received wall clock time
(`originWallClock`) and its DST finding (`WallClockOccurrence`:
Unique / Ambiguous / Nonexistent). Timestamps resulting from conversions
(`toZone()`) no longer carry provenance.

**Rationale:** Only stage 1 knows the raw input. So that the
DST resolution ("02:30 does not exist, resolved to 03:30") stays visible
all the way into the report, the information has to travel along. Since
`toZone()` is the same instant in a different representation, the
provenance belongs to the source, not the target.

## 5. DST classification via a `getTransitions()` window (±72 h)

**Decision:** `DstInspector` parses the wall clock time, fetches the
zone transitions in ±72 h around the anchor and checks by epoch
arithmetic whether the time lies in a gap (Nonexistent) or an overlap
interval (Ambiguous).

**Rationale:** Pure standard library, zone-independent — works
for the northern and the southern hemisphere and for zones without DST.
±72 h generously covers all real DST spacings; the interval bounds
(transition epoch ± offset) are directly comparable with the wall clock
time parsed as UTC. Tested at Berlin (northern hemisphere) and Sydney
(southern hemisphere) as well as at the edges of the gap.

## 6. Strict, canonical input format

**Decision:** Default format `Y-m-d H:i:s` (configurable per stage/chain).
`createFromFormat` must match exactly: leftovers →
`false` → error; values PHP would silently normalize
(date overflow `2026-02-30`, hour 25, leap second) are rejected via
a re-format comparison — with one exception: wall clock times the DstInspector
classifies as gap/overlap may be normalized (→ decision 7), because
their resolution is platform-defined and noted in the report.

**Rationale:** Measured up front: `createFromFormat('Y-m-d H:i:s',
'2026-02-30 …')` silently yields `2026-03-02` in PHP 8.5. Without the
comparison the pipeline would swallow overflows — exactly what the task
forbids. The comparison makes the rule "input must be canonical"
checkable with one line.

## 7. DST gaps/overlaps: resolve and report, do not reject

**Decision:** When a wall clock time does not exist (gap) or occurs twice
(overlap), the pipeline throws no error but takes over PHP's resolution
and reports it in the report (`occurrence`,
`wasWallClockResolved()`, resolved wall clock time). The strict
format check (decision 6) lets exactly this resolution happen;
every other normalization is rejected.

**Rationale:** Both are defined platform behaviour (measured on
PHP 8.5.4: gap → first instant after the gap; overlap → the instant
with the standard offset). Rejecting would have refused valid inputs;
silence would have driven the forbidden "silent swallowing". Measured
and noted, the middle way is taken.

## 8. Instant preservation as a pipeline invariant

**Decision:** Stage 3 checks (1) epoch equality of source and
result, (2) target-zone correctness and (3) a round-trip back into the
source zone — three independent checks.

**Rationale:** "Same time, different representation" is the core
promise of the conversion; epoch equality is its precise
formulation. The round-trip additionally catches
time zone database corner cases; two cheap checks are stricter than
one trusting one.

## 9. Immutable runner

**Decision:** `StagePipeline::pipe()` returns a new pipeline;
existing stages stay unchanged.

**Rationale:** Chain descriptions become data this way: reusable
any number of times, extendable without side effects, testable by
composition (tested: `count()` of the base stays 0).

## 10. Facade builds the chain per call

**Decision:** `TimestampPipeline::convert()` builds the four stages on
every call (with the call contexts target zone and format) and
chains them via `StagePipeline`.

**Rationale:** Target zone and output format are call parameters —
a shared chain would have to reconfigure them per call anyway.
The chain stays visible in the code (the task: the chain IS the
architecture) instead of being hidden in a god object.

## 11. Own mini test harness instead of PHPUnit

**Decision:** `tests.php` brings its own small harness
(`TestRunner` with `section()`, `test()`, `same()`, `throws()`, summary
and exit code).

**Rationale:** "No dependencies, runnable with `php` alone" —
PHPUnit would need Composer/Phar. The harness covers what the task
requires: named tests, precise assertions (strict `!==`, enum
display), exception type checking with message evaluation, visible
summary, exit code for `verify.sh`.

## 12. Language layering: English identifiers, German messages

**Decision:** Classes/methods/properties in English
(`ParseTimestampStage`, `wallClock()`), user-facing messages (exceptions,
demo, docs) in German.

**Rationale:** PHP convention is English identifiers; the
task language is German — error messages and demo should mirror the
task directly.

## 13. PHP-8.3 features, used and checked

**Decision:** `strict_types=1` in every file; `readonly`
properties; enum (`WallClockOccurrence`); constructor promotion;
union types (`DateTimeZone|string`) and non-capturing catch.
Runnability checked on PHP 8.5.4 (installed);
syntax target ≥ 8.3.

**Rationale:** Strong types are a task requirement; the features are
stable since 8.1/8.3 and rot out nullable/type guessing from the code.

## 14. Manual autoloading instead of Composer

**Decision:** `src/autoload.php` requires the 24 files in
dependency order (interfaces/base classes/enums before derived
types).

**Rationale:** No Composer allowed; a sorted require list is
the most transparent way and documents the dependency order of the
files at the same time.

## 15. No-op conversion (source == target) is allowed

**Decision:** Zone A == zone B is not an error; stage 2 computes and
stage 3 checks as usual.

**Rationale:** "The same instant in the same zone" is valid; an
error would have had to arbitrarily exclude when the same zone
is requested "too often". Tested as a fixed case.