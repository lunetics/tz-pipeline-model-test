# Changelog

Alle nennenswerten Änderungen an diesem Projekt.

Format theo [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
Versionierung theo [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.1.0] - 2026-12-10

### Added

- 20 One-Shot-Runs (5 Modelle × php/python × rules/no-rules) zum selben
  Zeitzonen-Pipeline-Task; je Facette Prompt, Runner, Verifier und
  Modell-Artefakte.
- `compare.md` — Metrik-Tabelle und qualitative Bewertung.
- `bin/scaffold.sh` (Facetten-Erzeugung, idempotent) und `bin/metrics.sh`
  (Pro-Facette-Metriken).
- CI: Lint + Demo + Tests für jede Facette.

[0.1.0]: https://github.com/lunetics/tz-pipeline-model-test/releases/tag/v0.1.0