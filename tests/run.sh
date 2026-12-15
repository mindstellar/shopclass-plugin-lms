#!/usr/bin/env bash
# Unit tests (PHP, then the page script on node): no database, no network. files.php, shop.php, csv.php and lesson-form.php need core and Digital Goods
# (SHOPCLASS_CORE, DIGITAL_GOODS, else ../shopclass and ../shopclass-plugin-digital-goods); a skip fails unless ALLOW_SKIP=1.
# Database tests: SHOPCLASS_CORE=... php tests/integration/<file>.php, on core's scratch MySQL.
set -u
cd "$(dirname "$0")/.."
fail=0
skipped=()
for t in tests/*.php; do
    echo "── $t"
    out=$(php "$t")
    code=$?
    if [ "$code" -eq 0 ]; then
        echo "$out" | tail -1
    else
        echo "$out"
        fail=1
    fi
    if grep -q '^SKIP' <<< "$out"; then
        skipped+=("$t")
    fi
done
for t in tests/*.test.mjs; do
    echo "── $t"
    node "$t" || fail=1
done
if [ "${#skipped[@]}" -gt 0 ]; then
    echo "SKIPPED: ${skipped[*]}"
    [ "${ALLOW_SKIP:-0}" = "1" ] || fail=1
fi
exit "$fail"
