#!/usr/bin/env bash
# Lint + Demo + Tests — isoliert in diesem Facetten-Ordner.
set -uo pipefail
cd "$(dirname "$0")"
rc=0
find . -name '*.py' -not -path './.git/*' -exec python3 -m py_compile {} + || rc=1
python3 demo.py || { echo "DEMO-FAIL"; rc=1; }
python3 -m unittest discover || { echo "TESTS-FAIL"; rc=1; }
echo "VERIFY_RC=$rc"
exit $rc
