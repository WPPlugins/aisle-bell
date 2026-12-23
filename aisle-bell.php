<?php
/**
 * Plugin Name:       AisleBell – Back in Stock Alerts for WooCommerce
 * Description:       Back-in-stock waitlists for WooCommerce, with self-healing restock detection, stock-sized notification waves, delivery receipts and provable consent.
 * Version:           1.2.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Clever Hooks
 * Author URI:        https://cleverhooks.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       aisle-bell
 * Domain Path:       /languages
 * WC requires at least: 8.0
 * WC tested up to:   11.2
 *
 * @package AisleBell
 */

defined( 'ABSPATH' ) || exit;

define( 'AISLEBELL_VERSION', '1.2.0' );
define( 'AISLEBELL_FILE', __FILE__ );
define( 'AISLEBELL_PATH', plugin_dir_path( __FILE__ ) );
define( 'AISLEBELL_URL', plugin_dir_url( __FILE__ ) );
define( 'AISLEBELL_BASENAME', plugin_basename( __FILE__ ) );
/** Where the optional Pro add-on is described. */
define( 'AISLEBELL_PRO_URL', 'https://cleverhooks.com' );

/**
 * Map CleverHooks\AisleBell\Area\Class_Name to src/area/class-class-name.php.
 *
 * @param string $class_name Fully qualified class name.
 */
function aislebell_autoload( $class_name ) {
	$prefix = 'CleverHooks\\AisleBell\\';
	if ( 0 !== strpos( $class_name, $prefix ) ) {
		return;
	}
	$parts = explode( '\\', substr( $class_name, strlen( $prefix ) ) );
	$leaf  = array_pop( $parts );
	$dirs  = array_map(
		static function ( $part ) {
			return strtolower( str_replace( '_', '-', $part ) );
		},
		$parts
	);
	$file  = AISLEBELL_PATH . 'src/' . ( $dirs ? implode( '/', $dirs ) . '/' : '' ) . 'class-' . strtolower( str_replace( '_', '-', $leaf ) ) . '.php';
	if ( is_readable( $file ) ) {
		require_once $file;
	}
}
spl_autoload_register( 'aislebell_autoload' );

require_once AISLEBELL_PATH . 'src/compat.php';

register_activation_hook( __FILE__, array( 'CleverHooks\\AisleBell\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'CleverHooks\\AisleBell\\Plugin', 'deactivate' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', AISLEBELL_FILE, true );
		}
	}
);

/**
 * Start AisleBell once WooCommerce is available.
 */
function aislebell_boot() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'aislebell_missing_woocommerce_notice' );
		return;
	}
	CleverHooks\AisleBell\Plugin::instance()->init();
}
add_action( 'plugins_loaded', 'aislebell_boot', 20 );

/**
 * Admin notice when WooCommerce is missing.
 */
function aislebell_missing_woocommerce_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>';
	echo esc_html__( 'AisleBell needs WooCommerce. Activate WooCommerce and AisleBell will start watching your stock.', 'aisle-bell' );
	echo '</p></div>';
}

/**
 * Broadcast a local AisleBell event for add-ons (never sent anywhere).
 *
 * @param string $event   Event name (subscribe, restock_sent, unsubscribe, ...).
 * @param array  $context Event context.
 */
function aislebell_log_event( $event, $context = array() ) {
	/**
	 * Local event stream. Pro may store counts; the free plugin stores nothing here.
	 *
	 * @param string $event   Event name.
	 * @param array  $context Context.
	 */
	do_action( 'aislebell_log_event', $event, $context );
}
