<?php
/**
 * Plugin Name:          Herbax Shipping for WooCommerce
 * Plugin URI:           https://herbax.in/sell
 * Description:          Show courier charges, delivery dates and COD by pincode at checkout, let customers track their parcel, and book parcels from the order page. Needs a Herbax shipping account.
 * Version:              1.0.0
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.2
 * WC tested up to:      11.4
 * Author:               Herbax
 * Author URI:           https://herbax.in
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          herbax-shipping-for-woocommerce
 *
 * @package HerbaxShipping
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HXSHIP_VERSION', '1.0.0' );
define( 'HXSHIP_FILE', __FILE__ );
define( 'HXSHIP_API', 'https://api.herbax.in/api/shipping/plugin' );
define( 'HXSHIP_PANEL', 'https://seller.herbax.in' );

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', HXSHIP_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', HXSHIP_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		require_once __DIR__ . '/includes/api.php';
		require_once __DIR__ . '/includes/checkout.php';
		require_once __DIR__ . '/includes/tracking.php';
		if ( is_admin() ) {
			require_once __DIR__ . '/includes/connect.php';
			require_once __DIR__ . '/includes/settings.php';
			require_once __DIR__ . '/includes/orders.php';
		}
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		if ( class_exists( 'WooCommerce' ) && current_user_can( 'manage_woocommerce' ) ) {
			array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=hxship' ) ) . '">' . esc_html__( 'Settings', 'herbax-shipping-for-woocommerce' ) . '</a>' );
		}
		return $links;
	}
);
