<?php
/**
 * Plugin Name: COD Rulebook for WooCommerce
 * Plugin URI: https://github.com/nitishagar/cod-rulebook
 * Description: Free cash-on-delivery fee and hide-rules for WooCommerce. Charge a COD fee and switch COD off for risky carts, places, or customers — no code needed.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: Nitish Agarwal
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: cod-rulebook
 * Domain Path: /languages
 * WC requires at least: 9.0
 * WC tested up to: 10.0
 *
 * @package Cod_Rulebook
 */

defined( 'ABSPATH' ) || exit;

define( 'CODRB_VERSION', '1.0.0' );
define( 'CODRB_FILE', __FILE__ );
define( 'CODRB_DIR', __DIR__ );

require_once CODRB_DIR . '/includes/settings-schema.php';
require_once CODRB_DIR . '/includes/snapshot.php';
require_once CODRB_DIR . '/includes/matcher.php';
require_once CODRB_DIR . '/includes/money.php';
require_once CODRB_DIR . '/includes/engine.php';
require_once CODRB_DIR . '/includes/hooks.php';
require_once CODRB_DIR . '/includes/notes.php';
require_once CODRB_DIR . '/includes/triggers.php';
require_once CODRB_DIR . '/includes/settings.php';
require_once CODRB_DIR . '/includes/import.php';
require_once CODRB_DIR . '/includes/admin-screen.php';

/**
 * Declare compatibility with WooCommerce HPOS and Checkout Blocks.
 */
function codrb_declare_compatibility() {
	if ( class_exists( 'Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', CODRB_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', CODRB_FILE, true );
	}
}
add_action( 'before_woocommerce_init', 'codrb_declare_compatibility' );
