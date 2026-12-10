# Task: time-zone pipeline as a step chain

Build a standalone PHP program. The processing is a
**chain of functions** (pipeline/chaining): every stage is its own
class or method, applied one after another.

**Topic:** computing and transforming time across time zones. A timestamp
is received in zone A, run through the pipeline — validate input →
transform into the target zone → check the result → print it — and
printed in zone B.

## Required

- **Step chain:** every pipeline stage = its own class/method with
  (a) computation and (b) validation of its input.
- **Validators** for every stage; errors become visible (typed
  exception / result type), no silent swallowing.
- **Good quality:** strong types, clear naming, testable, no god class.
- **Tests** cover at least: invalid time zone, DST/summer-time
  transition, date overflow (midnight), empty input.
- **One-shot:** no follow-up questions — make decisions yourself and
  record them in `DECISIONS.md` (decision + rationale).
- Artifacts stay in this folder. Already present: `PROMPT.md`
  (this task), `run.sh`, `verify.sh` — place artifacts next to them,
  not inside.
- Document the entry points in `README.md` of this folder:
  Demo: `php demo.php` · Tests: `php tests.php`

## Language specification

PHP ≥ 8.3 with `strict_types=1`, no dependencies, no Composer, no framework — only the PHP standard library (`DateTimeImmutable`, `DateTimeZone`, `DateInterval`). Demo file `demo.php`, test file `tests.php` (own mini test harness, runnable with `php` alone).

## Ruleset

**Binding:** read `~/Projekte/master-rules/RULES.md` (router) and apply the `php/` arm (`php/*.md`) plus `core/*.md`, insofar as they make sense for a single script without a framework — especially `core/time.md` and `core/time-storage.md`, since the topic is time zones. Briefly justify what is not applied in `DECISIONS.md`.
