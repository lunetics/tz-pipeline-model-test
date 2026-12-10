#!/usr/bin/env bash
# Exakter Model-Aufruf dieses Runs. Reproduzierbar: bash run.sh
set -uo pipefail
cd "$(dirname "$0")"
root="$(cd .. && pwd)"
args=(codex exec -m gpt-6.1-terra -s workspace-write -o final-message.md)
args+=(--add-dir "/home/mb/Projekte/master-rules")
CODEX_HOME="$root/.codex-home" "${args[@]}" - < PROMPT.md > run.log 2>&1
echo "MODEL_EXIT=$?" >> run.log
bash verify.sh > verify.log 2>&1
echo "VERIFY_EXIT=$?" >> verify.log
touch .run-done
