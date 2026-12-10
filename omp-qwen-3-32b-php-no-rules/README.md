# Timezone pipeline as a step chain

Standalone PHP program (PHP ≥ 8.3, `strict_types=1`, no dependencies, no
Composer, no framework): a timestamp is received in **Zone A**, runs through a
chain of four stages — **validate input → convert to the target zone → verify
the result → format output** — and is output in **Zone B**. Every stage is its
own class with (a) computation and (b) validation of its input; errors become
visible as typed exceptions, never swallowed.

## Entry points

| What                           | Command         |
| ------------------------------ | ---------------- |
| **Demo**                       | `php demo.php`   |
| **Tests**                      | `php tests.php`  |
| Lint + demo + tests (overall)   | `bash verify.sh` |

## The chain

```
TimestampInput            raw time + name of source zone A
   │
   ▼  ① ParseTimestampStage — "input validation"
   │     validates: not empty · zone valid · parses exactly to the format
   │                (overflows like 2026-02-30 are rejected)
   │     computes:   parses in zone A · DST finding of the wall clock time
   ▼
Timestamp                 instant + provenance + DST finding
   │
   ▼  ② ZoneConversionStage — "timezone conversion"
   │     validates: input is a timestamp · zones resolvable
   │                (an invalid target fails already in the constructor)
   │     computes:   the same instant in zone B (setTimezone)
   ▼
ConversionResult          source + converted + target zone name
   │
   ▼  ③ ResultValidationStage — "result verification"
   │     validates: instant preserved (UTC epoch) · target zone correct ·
   │                round-trip back to zone A stable
   │     computes:   wraps the verified conversion
   ▼
ValidatedConversion
   │
   ▼  ④ FormattingStage — "output formatting"
   │     validates: input is a ValidatedConversion · format not empty
   │     computes:   formats + assembles the report
   ▼
ConversionReport          output + everything visible (wall clock times, offsets,
                          instant, DST finding)
```

`StagePipeline` is the runner: per stage first `validate()`, then
`apply()`; `pipe()` chains (immutable), `run()` applies.

## Usage

Through the facade (builds the four-stage chain and runs it):

```php
require __DIR__ . '/src/autoload.php';

use TimePipeline\TimestampPipeline;

$pipeline = new TimestampPipeline();
$report = $pipeline->convertString('2026-01-15 12:00:00', 'Europe/Berlin', 'America/New_York');

echo $report->output;            // 2026-01-15 06:00:00 EST
echo $report->targetWallClock;   // 2026-01-15 06:00:00
echo $report->instant;           // UTC epoch — stays the same through the conversion
```

Or chain the stages yourself — every stage explicit:

```php
use TimePipeline\StagePipeline;
use TimePipeline\Stage\ParseTimestampStage;
use TimePipeline\Stage\ZoneConversionStage;
use TimePipeline\Stage\ResultValidationStage;
use TimePipeline\Stage\FormattingStage;
use TimePipeline\ValueObject\TimestampInput;

/** @var TimePipeline\ValueObject\ConversionReport $report */
$report = (new StagePipeline())
    ->pipe(new ParseTimestampStage())
    ->pipe(new ZoneConversionStage('Asia/Tokyo'))
    ->pipe(new ResultValidationStage())
    ->pipe(new FormattingStage())
    ->run(new TimestampInput('2026-01-15 12:00:00', 'Europe/Berlin'));
```

## Edge cases

- **DST start (gap)** — e.g. `2026-03-29 02:30` in `Europe/Berlin`
  does not exist; PHP shifts to the first existing time (03:30
  CEST). The pipeline reports it: `occurrence === Nonexistent`,
  `wasWallClockResolved() === true`, the resolved wall clock time in the report.
- **DST end (overlap)** — e.g. `2026-10-25 02:30` in
  `Europe/Berlin` occurs twice; PHP picks one instant (checked:
  the one with the standard offset). Report: `occurrence === Ambiguous`.
- **Date overflow / midnight** — conversions can change the date
  (e.g. 00:30 Berlin → 18:30 the previous day in New York). The report
  shows source and target wall clock times separately.
- **Empty input / invalid timezone / unparsable value /
  date overflow** — typed exceptions (`EmptyTimestampException`,
  `InvalidTimezoneException`, `UnparseableTimestampException`, …), all
  catchable under `TimePipeline\Exception\PipelineException` with one catch.

## File map

```
demo.php                       demo                     (php demo.php)
tests.php                      tests + mini harness     (php tests.php)
run.sh / verify.sh             run / overall check
src/
  autoload.php                 manual autoloading (order = dependencies)
  Stage.php                    stage contract: name() / validate() / apply()
  StagePipeline.php            runner (pipe/run, immutable)
  TimestampPipeline.php        facade: builds + runs the four-stage chain
  Stage/                       the four stages (one stage per file)
  ValueObject/                 TimestampInput, Timestamp, ConversionResult,
                               ValidatedConversion, ConversionReport
  Dst/                         WallClockOccurrence (enum), DstInspector
  Exception/                   PipelineException + 7 specialized errors
DECISIONS.md                   decisions + rationales
```

## Design decisions

See `DECISIONS.md` — 15 decisions with rationale (stage contract,
exception hierarchy instead of a result type, value objects at the edges,
DST classification, strict parsing, test harness, …).