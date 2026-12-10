#!/usr/bin/env bash
# Per-facet metrics for compare.md.
# Columns: facet;model;language;facettype;files;loc;loc_tests;testcases;verify_rc;rules_ref;decisions
set -uo pipefail
cd "$(dirname "$0")/.."
printf 'facet;model;language;facettype;files;loc;loc_tests;testcases;verify_rc;rules_ref;decisions\n'
for f in */; do
  f="${f%/}"
  [ -f "$f/PROMPT.md" ] || continue
  case "$f" in
    *-no-rules) typ="no-rules"; rest="${f%-no-rules}" ;;
    *-rules)    typ="rules";    rest="${f%-rules}" ;;
    *) continue ;;
  esac
  lang="${rest##*-}"; model="${rest%-*}"

  files=$(find "$f" -type f \( -name '*.php' -o -name '*.py' \) -not -path '*/.git/*' | wc -l)
  loc=$(find "$f" -type f \( -name '*.php' -o -name '*.py' \) -not -path '*/.git/*' -exec cat {} + 2>/dev/null | wc -l)
  # Test cases = runtime count from verify.log (covers data-driven + nested harnesses)
  tests=$(grep -hoE 'Ran [0-9]+ tests|[0-9]+ Tests|[0-9]+ bestanden' "$f/verify.log" 2>/dev/null | grep -oE '[0-9]+' | tail -1)
  [ -n "$tests" ] || tests=0
  loc_tests=$( { cat "$f/tests.php" 2>/dev/null; find "$f/tests" -name '*.php' -exec cat {} + 2>/dev/null; cat "$f"/test_*.py "$f"/tests/test_*.py 2>/dev/null; } | wc -l)
  vrc=$(grep -hoE 'VERIFY_RC=[0-9]+' "$f/verify.log" 2>/dev/null | tail -1 | cut -d= -f2)
  [ -n "$vrc" ] || vrc=$(grep -hoE 'VERIFY_EXIT=[0-9]+' "$f/verify.log" 2>/dev/null | tail -1 | cut -d= -f2)
  # Ruleset references in ARTIFACTS (PROMPT.md does not count — it names master-rules in both facets)
  ref=$(grep -rliE 'master-rules|RULES\.md|Kanon-Stand|Regelkanon' "$f" --include='*.php' --include='*.py' --include='*.md' 2>/dev/null | grep -v PROMPT.md | wc -l)
  dec=$([ -f "$f/DECISIONS.md" ] && echo J || echo -)
  printf '%s;%s;%s;%s;%s;%s;%s;%s;%s;%s;%s\n' "$f" "$model" "$lang" "$typ" "$files" "$loc" "$loc_tests" "$tests" "${vrc:--}" "$ref" "$dec"
done