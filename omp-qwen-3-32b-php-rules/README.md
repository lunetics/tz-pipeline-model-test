# Timezone pipeline as a step chain

Standalone PHP program (PHP ≥ 8.3, `strict_types=1`, no dependencies,
no Composer, no framework — only the PHP standard library): a
timestamp is received in zone A, led through the pipeline —
**validate input → convert to the target zone → verify the result → format output**
— and output in zone B.

## Entry points

| What | Command |
|---|---|
| Demo | `php demo.php` |
| Tests | `php tests.php` |
| Lint + demo + tests (gate) | `bash verify.sh` |

## The step chain

Every stage is its own class with (a) computation and (b) validation
of its input; `TimestampPipeline::run()` applies them in this order.
Errors become visible as typed exceptions (`PipelineException`
with four subclasses) — no silent swallowing.

| Stage | Class | (a) Computation | (b) Validation |
|---|---|---|---|
| 1 — validate input | `ValidateInputStage` | parsing with offset and DST policy → `Timestamp` | empty input, form, calendar day |
| 2 — convert | `ConvertToTargetZoneStage` | `setTimezone` into zone B (same instant) | target zone contract |
| 3 — verify result | `VerifyResultStage` | (pass-through of the verified value) | instant preserved, result lies in the target zone |
| 4 — format output | `FormatOutputStage` | format `Y-m-d H:i:sP` + zone name | result is nameable |

Input contract: `YYYY-MM-DD[ T]HH:MM[:SS]`, optional offset (`Z`, `+HH:MM`,
`+HHMM`, `+HH`). An offset overrides zone A; without offset it is interpreted
in zone A. DST duplication → earlier instance, DST gap → shifted forward.

## Layout

```
src/autoload.php                        PSR-4 autoloader (App\ → src/), process zone UTC
src/Timezone/Domain/Model/              Timestamp (instant), ZoneName (checked zone name)
src/Timezone/Domain/Exception/          PipelineException + typed subclasses
src/Timezone/Pipeline/Stage/            the four pipeline stages
src/Timezone/Pipeline/                  TimestampPipeline (wiring of the chain)
demo.php · tests.php                    entry points (mini test harness)
```

## Decisions

`DECISIONS.md` holds the one-shot decisions with rationale — including
the parts of the ruleset from `~/Projekte/master-rules` that were not
applicable to this single script.