<?php
/**
 * WooCommerce > AisleBell settings screen (tabs extendable by add-ons).
 *
 * @package AisleBell
 */

namespace CleverHooks\AisleBell\Admin;

use CleverHooks\AisleBell\Core\Settings;
use CleverHooks\AisleBell\Detection\Sweep;

defined( 'ABSPATH' ) || exit;

/**
 * Settings page.
 */
class Settings_Page {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( Settings::class, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . AISLEBELL_BASENAME, array( __CLASS__, 'plugin_links' ) );
	}

	/**
	 * Plugins screen links: Settings, plus one quiet Pro link.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function plugin_links( $links ) {
		$settings = '<a href="' . esc_url( admin_url( 'admin.php?page=aislebell' ) ) . '">' . esc_html__( 'Settings', 'aisle-bell' ) . '</a>';
		$pro      = '<a href="' . esc_url( AISLEBELL_PRO_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Pro add-on', 'aisle-bell' ) . '</a>';
		array_unshift( $links, $settings, $pro );
		return $links;
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		add_submenu_page( 'woocommerce', __( 'AisleBell', 'aisle-bell' ), __( 'AisleBell', 'aisle-bell' ), 'manage_woocommerce', 'aislebell', array( __CLASS__, 'render' ) );
		/**
		 * After the AisleBell menu is registered (add-ons may add pages).
		 */
		do_action( 'aislebell_admin_menu' );
	}

	/**
	 * Admin CSS on our screens and product edit screens.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( $hook, 'aislebell' ) && 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'aislebell-admin', AISLEBELL_URL . 'assets/css/admin.css', array(), AISLEBELL_VERSION );
	}

	/**
	 * Render.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$s = Settings::all();

		/**
		 * Filter admin tabs (id => label). Free has "settings".
		 *
		 * @param array $tabs Tabs.
		 */
		$tabs    = apply_filters( 'aislebell_admin_tabs', array( 'settings' => __( 'Settings', 'aisle-bell' ) ) );
		$current = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab switch.
		if ( ! isset( $tabs[ $current ] ) ) {
			$current = 'settings';
		}
		$last_sweep = Sweep::last();
		include AISLEBELL_PATH . 'templates/admin/settings.php';
	}
}
