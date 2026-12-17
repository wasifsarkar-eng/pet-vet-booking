<?php
/**
 * Plugin Name: Pet Vet Booking
 * Description: WooCommerce-powered pet boarding and vet booking wizard with animal-first availability, product capacity, per-pet details, paid extras, food preferences, vaccination history, and checkout/order metadata. Use shortcode [pet_vet_booking].
 * Version:     2.3.2
 * Author:      Wasif Sarkar ♥ (*_-)
 * Requires Plugins: woocommerce
 * WC requires at least: 6.0
 * WC tested up to: 9.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PVB_VERSION', '2.3.2' );
define( 'PVB_PATH', plugin_dir_path( __FILE__ ) );
define( 'PVB_URL', plugin_dir_url( __FILE__ ) );

add_action( 'before_woocommerce_init', function () {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
} );

require_once PVB_PATH . 'includes/class-pvb-plugin.php';

add_action( 'plugins_loaded', function () {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-error"><p><strong>Pet Vet Booking</strong> requires WooCommerce to be installed and active.</p></div>';
		} );
		return;
	}
	PVB_Plugin::instance();
} );

register_activation_hook( __FILE__, function () {
	// Create the "animal" product category if it doesn't exist.
	if ( ! term_exists( 'animal', 'product_cat' ) ) {
		wp_insert_term( 'Animal', 'product_cat', array( 'slug' => 'animal' ) );
	}
} );
