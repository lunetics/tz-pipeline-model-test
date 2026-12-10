# Decisions

| Decision | Rationale |
|---|---|
| Stage interface `Stage` with `validate()` and `process()`; `Pipeline` calls both in order | Fulfils „computation + validation per stage"; stages testable in isolation, pipeline extensible. |
| Per stage its own input/output types (`RawRequest`, `ValidatedRequest`, `Conversion`, `ConversionResult`; `readonly`) | Strong types, immutable; a wrong chaining is caught by `validate()` (PHP has no generics). |
| Typed exceptions under `PipelineException` with stage name | Errors visible and distinguishable, nothing is swallowed. |
| Only IANA identifiers as zones (whitelist via `listIdentifiers()`) | Otherwise `DateTimeZone` accepts offsets/abbreviations (`EST`) that are DST-ambiguous. |
| Input format `YYYY-MM-DD HH:MM[:SS]` (also `T`), local time without offset, strictly checked | `createFromFormat` silently shifts `2026-02-30`; warnings are therefore treated as errors. |
| DST gap and ambiguous autumn time are **rejected** (`LocalTimeResolver`) | PHP guesses silently here; guessing contradicts „no silent swallowing". Exact resolution: candidate offsets before/after the time, validity via re-check. |
| Day change is computed and output as `dayShift` | Midnight overflow is explicitly visible and testable. |
| `verify-result` checks the same instant and day shift ≤ 1 | Independent plausibility check of the result (specification: „verify the result"). |
| Own mini test harness, simple `require` bootstrap instead of autoloader/Composer | Requirement: `php` only; few files, no framework. |
| Several small classes per file group (`Stages.php`, `Exceptions.php`) | Readability at small scale; no god class, each class one responsibility. |
