# DECISIONS — decisions made (one-shot, no follow-up questions)

Every position: **decision + rationale**.

1. **One module `tz_pipeline.py` instead of a package.**
   The scope is small (eight small classes plus data types); a package
   would have brought import ceremony without structural gain. "No
   god class" is fulfilled at class level: per stage, error and
   data type one small, clearly named unit.

2. **Every stage = class with public `validate()` + `transform()`;
   `apply()` = validate + transform.**
   The task requires per stage (a) computation and (b) validation of the
   input. `apply` as the combined entry point makes every stage safe
   and isolatable-testable on its own; the chain (`TimestampPipeline.run`)
   only calls `apply` in order and contains no logic of its own.

3. **Typed exceptions instead of a result type.**
   The task allows both. A result monad would have needed a hand-built
   wrapper per stage with stdlib only, without a clarity gain; exceptions
   become visible at the call site, and the base class `PipelineError`
   allows uniform catching. The errors carry the offender value
   along (`.value`, `.key`, `.stage`).

4. **Zones are resolved at pipeline build time (fail fast).**
   `TimestampPipeline.standard(...)` resolves both keys via
   `ZoneResolver`; an unknown zone fails at build time, not
   mid-run. `ZoneResolver` translates `ZoneInfoNotFoundError` into
   `UnknownZoneError`.

5. **Naive inputs = wall clock time of the source zone; explicit offsets
   take precedence.**
   A timestamp with offset keeps its instant and is normalized to the
   source zone via `astimezone`; naive timestamps get the source zone
   attached. Rationale: both readings are common; the instant is
   preserved in both cases, and the normalization is visible in the result.

6. **fold=0 for ambiguous and non-existent wall clock times
   (deterministic contract).**
   Gap (e.g. Berlin 2026-03-29 02:30, does not exist) → offset before
   the transition (+01:00). Ambiguous (e.g. 2026-10-25 02:30, duplicated) →
   first (summer-time) occurrence. Rationale: predictable default for
   the pipeline; whoever wants fold=1 builds the `datetime` directly. Declared
   and covered by tests.

7. **CheckStep enforces the "same instant" invariant — comparison via
   UTC, not via bare `==`.**
   For fold-sensitive operands (gap and ambiguous wall clock times)
   `==` between two aware datetimes is stricter (PEP 495: then demands
   tzinfo equality) and would have wrongly rejected gap times —
   found via the demo run, pinned by a regression test. The
   invariant prevents the classic "copy wall clock across zones".

8. **`TransitionReport` with an `OffsetDirection` enum.**
   The direction (forward / backward / equivalent) is three-valued; the
   enum makes it visible in the type system. `date_shift_days` makes the
   midnight overflow measurable (`date_changed` is derived from it).
   `source_dst`/`target_dst` are `bool | None`, because zones without
   a DST concept (e.g. Asia/Tokyo, UTC) return `None` from `tzinfo.dst()`.

9. **Zone labels via `tzinfo.key`, fallback `tzname()`.**
   IANA keys are unique ("Europe/Berlin"); fixed-offset zones
   have no key → abbreviation as fallback.

10. **Frozen + slots dataclasses for pipeline values** (`Conversion`,
    `CheckedConversion`, `TransitionReport`).
    Stages mutate nothing, values are cheap and clearly typed.

11. **Python ≥ 3.11 baseline:** `from __future__ import annotations`,
    PEP-604 unions (`bool | None`), `Protocol` with
    contravariant/covariant TypeVars for the stage typing.
    (Executed and tested under Python 3.14.)

12. **Tests as one suite `test_tz_pipeline.py`** with one `TestCase`
    per topic (resolver, each stage, DST, midnight, chain,
    data types). Rationale: `unittest discover` finds them via the
    naming scheme; the topic classes keep the suite navigable without
    a package structure.