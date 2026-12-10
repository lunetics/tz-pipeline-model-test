# Changelog

All notable changes to this project.

Format per [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
versioning per [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Changed

- Root docs and scripts translated to English (README.md, AGENTS.md,
  CHANGELOG.md, TASK.md, bin/scaffold.sh, bin/metrics.sh, .gitignore);
  PROMPT.md/run.sh/verify.sh of all 20 facets regenerated from the
  English templates.

## [0.1.0] - 2026-12-10

### Added

- 20 one-shot runs (5 models × php/python × rules/no-rules) of the same
  time-zone pipeline task; per facet prompt, runner, verifier and
  model artifacts.
- `compare.md` — metrics table and qualitative assessment.
- `bin/scaffold.sh` (facet generation, idempotent) and `bin/metrics.sh`
  (per-facet metrics).
- CI: lint + demo + tests for every facet.

[0.1.0]: https://github.com/lunetics/tz-pipeline-model-test/releases/tag/v0.1.0