<?php
/**
 * Plugin Name:          BatchTempo – Production & Shipping Scheduler for WooCommerce
 * Description:          Recurring production batches for your store. Shoppers see the next planned date, and every order line keeps its batch and dates.
 * Version:              1.1.2
 * Requires at least:    6.8
 * Requires PHP:         8.2
 * Requires Plugins:     woocommerce
 * WC requires at least: 10.0
 * Author:               Alberto González – AGQ
 * Author URI:           https://albgonzalez.com/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          batchtempo
 * Domain Path:          /languages
 *
 * @package BatchTempo
 */

defined( 'ABSPATH' ) || exit;

define( 'BATCHTEMPO_VERSION', '1.1.2' );
// Contract with add-ons. It goes up only when a documented hook or public method changes in a way that breaks them.
define( 'BATCHTEMPO_API_VERSION', 1 );
define( 'BATCHTEMPO_FILE', __FILE__ );
define( 'BATCHTEMPO_DIR', plugin_dir_path( __FILE__ ) );
define( 'BATCHTEMPO_MIN_WC', '10.0' );

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'BatchTempo\\Free\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}
		$file = BATCHTEMPO_DIR . 'src/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

register_activation_hook( __FILE__, array( BatchTempo\Free\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( BatchTempo\Free\Plugin::class, 'deactivate' ) );

add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', BATCHTEMPO_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', BATCHTEMPO_FILE, true );
		}
	}
);

add_action( 'plugins_loaded', array( BatchTempo\Free\Plugin::class, 'boot' ) );
