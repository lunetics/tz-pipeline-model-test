# DECISIONS

Ruleset: `master-rules` (canon state 2026-12-09), php arm + core. Profile: close to
**lite**, but without framework, without persistence, without a domain layer — a single script.

## Domain Decisions

| Decision | Rationale |
|---|---|
| **Input = timestamp string + named source zone + named target zone.** | The task takes „in zone A“ as input. An offset is not a zone (core/time §Arten): `+02:00`, `EST`, `europe/berlin` (spelling) are rejected as `InvalidTimeZoneException`; checked strictly against `DateTimeZone::listIdentifiers()` (ALL, without backward aliases). |
| **A string without offset is explicitly interpreted in the source zone; with offset/`Z` the offset must fit the source zone at this instant, otherwise `OffsetMismatchException`.** | core/time rule 3 + php/idioms 27: domain policy at the boundary, no parser default. The contradiction offset↔zone becomes visible instead of being silently preferred. |
| **DST gap and DST overlap are rejected** (`NonExistentLocalTimeException`, `AmbiguousLocalTimeException`). An overlap can be made unambiguous by input with offset. | core/time rule 7: decide explicitly; PHP's default (gap → forward, overlap → first instance) is no domain policy. Rejecting is the only choice that does not guess (PEP 20 sentence 12). `WallClockResolver` searches all instants with this wall-clock time itself instead of observing PHP's behaviour; that also covers half-hour switches (Lord Howe). |
| **Strict parsing with `createFromFormat('!…')` + `getLastErrors()`**, three fixed formats, no regex, no free text. | php/stack „date from a fixed format“: impossible dates (`2026-02-31`) would otherwise come only as a warning; `!` prevents the current time of day from flowing in. |
| **Output on two tracks:** local time with the target zone's offset **and** zone name, plus the instant canonically as UTC with `Z`. | core/time rule 3: output for humans names zone + offset, machine-readable `Z`; both notations live in one value, not in two end points. |
| **Date overflow as `dayShift` (calendar days target − source, −2…+2)**, computed via wall-clock seconds (`floor((ts+offset)/86400)`). | Make midnight edge cases visible. The first approach (re-parsing the date string) failed in the test at year 10000 — hence no re-parsing of strings (core/design rule 4). Range ±2: offsets −12 h…+14 h; test with Pago_Pago → Kiritimati (+2). |
| **Result verification** (stage 3) checks: instant (seconds + microseconds) preserved, offset fits the rules of the target zone. | A stage „verify the result“ only makes sense if it checks something independent; the reformatting itself is `setTimezone` and can only be wrong through a build error (test with a manipulated result). |

## Structural Decisions

| Decision | Rationale |
|---|---|
| **Stage = `final readonly class` with `__invoke(In): Out`**, own validator per stage (constructor-injected, default instance). | Every stage has computation + validation of its input (task). No common stage interface: PHP allows no narrowing of the parameter type in implementations; via `callable` + PHPStan templates the chain stays type-safe, a wrong type is a `TypeError` (test). |
| **Errors as typed exceptions** with common base `PipelineException`; the chain catches nothing. | php/idioms 10/11: the domain throws, the boundary (`demo.php`) catches only the expected base class. `TypeError`/`LogicException` remain programming errors and pass through. No result type: one technique suffices. |
| **`DateException` is not caught.** | php/idioms 25 applies where a constructor receives outside data. Here every outside input runs over `createFromFormat` (returns `false`/error list) and a zone checked beforehand against the list; `new DateTimeImmutable('@…')`/`DateTimeZone($validated)` cannot fail. No empty `catch`, no `@`. |
| **Built in-house instead of a library** for `WallClockResolver`. | core/design rule 3: the platform (`DateTimeZone::getOffset`) is used; the domain policy „reject gap/overlap“ is not delivered by PHP. No package (requirement: standard library only). |
| **Own mini autoloader (`bootstrap.php`, PSR-4 style) instead of Composer.** | Requirement „no Composer“. |
| **Mini test harness in `tests.php`** (`test`, `assertSameValue`, `assertThrows`), exit code 1 on errors. | Requirement „runnable with `php` alone“. Scalar expectations strictly with `!==` (php/testing 12: `assertSame` form). |

## Rules Not or Only Partially Applied

| Rule | Rationale |
|---|---|
| core/time rule 4 (process zone UTC) | **Applied:** `bootstrap.php` sets UTC; a test checks it and shows that the interpretation does not depend on the process zone (process zone temporarily New York). Database session: n/a. |
| core/time rule 5 (day boundaries, half-open intervals) | No „today“, no day starts in the product code. The 23/25-hour days are measured in the test through the pipeline (midnight to midnight, without „minus one second“). |
| core/time rule 6 (duration ≠ calendar step) | Product code computes neither `modify` nor `add`; the reformatting changes only the zone. Test: time-axis distances across both switches. |
| core/time rule 8 / php/idioms 18 (inject a clock) | n/a — no „now“ in the program; all instants come from the input. No `new DateTimeImmutable()` without argument. |
| core/time rules 2, time-storage (database) | n/a — no persistent data. |
| php/architecture (context/layer, four layers), php/domain/*, php/symfony, phpat | Single-file script without framework, persistence and aggregate. Instead of `App\<Context>\<Layer>` a flat namespace `App\Timezone\<Role>` — the dependency direction is still one-way: `Exception`/`Value` ← `Validation`/`Parsing` ← `Stage` ← `Pipeline`. |
| php/quality (PHPStan max, Mago/CS-Fixer gates) | Tools not available/required (no dependencies). What is kept without them: `strict_types=1` everywhere, typed constants/properties, `final readonly`, precise docblock types (`@template`, `non-empty-string`), no `mixed` parameters except in the generic `Pipeline`. `php -l` runs in `verify.sh`. |
| php/testing (PHPUnit, Foundry, clock doubles) | The task requires an own mini harness. The TDD duty tests from php/testing 2 apply mutatis mutandis: per validator a valid case + every rejection reason. |
| php/idioms 15 (acronyms as words) | Observed (`ZoneId`, `Utc` only as the function `utc()` in the test). Identifiers in English, comments in German. |
