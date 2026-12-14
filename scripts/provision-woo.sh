#!/usr/bin/env bash
# Provision the wp-env tests site for e2e: plugins, product, shipping, COD, pages.
set -u
cd "$(dirname "$0")/.." || exit 1

WP="npx wp-env run tests-cli -- wp"

$WP plugin activate woocommerce cod-rulebook plugin-check 2>&1 | tail -n 3

# Store basics: India base, INR, no coming-soon wall, pretty permalinks.
$WP option update woocommerce_default_country 'IN:DL' > /dev/null
$WP option update woocommerce_currency 'INR' > /dev/null
$WP option update woocommerce_coming_soon 'no' > /dev/null
$WP option update woocommerce_store_pages_only 'no' > /dev/null
$WP rewrite structure '/%postname%/' --hard > /dev/null 2>&1 || true

# Enable COD (creates/merges the container option; our codrb_* keys ride along).
$WP eval 'if(false===$o=get_option("woocommerce_cod_settings")){$o=array();} $o["enabled"]="yes"; update_option("woocommerce_cod_settings",$o); echo "cod-enabled\n";'
# BACS + cheque stay enabled so specs can switch away from COD and back.
$WP eval '$o=get_option("woocommerce_bacs_settings",array()); $o["enabled"]="yes"; update_option("woocommerce_bacs_settings",$o); $p=get_option("woocommerce_cheque_settings",array()); $p["enabled"]="yes"; update_option("woocommerce_cheque_settings",$p); echo "gateways-enabled\n";'

# Test product (idempotent by slug).
PRODUCT_ID=$($WP post list --post_type=product --name=test-tee --field=ID --format=ids 2>/dev/null | head -n 1)
if [ -z "$PRODUCT_ID" ]; then
  PRODUCT_ID=$($WP wc product create --name='Test Tee' --slug='test-tee' --type=simple --regular_price='500' --user=admin --porcelain 2>/dev/null | tail -n 1)
fi
echo "product_id=$PRODUCT_ID"

# Shipping zone with flat rate (idempotent by name).
ZONE_ID=$($WP wc shipping_zone list --user=admin --field=id --format=ids 2>/dev/null | tr ' ' '\n' | head -n 1)
if [ -z "$ZONE_ID" ] || [ "$ZONE_ID" = "0" ]; then
  ZONE_ID=$($WP wc shipping_zone create --name='Everywhere' --user=admin --porcelain 2>/dev/null | tail -n 1)
  $WP wc shipping_zone_location create "$ZONE_ID" --code='*' --type=continent --user=admin > /dev/null 2>&1 || true
fi
METHODS=$($WP wc shipping_zone_method list "$ZONE_ID" --user=admin --field=id --format=ids 2>/dev/null)
if [ -z "$METHODS" ]; then
  $WP wc shipping_zone_method create "$ZONE_ID" --method_id=flat_rate --user=admin > /dev/null 2>&1 || true
fi
echo "zone_id=$ZONE_ID"

# Classic shortcode page (Woo 11's own checkout page is already Blocks).
CLASSIC_SLUG_ID=$($WP post list --post_type=page --name=classic-checkout --field=ID --format=ids 2>/dev/null | head -n 1)
if [ -z "$CLASSIC_SLUG_ID" ]; then
  CLASSIC_SLUG_ID=$($WP post create --post_type=page --post_title='Classic Checkout' --post_name=classic-checkout --post_status=publish --post_content='[woocommerce_checkout]' --porcelain 2>/dev/null | tail -n 1)
fi
BLOCKS_ID=$($WP option get woocommerce_checkout_page_id 2>/dev/null)
echo "blocks_page_id=$BLOCKS_ID classic_page_id=$CLASSIC_SLUG_ID"

# Site facts for the specs (gitignored).
cat > e2e/site.json <<EOF
{"productId": "$PRODUCT_ID", "zoneId": "$ZONE_ID", "blocksCheckoutUrl": "/checkout/", "classicCheckoutUrl": "/classic-checkout/"}
EOF
echo "provision-done"
