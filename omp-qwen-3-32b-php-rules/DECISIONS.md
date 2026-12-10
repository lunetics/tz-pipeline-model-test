# DECISIONS

One-shot decisions of this facet: decision + rationale.
Binding ruleset: `~/Projekte/master-rules/RULES.md` (router),
`core/*.md` and the `php/` arm, as far as meaningful for a single script
without a framework. What does not apply is listed at the end with rationale.

## Cut and structure

1. **Step chain as invokable classes with their own type signatures.**
   Every stage is a `final` class with `__invoke()`;
   `TimestampPipeline::run()` applies validate → convert → verify →
   format in this order. *Rationale:* The task requires
   per stage its own class with computation and validation. A
   shared `PipelineStage` interface with `mixed` would have softened the
   types (task: strong types); the chain stays typed per stage
   and is visibly wired in one place. The pipeline itself is a
   thin composer, not a god class.

2. **Stages take VOs, not raw strings.** The raw text of the timestamp
   enters only at stage 1; zone names enter as `ZoneName` VOs at the
   entry points. *Rationale:* core/design rule 4 (trust boundary:
   decode once, the rest works with the decoded form). The
   validation of stages 2–4 is thus a contract guard (documented), the
   substantive validation lives in stage 1 (input) and stage 3 (result).

3. **Zones as run parameters, not as pipeline configuration.** The
   pipeline stays stateless and reusable; zone A and zone B are
   data of the respective run.

## Input contract and DST policy

4. **Input contract:** `YYYY-MM-DD[ T]HH:MM[:SS]`, optional offset (`Z`,
   `+HH:MM`, `+HHMM`, `+HH`). A regex checks the form before the platform
   parses; the calendar-day check (e.g. `2026-10-25 25:00`) is delivered by
   the platform via `DateException`. *Rationale:* explicit contract at the
   boundary (core/design rule 4); platform before home-built (core/design
   rule 3) — what is parsed semantically is never done by hand, only the form.

5. **Offset wins; without offset it is interpreted in zone A.** *Rationale:*
   php/idioms rule 27 / core/time rule 3 — an input without offset is
   either rejected or explicitly interpreted in a named zone; here
   zone A is the declared interpretation, the offset wins when it is there.
   Tested (positive and negative case).

6. **DST policy (core/time rule 7)** — the choice is stated explicitly in
   the code (`ValidateInputStage`) and pinned down by tests, not in
   the preset of the library:
   - **Duplication** (fall transition): the **earlier instance** wins.
     Measured (PHP 8.5.4): the constructor picks the *later* instance
     (`2026-10-25 02:30` Berlin → `01:30Z`); the stage recognises the
     duplication (the second occurrence lies exactly one transition away)
     and takes the earlier one (`00:30Z`).
   - **Gap** (spring transition): **shift forward**
     (platform behaviour: `2026-03-29 02:30` Berlin → `03:30+02:00`).
   - **Date overflow** (e.g. Feb 30): the platform rolls over
     (`2026-02-30` → `2026-03-02`); the shift policy keeps this
     result.
   - Transition-size candidates are 30/45/60/90 minutes — the range
     of modern IANA transitions; older, larger transitions lie
     outside the valid range (documented limit).
   - The duplication search computes with `DateInterval` add/sub (**duration**
     on the time axis), not with `modify()` (calendar step) —
     php/idioms rule 23.

## Types and errors

7. **VO form per php/domain/value-objects.md:** `final readonly class`,
   private constructor + named constructors, `equals()`,
   `toString()`/`__toString()`. Exception with rationale: `Timestamp` carries
   no own validation — the invariant "valid moment" is carried by the
   `DateTimeImmutable` (platform type, php/architecture rule 3:
   domain classes may depend on `DateTimeImmutable`); the
   string validation lives in stage 1. *Rationale:* "VO without validation"
   is an anti-pattern, but a second validation layer over a
   platform type would be duplicate work.

