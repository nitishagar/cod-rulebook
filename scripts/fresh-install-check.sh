#!/usr/bin/env bash
# Fresh-install check: clean wp-env + zip contents + activate + smoke, no fatals.
# Builds a sandbox env in /tmp/codrb-fresh (ports 8892/8893, clear of the worktree env) and destroys it.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SANDBOX="/tmp/codrb-fresh"
export DOCKER_CONFIG="${DOCKER_CONFIG:-/tmp/codrb-docker-config}"
export NODE_OPTIONS="${NODE_OPTIONS:---dns-result-order=ipv4first}"
export WP_ENV_PORT="${FRESH_WP_ENV_PORT:-8892}"
export WP_ENV_TESTS_PORT="${FRESH_WP_ENV_TESTS_PORT:-8893}"
FRESH_SITE_URL="http://localhost:${WP_ENV_TESTS_PORT}"

if ! docker info > /dev/null 2>&1; then
	echo "fresh-install: docker unreachable directly; re-running under the docker group..." >&2
	exec sg docker -c "DOCKER_CONFIG=$DOCKER_CONFIG NODE_OPTIONS=$NODE_OPTIONS WP_ENV_PORT=$WP_ENV_PORT WP_ENV_TESTS_PORT=$WP_ENV_TESTS_PORT FRESH_WP_ENV_PORT=$WP_ENV_PORT FRESH_WP_ENV_TESTS_PORT=$WP_ENV_TESTS_PORT bash '$0'"
fi

cd "$ROOT"
bash scripts/build-zip.sh > /dev/null
VERSION="$(grep '^\s*\*\s*Version:' cod-rulebook.php | sed 's/.*Version:[[:space:]]*//')"
ZIP="$ROOT/cod-rulebook-$VERSION.zip"

rm -rf "$SANDBOX"
mkdir -p "$SANDBOX/zip-src" "$SANDBOX/codrob-src/cod-rulebook"
cd "$SANDBOX/zip-src"
unzip -q "$ZIP"
test -f cod-rulebook.php || { echo "fresh-install: zip layout unexpected" >&2; exit 1; }
# The zip holds files at top level; wp-env needs them under a plugin dir.
cp -r ./* "$SANDBOX/codrob-src/cod-rulebook/"
cd "$SANDBOX"

cat > "$SANDBOX/.wp-env.json" <<JSON
{
	"core": null,
	"phpVersion": "8.2",
	"port": ${WP_ENV_PORT},
	"testsPort": ${WP_ENV_TESTS_PORT},
	"plugins": ["./codrob-src/cod-rulebook", "https://downloads.wordpress.org/plugin/woocommerce.latest-stable.zip"],
	"config": { "WP_DEBUG": true, "WP_DEBUG_LOG": true, "WP_DEBUG_DISPLAY": false }
}
JSON

cleanup() {
	cd "$SANDBOX" 2>/dev/null || return 0
	echo "y" | npx --prefix "$ROOT" wp-env destroy > /dev/null 2>&1 || true
}
trap cleanup EXIT

echo "fresh-install: starting sandbox env..."
npx --prefix "$ROOT" wp-env start > /tmp/codrb-fresh-start.log 2>&1 || { tail -n 20 /tmp/codrb-fresh-start.log >&2; exit 1; }

echo "fresh-install: asserting active install..."
ACTIVE=$(npx --prefix "$ROOT" wp-env run tests-cli -- wp eval 'echo "ACTIVE:"; echo in_array("cod-rulebook/cod-rulebook.php",(array)get_option("active_plugins"))?"yes":"no";' 2>/dev/null | grep -a ACTIVE: | tail -n 1)
[ "$ACTIVE" = "ACTIVE:yes" ] || { echo "fresh-install: plugin not active" >&2; exit 1; }

echo "fresh-install: engine smoke..."
SMOKE=$(npx --prefix "$ROOT" wp-env run tests-cli -- wp eval 'echo "SMOKE:"; echo codrb_fee_amount("20","",500,"","",2); $s=codrb_get_settings(); echo "|".$s["codrb_fee_label"]."|".count($s["codrb_rules"]);' 2>/dev/null | grep -a SMOKE: | tail -n 1)
[ "$SMOKE" = "SMOKE:20|Cash on delivery fee|0" ] || { echo "fresh-install: engine smoke got [$SMOKE]" >&2; exit 1; }

echo "fresh-install: HTTP smoke..."
HOME_CODE=$(curl -s -o /dev/null -w "%{http_code}" "$FRESH_SITE_URL/")
SHOP_CODE=$(curl -s -o /dev/null -w "%{http_code}" "$FRESH_SITE_URL/shop/" 2>/dev/null || echo "000")
[ "$HOME_CODE" = "200" ] || { echo "fresh-install: home -> $HOME_CODE" >&2; exit 1; }
case "$SHOP_CODE" in
	200|404) ;;
	*) echo "fresh-install: shop -> $SHOP_CODE" >&2; exit 1 ;;
esac

echo "fresh-install: fatal scan..."
FATALS=$(npx --prefix "$ROOT" wp-env run tests-wordpress -- sh -c 'grep -c "PHP Fatal error" /var/www/html/wp-content/debug.log 2>/dev/null || echo 0' 2>/dev/null | tail -n 1)
[ "$FATALS" = "0" ] || { echo "fresh-install: $FATALS fatal(s) in debug.log" >&2; exit 1; }

echo "fresh-install: OK (activate + engine + HTTP + no fatals)"
