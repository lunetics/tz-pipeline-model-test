# Timezone Pipeline as a Step Chain (PHP ≥ 8.3)

A timestamp in zone A is led through a chain of stages and output in zone B:
**read/validate → reformat → verify the result → output**. PHP standard library only, no Composer.

## Entry Points

| Purpose | Invocation |
|---|---|
| Demo | `php demo.php` |
| Tests | `php tests.php` (exit 0 = all green) |
| Lint + demo + tests | `bash verify.sh` |

## Structure (`src/`, namespace `App\Timezone\`)

| Folder | Content |
|---|---|
| `Stage/` | `ParseRequestStage` → `ConvertZoneStage` → `VerifyConversionStage` → `RenderStage`; per stage a callable object with its own input/output class |
| `Validation/` | per stage a validator for its input |
| `Parsing/` | `TimestampReader` (format, offset policy), `WallClockResolver` (DST gap/overlap) |
| `Value/` | immutable values: `RawRequest`, `ZoneId`, `ParsedRequest`, `ConvertedInstant`, `VerifiedConversion`, `RenderedOutput` |
| `Exception/` | typed errors, all from `PipelineException` |
| `Pipeline/` | generic, immutable `Pipeline`; `TimezonePipeline::create()` builds the default chain |

```php
require 'bootstrap.php';
$out = App\Timezone\Pipeline\TimezonePipeline::create()
    ->process(new App\Timezone\Value\RawRequest('2026-12-31 23:30:00', 'Europe/Berlin', 'Asia/Tokyo'));
echo $out->toText();
// 2027-01-01T07:30:00+09:00 [Asia/Tokyo] (UTC 2026-12-31T22:30:00Z, Tagesverschiebung +1)
```

Input formats: `Y-m-d H:i:s`, `Y-m-d\TH:i:s` (interpreted in the source zone) or `Y-m-d\TH:i:s` with offset/`Z`
(must fit the source zone). Decisions and rationales: [DECISIONS.md](DECISIONS.md).
