# Timezone Pipeline as a Step Chain (PHP)

Converts a local time from zone A into zone B. To do so it passes through
four stages, which are executed one after another. Each stage first validates
its input and then computes:

```
ConversionRequest ──[1 validate input]─────────▶ ValidatedRequest
                  ──[2 convert to target zone]─▶ ConvertedTime
                  ──[3 verify result]──────────▶ VerifiedConversion
                  ──[4 output]─────────────────▶ ConversionReport
```

If a stage fails, the chain breaks off with a typed exception.
It names the stage and a machine-readable `ErrorCode`.

## Entry points

| Purpose | Command |
|-------|--------|
| **Demo** | `php demo.php` |
| **Tests** | `php tests.php` |
| Single conversion | `php demo.php "2024-10-27 02:30" Europe/Berlin Asia/Tokyo earlier` |
| Filter tests | `php tests.php DST` · `php tests.php Pflicht` |
| Lint + demo + tests | `bash verify.sh` |

Requirement: PHP ≥ 8.3. There are no dependencies, no Composer, and
no extensions beyond the standard scope.

### Exit codes

- `php tests.php`: `0` = all tests green, `1` = at least one test failed or no test ran.
- `php demo.php` without arguments: `0`. The error scenarios shown are intentional.
- `php demo.php <local time> <source zone> <target zone> [reject|earlier|later]`:
  `0` = success, `1` = pipeline error (on STDERR), `2` = wrong invocation.

## Input

- **Local time:** `YYYY-MM-DDTHH:MM[:SS]` (a space is also allowed
  instead of `T`), without offset. Year 0001–9999.
- **Zones:** IANA names in exact spelling, e.g. `Europe/Berlin`, `UTC`.
  Fixed offsets (`+02:00`) and abbreviations (`CEST`) are rejected.
- **Ambiguous local time** (the clocks go back): the default policy
  `reject` reports an error. With `earlier` or `later` one of the two
  variants is chosen deliberately.

## Error codes

| Stage | Exception | `ErrorCode` |
|-------|-----------|-------------|
| 1 validate input | `InputValidationException` | `EMPTY_INPUT`, `MALFORMED_TIMESTAMP`, `INVALID_DATE_TIME`, `UNKNOWN_TIME_ZONE`, `NONEXISTENT_LOCAL_TIME`, `AMBIGUOUS_LOCAL_TIME` |
| 2 convert to target zone | `ConversionException` | `UNSUPPORTED_TIME_ZONE_TYPE`, `YEAR_OUT_OF_RANGE` |
| 3 verify result | `VerificationException` | `UNSUPPORTED_TIME_ZONE_TYPE`, `INSTANT_MISMATCH`, `TARGET_ZONE_MISMATCH`, `DAY_SHIFT_MISMATCH`, `YEAR_OUT_OF_RANGE` |
| 4 output | `OutputException` | `YEAR_OUT_OF_RANGE` |

All four exceptions inherit from `PipelineException`. It offers `stage()`,
`$error` and `describe()`.

## Use as a library

```php
require 'bootstrap.php';

use TzPipeline\TimezonePipeline;
use TzPipeline\Model\{ConversionRequest, AmbiguityPolicy};
use TzPipeline\Error\PipelineException;

try {
    $report = (new TimezonePipeline())->run(
        new ConversionRequest('2024-12-31T23:30', 'Europe/Berlin', 'Asia/Tokyo'),
    );
    echo $report->target->iso8601;   // 2025-01-01T07:30:00+09:00
    echo $report->dayShift;          // 1
    echo $report->summary;
} catch (PipelineException $e) {
    echo $e->describe();             // [Eingabe validieren] UNKNOWN_TIME_ZONE: …
}
```

Each stage can also be used and tested individually. Each has
`apply()` (= `validate()` + computation) and a public `validate()`.

## Structure

```
bootstrap.php            Autoloader (TzPipeline\ → src/) + warnings → ErrorException
demo.php                 Demo / CLI
tests.php                Test entry point (own mini harness)
src/
  TimezonePipeline.php   the chain: connects the four stages
  Stage/                 the four stages + StageId
  Model/                 immutable DTOs between the stages, policy and result enums
  Time/                  parser, zone whitelist, local-time resolution (DST), calendar days, year range
  Error/                 ErrorCode + exception hierarchy
tests/
  Harness/               TestSuite, Assert, AssertionFailed
  *Test.php              one test file per component + end-to-end (TimezonePipelineTest)
```

Decisions and their rationales are in [`DECISIONS.md`](DECISIONS.md).