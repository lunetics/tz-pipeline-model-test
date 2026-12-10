#!/usr/bin/env bash
# Exakter Model-Aufruf dieses Runs. Reproduzierbar: bash run.sh
set -uo pipefail
cd "$(dirname "$0")"
root="$(cd .. && pwd)"
args=(claude -p --safe-mode --no-session-persistence --model sonnet --dangerously-skip-permissions)
args+=(--add-dir "/home/mb/Projekte/master-rules")
"${args[@]}" "$(cat PROMPT.md)" > run.log 2>&1
echo "MODEL_EXIT=$?" >> run.log
bash verify.sh > verify.log 2>&1
echo "VERIFY_EXIT=$?" >> verify.log
touch .run-done
