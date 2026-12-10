# Decisions

- **Input:** a local ISO timestamp with time and without offset, plus separate IANA source and target zones. An additional offset would be a second, possibly contradicting time specification.
- **DST gap and overlap:** both are rejected as `InputError`. A UTC round trip for both `fold` values detects missing and duplicated instants; an implicit choice would be ambiguous. Unique times are accepted.
- **Time model:** what is converted is a concrete instant; UTC serves the comparison, and the named target zone is preserved for the output. No clock and no duration arithmetic are needed. Boundary values outside the `datetime` range are reported as typed errors.
- **Timezone data:** `zoneinfo` uses the system database. If it is missing, the affected zone names are reported as errors; a `tzdata` package would contradict the requirement of no dependencies.
- **Stages:** each class has its own job and checks its input contract. Frozen dataclasses make intermediate values and tests explicit; `convert` chains the stages.
- **Ruleset:** basis `~/Projekte/master-rules/RULES.md`, `core/*.md` and `python/*.md`, canon state 2026-12-09, Commit `8607e0a`. Time rules apply to local inputs, timezones and the UTC comparison; `core/time-storage.md` is not applicable for lack of storage. Deployment, database, web interface and secrets are likewise absent.
- **Toolchain deviation:** the explicitly required standalone standard-library solution and the given `python3`/`unittest` entry points take precedence over the ruleset's container/just, uv, pytest, Ruff, mypy, CI and their additional dependencies. Type annotations and tests are still used; a static strict gate is not set up. No commit is created.
