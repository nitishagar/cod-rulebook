#!/usr/bin/env bash
# Full e2e: HPOS off matrix pass, then HPOS on matrix pass.
set -u
cd "$(dirname "$0")/.." || exit 1

bash scripts/hpos.sh off || exit 1
bash scripts/guest-history-check.sh || exit 1
echo "=== e2e: HPOS off ==="
npx playwright test || exit 1

bash scripts/hpos.sh on || exit 1
bash scripts/guest-history-check.sh || exit 1
echo "=== e2e: HPOS on ==="
npx playwright test || exit 1

echo "e2e-matrix-green"
