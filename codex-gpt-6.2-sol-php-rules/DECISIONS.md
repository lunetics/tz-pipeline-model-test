# Decisions

Canon state: 2026-12-09 · `8607e0a026d6955bfa061fc56dd2d675fe68f7e7`

| Decision | Rationale and verification |
| --- | --- |
| Local time with separate source and target zone, seconds as input precision | The source zone determines the instant. PHP's zone list provides the allowed names. Strict format, parser diagnostics, and reformatting prevent automatic corrections on calendar inputs. Tests check, among others, February 30, empty values, and an offset as a zone name. |
| Reject DST gaps and DST overlaps in the source zone | A skipped time has no instant, a doubled time has several. The parser uses the transition data of the source zone and checks which offsets fit the time. Tests check both cases and a half-hour shift. |
| Time arithmetic with `DateTimeImmutable` from UTC | Converting after reading changes the zone representation of the same instant. Process zone and computation base are explicitly UTC. Tests check the shift and the date overflow by concrete outputs. On 32-bit PHP the representable Unix time range limits the allowed dates. The boundary check needs two days of leeway on both sides and reports range errors as `InvalidTimeInput`. |
| A human-readable CLI output with offset and zone name | This keeps two identical local times distinguishable even after the fall-back. Historical offset seconds stay visible where needed. The tests compare the complete line. |
| Zero CLI arguments start the fixed example, three arguments start a conversion of your own | Both invocations use the same pipeline. An incomplete invocation or an explicitly empty field ends with an error. |
| Lean architecture with named, typed stages | The application controls the order and the parser resolves the wall time. The CLI handles input, output, and exit codes. Explicit file inclusion keeps demo and tests runnable without an autoloader. |

## Ruleset applicability

- `core/time.md` determines the types and the representation at the CLI
  boundary. Persistence and database sessions drop out for the one-shot
  in-memory conversion. `core/time-storage.md` serves there as a read
  reference. Calendar intervals, day-boundary computation, and an injected
  clock are moot, because the application converts a given instant.
- The PHP arm applies in a fitting lite form with context namespace and thin
  CLI. Symfony, Admin, HTTP, Async, ORM, migrations, entities, aggregates,
  domain events, and repositories drop out for lack of corresponding parts.
  Standard-library time types and string type bounds cover the small
  input. A separate set of value objects is dispensable for it.
- The task requires PHP 8.3 and direct CLI invocations. The script thus
  deviates from `php/stack.md` with PHP 8.4 and from the Docker/just
  standard. Composer, framework packages, PHPStan, Mago, phpat, PHPUnit,
  and custom CI and hook configurations are not used in this standalone
  directory. Type declarations, `strict_types`, visible exceptions, and the
  existing `verify.sh` form the local check path.
- The mini harness groups the tests as new behavior
  (`$newBehaviorCases`). The red run with a neutral stub failed on all
  16 tests due to missing output or missing expected exception.
  The PHPUnit-specific attributes, traits, and history gates drop out with
  PHPUnit. The green run checks with strictly type-identical comparisons.
  Commit and deployment gates have no occasion for this local delivery.
- Verified with PHP 8.5.4. PHP 8.3 was not available for a run of its own.