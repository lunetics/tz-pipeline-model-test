#!/usr/bin/env bash
# Lint + Demo + Tests — isoliert in diesem Facetten-Ordner.
set -uo pipefail
cd "$(dirname "$0")"
rc=0
while IFS= read -r f; do
  php -l "$f" > /dev/null 2>&1 || { echo "LINT-FAIL: $f"; rc=1; }
done < <(find . -name '*.php' -not -path './.git/*')
php demo.php  || { echo "DEMO-FAIL";  rc=1; }
php tests.php || { echo "TESTS-FAIL"; rc=1; }
echo "VERIFY_RC=$rc"
exit $rc
