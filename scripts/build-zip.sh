#!/usr/bin/env bash
# Build the distributable zip: runtime files only, under 10MB, complete list.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

VERSION="$(grep '^\s*\*\s*Version:' cod-rulebook.php | sed 's/.*Version:[[:space:]]*//')"
[ -n "$VERSION" ] || { echo "build-zip: no version found" >&2; exit 1; }
ZIP="cod-rulebook-$VERSION.zip"
rm -f "$ZIP"

# Required runtime entries; the build fails if any is missing.
REQUIRED=(
	cod-rulebook.php
	uninstall.php
	readme.txt
	includes/settings-schema.php
	includes/snapshot.php
	includes/matcher.php
	includes/money.php
	includes/engine.php
	includes/hooks.php
	includes/notes.php
	includes/triggers.php
	includes/settings.php
	includes/import.php
	includes/admin-screen.php
	assets/js/classic-recalc.js
	assets/js/admin-rules.js
	assets/js/admin-bridge.js
	assets/css/admin.css
	blocks/build/index.js
	blocks/build/index.asset.php
	blocks/src/index.ts
)
for entry in "${REQUIRED[@]}"; do
	[ -f "$entry" ] || { echo "build-zip: missing $entry" >&2; exit 1; }
done

zip -qr -X "$ZIP" cod-rulebook.php uninstall.php readme.txt includes assets blocks/build blocks/src \
	-x '*/.*' '*/__MACOSX/*'

SIZE="$(wc -c < "$ZIP")"
[ "$SIZE" -lt 10485760 ] || { echo "build-zip: $ZIP is $SIZE bytes (>= 10MB)" >&2; exit 1; }
echo "build-zip: OK ($ZIP, $SIZE bytes)"
unzip -l "$ZIP" | tail -n 5
