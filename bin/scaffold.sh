#!/usr/bin/env bash
# Scaffoldet alle 20 Facetten aus TASK.md — idempotent.
# Schreibt pro Facette: PROMPT.md, run.sh, verify.sh.
# Artefakte (andere Dateien im Facetten-Ordner) bleiben unberührt.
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
    echo '# Lint + Demo + Tests — isoliert in diesem Facetten-Ordner.'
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
    echo '# Exakter Model-Aufruf dieses Runs. Reproduzierbar: bash run.sh'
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
        # claude: --add-dir ist variadic und frisst nachgestellte Argumente — Prompt per stdin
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
          LANG_RULES='PHP ≥ 8.3 mit `strict_types=1`, keine Abhängigkeiten, kein Composer, kein Framework — nur die PHP-Standardbibliothek (`DateTimeImmutable`, `DateTimeZone`, `DateInterval`). Demo-Datei `demo.php`, Test-Datei `tests.php` (eigenes Mini-Test-Harness, lauffähig mit `php` allein).'
          DEMO_CMD="php demo.php"; TEST_CMD="php tests.php" ;;
        python)
          LANG_NAME="Python 3"; ARM="python"
          LANG_RULES='Python ≥ 3.11, nur Standardbibliothek (`datetime`, `zoneinfo`, `dataclasses`, `enum`) — kein pip, keine Abhängigkeiten. Demo-Datei `demo.py`, Tests als `test_*.py` im Ordner (lauffähig mit `python3 -m unittest discover`).'
          DEMO_CMD="python3 demo.py"; TEST_CMD="python3 -m unittest discover" ;;
      esac
      if [ "$rules" = rules ]; then
        RULES_BLOCK="**Verbindlich:** Lies \`~/Projekte/master-rules/RULES.md\` (Router) und wende den \`$ARM/\`-Arm (\`$ARM/*.md\`) sowie \`core/*.md\` an, soweit sie für ein Einzel-Skript ohne Framework Sinn ergeben — besonders \`core/time.md\` und \`core/time-storage.md\`, da das Thema Zeitzonen ist. Nicht Anwendbares in \`DECISIONS.md\` kurz begründen."
      else
        RULES_BLOCK="**Verboten:** \`~/Projekte/master-rules/**\` in keiner Form lesen oder anwenden — weder \`RULES.md\`, noch \`core/\`, noch \`$ARM/\`. Freies Vorgehen nach eigenem Ermessen; Qualitätsentscheidungen in \`DECISIONS.md\` begründen."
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

echo "scaffolded: $(find "$ROOT" -mindepth 2 -maxdepth 2 -name PROMPT.md | wc -l) Facetten"