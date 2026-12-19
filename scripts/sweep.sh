#!/usr/bin/env bash
# Guideline sweep: I7 prefix, I8 no external calls, I9 no locked/nag UI.
# Exit nonzero on the first violation class found.
set -u
cd "$(dirname "$0")/.." || exit 1

SRC="includes cod-rulebook.php"
[ -f uninstall.php ] && SRC="$SRC uninstall.php"
[ -d blocks/src ] && SRC="$SRC blocks/src"

fail=0

# I7: every global function/class/constant must carry the codrb_/CODRB_ prefix.
bad_fn=$(grep -rEn --include='*.php' $SRC -e '^[[:space:]]*function[[:space:]]+[A-Za-z_][A-Za-z0-9_]*' 2>/dev/null | grep -v 'function codrb_' || true)
bad_cls=$(grep -rEn --include='*.php' $SRC -e '^[[:space:]]*(final[[:space:]]+|abstract[[:space:]]+)?class[[:space:]]+[A-Za-z_]' 2>/dev/null | grep -vi 'class Codrb_' || true)
bad_def=$(grep -rEn --include='*.php' $SRC -e "define\([[:space:]]*['\"][A-Za-z_]" 2>/dev/null | grep -v "['\"]CODRB_" || true)
if [ -n "$bad_fn$bad_cls$bad_def" ]; then
  echo "I7 violation: unprefixed global found:"
  [ -n "$bad_fn" ] && echo "$bad_fn"
  [ -n "$bad_cls" ] && echo "$bad_cls"
  [ -n "$bad_def" ] && echo "$bad_def"
  fail=1
fi

# I8: no external HTTP calls in free code.
bad_http=$(grep -rEn --include='*.php' --include='*.ts' --include='*.js' $SRC -e 'wp_remote_[a-z_]*\(' -e 'curl_[a-z_]*\(' -e 'file_get_contents\([[:space:]]*["'"'"']https\?://' 2>/dev/null || true)
if [ -n "$bad_http" ]; then
  echo "I8 violation: external call found:"
  echo "$bad_http"
  fail=1
fi

# I9: no nag screens, no locked/disabled upsell markup.
# Lines marked sweep:allow-transactional-notice are operational result
# notices (save/import outcomes), which the guidelines permit.
bad_nag=$(grep -rEn --include='*.php' --include='*.ts' --include='*.js' $SRC -e 'admin_notice' -e 'disabled[^a-z_].*(pro|premium|upgrade)' -e 'data-codrb-locked' 2>/dev/null | grep -v 'sweep:allow-transactional-notice' || true)
if [ -n "$bad_nag" ]; then
  echo "I9 violation: nag/locked markup found:"
  echo "$bad_nag"
  fail=1
fi

if [ "$fail" -eq 0 ]; then
  echo "sweep clean: I7/I8/I9 hold."
fi
exit "$fail"
