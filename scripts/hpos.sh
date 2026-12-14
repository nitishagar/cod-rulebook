#!/usr/bin/env bash
# Toggle HPOS on/off on the wp-env tests site, then verify the effective mode.
# Option names confirmed against installed Woo (see HANDOFF_LEDGER).
set -u
cd "$(dirname "$0")/.." || exit 1

MODE="${1:-}"
if [ "$MODE" != "on" ] && [ "$MODE" != "off" ]; then
  echo "usage: hpos.sh on|off" >&2
  exit 1
fi

if [ "$MODE" = "on" ]; then
  # Woo refuses the switch with unsynced orders; the HPOS-on pass starts clean.
  IDS=$(npx wp-env run tests-cli -- wp post list --post_type=shop_order --format=ids --posts_per_page=-1 2>/dev/null | tail -n 1)
  if [ -n "$IDS" ]; then
    # shellcheck disable=SC2086
    npx wp-env run tests-cli -- wp post delete $IDS --force > /dev/null 2>&1 || true
  fi
  npx wp-env run tests-cli -- wp option update woocommerce_custom_orders_table_data_sync_enabled yes > /dev/null
  npx wp-env run tests-cli -- wp option update woocommerce_custom_orders_table_enabled yes > /dev/null
else
  npx wp-env run tests-cli -- wp option update woocommerce_custom_orders_table_enabled no > /dev/null
fi

EFFECTIVE=$(npx wp-env run tests-cli -- wp eval 'echo class_exists("Automattic\\WooCommerce\\Utilities\\OrderUtil")&&Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()?"on":"off";' 2>/dev/null | tail -n 1)
echo "hpos=$EFFECTIVE"
[ "$EFFECTIVE" = "$MODE" ]
