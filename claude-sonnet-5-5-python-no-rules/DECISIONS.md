# Decisions

| Decision | Rationale |
|---|---|
| Four stages as separate classes (`ValidateInput`, `ConvertZone`, `VerifyResult`, `Render`), each with its own `run()`; `Pipeline` only chains them | Single responsibility, each stage testable in isolation, no god class |
| Each stage validates its own input | Stages stay safe to use in isolation too |
| Typed exceptions under `PipelineError` instead of a result type | Errors are visible and not ignorable; idiomatic Python |
| Immutable `@dataclass(frozen=True, slots=True)` as stage handoff types | Strong types, no hidden side effects |
| Input: ISO 8601 **without** offset + separate zone name | Source zone is unambiguous; an offset in the text could contradict the zone specification |
| DST gap (non-existent time) → `NonexistentLocalTimeError` | Silent guessing would be wrong; an error instead of a shift |
| Ambiguous time (autumn) → first occurrence (`fold=0`), documented | Deterministic and conformant to the `zoneinfo` standard |
| Conversion via the absolute instant (`astimezone`) | Correct under DST in both zones |
| Verification: same UTC instant, reverse conversion, offset plausibility | Independent control of the computation step |
| `OverflowError` at `datetime.min/max` → `ConversionError` | Date overflow is reported as a type |
| Zone names are trimmed; empty/path tricks (`../`) → `InvalidTimezoneError` | Robustness against `ValueError`/`OSError` from `ZoneInfo` |
| Standard library only, `unittest` | Requirement of the task |
| `Render` checks the day difference (−2..+2) | Real zones differ by at most ~26 h |
