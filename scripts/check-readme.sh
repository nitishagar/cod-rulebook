#!/usr/bin/env bash
# Assert readme.txt headers and that Stable tag equals the plugin version.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
README="$ROOT/readme.txt"
MAIN="$ROOT/cod-rulebook.php"

fail() { echo "check-readme: $1" >&2; exit 1; }

grep -q '^=== COD Rulebook for WooCommerce ===$' "$README" || fail "title line missing"
for header in Contributors Tags "Requires at least" "Tested up to" "Requires PHP" "Stable tag" License; do
	grep -q "^$header:" "$README" || fail "header missing: $header"
done
tags="$(grep '^Tags:' "$README" | cut -d: -f2- | tr ',' '\n' | sed 's/^ *//;s/ *$//' | grep -c .)"
[ "$tags" -le 5 ] || fail "$tags tags, max 5"
stable="$(grep '^Stable tag:' "$README" | sed 's/.*:[[:space:]]*//')"
version="$(grep '^\s*\*\s*Version:' "$MAIN" | sed 's/.*Version:[[:space:]]*//')"
[ -n "$stable" ] || fail "empty Stable tag"
[ "$stable" = "$version" ] || fail "Stable tag ($stable) != plugin version ($version)"
for section in Description Installation "Frequently Asked Questions" Screenshots Changelog; do
	grep -q "^== $section ==$" "$README" || fail "section missing: $section"
done
echo "check-readme: OK (stable $stable)"