8. **Exception hierarchy:** `PipelineException extends \RuntimeException`
   as the common base; `EmptyInputException`,
   `MalformedTimestampException`, `UnknownTimeZoneException`,
   `ResultMismatchException` as leaf classes. `\DateException` is caught
   narrowly (php/idioms rule 25), the cause stays preserved on `previous`.
   The demo catches `PipelineException` at the boundary and maps
   onto console output — no silent swallowing (php/idioms rules 10/11).

9. **German exception messages and test names** — project decision for
   this tool: identifiers stay English (php/architecture rule 7),
   the reporting texts are user-facing core statements; a glossary does
   not carry a single facet.

10. **Output format** `Y-m-d H:i:sP` plus zone name
    (`2026-10-25 13:30:00+00:00 UTC`). *Rationale:* core/time rule 3 —
    an output for humans carries the offset of a named zone and
    names the zone; there are no machine boundaries here.

## Tooling and process

11. **Hand-written PSR-4 autoloader** (`src/autoload.php`, `App\` →
    `src/`) — no Composer per the task text. Namespace pattern
    `App\<Context>\<Layer>` (php/architecture rule 1: context first). The
    autoloader additionally sets the process zone to UTC (core/time rule 4:
    the domain zone lives in the expression, never as a process preset);
    a test pins the process zone.

12. **Lite profile** — `Domain/` (Model, Exception) and `Pipeline/` (Stage/),
    without Application/Infrastructure/UserInterface layers, without ORM.
    `demo.php` and `tests.php` are thin entry points (php/architecture
    rule 6: inbound adapters are thin).

13. **Mini test harness instead of PHPUnit** — no Composer. `tests.php` carries
    a small `TestRunner`/`Assertions`; comparisons strict (`===`) per
    the spirit of php/testing rule 12, a failure yields exit code 1.
    The PHPUnit-specific rules (layout, attributes, expected-failure
    markers, mago-phpunit, test sizes) thus do not apply.

14. **Gate = `verify.sh`** (`php -l` over all files + `php demo.php` +
    `php tests.php`) — stands in here for `just qa` resp. Mago/PHPStan, which
    presuppose the Composer toolchain. There is no CI in this facet.

## Not applied (with rationale)

- **php/symfony** — no Symfony framework (task text: no framework);
  the file applies only on the Symfony framework (RULES.md).
- **php/stack** (Psl/Valinor, roave, Foundry, composer audit …) — no
  packages by contract; boundary parsing is form regex plus platform parser
  (core/design rule 3: platform before library, library without Composer).
- **phpat / PHPStan / Mago / PHP-CS-Fixer** — no Composer toolchain in
  this facet; the gate is `verify.sh`. `strict_types=1` is written by hand
  in every file (php/quality rule 5, mutatis mutandis).
- **php/domain/modeling, entities-aggregates, domain-events** — a
  single tool has no aggregates, events or event sourcing; the
  VO rules (value-objects.md) apply and are applied (decision 7).
- **core/time-storage.md** — no database; the file is a reference, its
  measured facts carry nothing here (rules 2/4-DB part: `Applies when:
  persistent data` does not apply).
- **core/time rule 5 (day boundaries, "today")** — the program computes
  no day boundaries from "now"; midnight appears only as a
  conversion and overflow case (tested).
- **core/time rule 8 / php/idioms 18 (clock injection)** — no code
  determines "now"; every instant is handed in as a value. There is
  no time-source role that would need a clock.
- **core/process (just, CI, pre-commit, deployment)** — no containerised
  toolchain and no repo workflow in this facet; `verify.sh` is the
  command interface.
- **methods/strategic-ddd** — one context, no context map.
- **core/process rules 10/11 (UI error culture)** — no UI; the demo
  maps expected errors at the boundary onto console output.
- **Threat model (core/process rule 20)** — no threat-model file;
  single-text tool, the fail-closed default still holds unchanged.