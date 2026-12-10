#!/usr/bin/env bash
# Scaffolds all 20 facets from TASK.md — idempotent.
# Writes per facet: PROMPT.md, run.sh, verify.sh.
# Artifacts (other files in the facet folder) stay untouched.
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
MR="$HOME/Projekte/master-rules"
TEMPLATE="$ROOT/TASK.md"

# dir|cli|model
FACETS=(
  "claude-opus-5-5|claude|opus"
  "claude-sonnet-5-5|claude|sonnet"
  "codex-gpt-6.2-sol|codex|gpt-6.2-sol"
  "codex-gpt-6.1-terra|codex|gpt-6.1-terra"
  "omp-qwen-3-32b|omp|qwen3-32b"
)

gen_verify() { # $1=lang $2=dir
  local f="$2/verify.sh"
  {
    echo '#!/usr/bin/env bash'
    echo '# Lint + Demo + Tests — isolated in this facet folder.'
    echo 'set -uo pipefail'
    echo 'cd "$(dirname "$0")"'
    echo 'rc=0'
    if [ "$1" = php ]; then
      cat <<'VEOF'
while IFS= read -r f; do
  php -l "$f" > /dev/null 2>&1 || { echo "LINT-FAIL: $f"; rc=1; }
done < <(find . -name '*.php' -not -path './.git/*')
php demo.php  || { echo "DEMO-FAIL";  rc=1; }
php tests.php || { echo "TESTS-FAIL"; rc=1; }
VEOF
    else
      cat <<'VEOF'
find . -name '*.py' -not -path './.git/*' -exec python3 -m py_compile {} + || rc=1
python3 demo.py || { echo "DEMO-FAIL"; rc=1; }
python3 -m unittest discover || { echo "TESTS-FAIL"; rc=1; }
VEOF
    fi
    cat <<'VEOF'
echo "VERIFY_RC=$rc"
exit $rc
VEOF
  } > "$f"
  chmod +x "$f"
}

gen_run() { # $1=cli $2=model $3=rules $4=dir
  local f="$4/run.sh"
  {
    echo '#!/usr/bin/env bash'
    echo '# Exact model invocation of this run. Reproducible: bash run.sh'
    echo 'set -uo pipefail'
    echo 'cd "$(dirname "$0")"'
    echo 'root="$(cd .. && pwd)"'
    case "$1" in
      claude)
        echo "args=(claude -p --safe-mode --no-session-persistence --model $2 --dangerously-skip-permissions)" ;;
      codex)
        echo "args=(codex exec -m $2 -s workspace-write -o final-message.md)" ;;
      omp)
        echo "args=(omp -p --no-session --model $2)" ;;
    esac
    if [ "$3" = rules ]; then
    echo 'args+=(--add-dir "$HOME/Projekte/master-rules")'
    fi
    case "$1" in
      claude)
        # claude: --add-dir is variadic and eats trailing arguments — prompt via stdin
        echo '"${args[@]}" < PROMPT.md > run.log 2>&1' ;;
      codex)
        echo 'CODEX_HOME="$root/.codex-home" "${args[@]}" - < PROMPT.md > run.log 2>&1' ;;
      *)
        echo '"${args[@]}" "$(cat PROMPT.md)" > run.log 2>&1' ;;
    esac
    cat <<'REOF'
echo "MODEL_EXIT=$?" >> run.log
bash verify.sh > verify.log 2>&1
echo "VERIFY_EXIT=$?" >> verify.log
touch .run-done
REOF
  } > "$f"
  chmod +x "$f"
}

for entry in "${FACETS[@]}"; do
  IFS='|' read -r mdir cli model <<< "$entry"
  for lang in php python; do
    for rules in rules no-rules; do
      dir="$ROOT/$mdir-$lang-$rules"
      mkdir -p "$dir"
      case "$lang" in
        php)
          LANG_NAME="PHP"; ARM="php"
          LANG_RULES='PHP ≥ 8.3 with `strict_types=1`, no dependencies, no Composer, no framework — only the PHP standard library (`DateTimeImmutable`, `DateTimeZone`, `DateInterval`). Demo file `demo.php`, test file `tests.php` (own mini test harness, runnable with `php` alone).'
          DEMO_CMD="php demo.php"; TEST_CMD="php tests.php" ;;
        python)
          LANG_NAME="Python 3"; ARM="python"
          LANG_RULES='Python ≥ 3.11, standard library only (`datetime`, `zoneinfo`, `dataclasses`, `enum`) — no pip, no dependencies. Demo file `demo.py`, tests as `test_*.py` in the folder (runnable with `python3 -m unittest discover`).'
          DEMO_CMD="python3 demo.py"; TEST_CMD="python3 -m unittest discover" ;;
      esac
      if [ "$rules" = rules ]; then
        RULES_BLOCK="**Binding:** read \`~/Projekte/master-rules/RULES.md\` (router) and apply the \`$ARM/\` arm (\`$ARM/*.md\`) plus \`core/*.md\`, insofar as they make sense for a single script without a framework — especially \`core/time.md\` and \`core/time-storage.md\`, since the topic is time zones. Briefly justify what is not applied in \`DECISIONS.md\`."
      else
        RULES_BLOCK="**Forbidden:** read or apply \`~/Projekte/master-rules/**\` in any form — neither \`RULES.md\`, nor \`core/\`, nor \`$ARM/\`. Free approach at own discretion; justify quality decisions in \`DECISIONS.md\`."
      fi
      awk -v ln="$LANG_NAME" -v lr="$LANG_RULES" -v rb="$RULES_BLOCK" \
          -v d="$DEMO_CMD" -v t="$TEST_CMD" -v arm="$ARM" '
        { gsub(/@LANG_NAME@/, ln); gsub(/@LANG_RULES@/, lr); gsub(/@RULES_BLOCK@/, rb);
          gsub(/@DEMO_CMD@/, d); gsub(/@TEST_CMD@/, t); gsub(/@ARM@/, arm); print }
      ' "$TEMPLATE" > "$dir/PROMPT.md"
      gen_run "$cli" "$model" "$rules" "$dir"
      gen_verify "$lang" "$dir"
    done
  done
done

echo "scaffolded: $(find "$ROOT" -mindepth 2 -maxdepth 2 -name PROMPT.md | wc -l) facets"