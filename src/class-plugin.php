<?php
/**
 * Plugin bootstrap: wires the modules together.
 *
 * @package AisleBell
 */

namespace CleverHooks\AisleBell;

use CleverHooks\AisleBell\Admin\Product_Panel;
use CleverHooks\AisleBell\Admin\Settings_Page;
use CleverHooks\AisleBell\Core\Schema;
use CleverHooks\AisleBell\Core\Settings;
use CleverHooks\AisleBell\Delivery\Dispatcher;
use CleverHooks\AisleBell\Detection\Stock_Watcher;
use CleverHooks\AisleBell\Detection\Sweep;
use CleverHooks\AisleBell\Privacy\Personal_Data;
use CleverHooks\AisleBell\Privacy\Retention;
use CleverHooks\AisleBell\Storefront\Form;
use CleverHooks\AisleBell\Storefront\Links;
use CleverHooks\AisleBell\Storefront\Signup_Endpoint;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin.
 */
class Plugin {

	/**
	 * Instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Whether init() already ran.
	 *
	 * @var bool
	 */
	private $started = false;

	/**
	 * Singleton.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register every module.
	 */
	public function init() {
		if ( $this->started ) {
			return;
		}
		$this->started = true;

		Schema::maybe_upgrade();

		Stock_Watcher::init();
		Sweep::init();
		Dispatcher::init();
		Form::init();
		Signup_Endpoint::init();
		Links::init();
		Personal_Data::init();
		Retention::init();

		if ( is_admin() ) {
			Settings_Page::init();
			Product_Panel::init();
		}

		/**
		 * Fires when AisleBell has registered its modules (add-ons hook in here).
		 *
		 * @param Plugin $plugin Plugin.
		 */
		do_action( 'aislebell_loaded', $this );
	}

	/**
	 * Activation.
	 */
	public static function activate() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			deactivate_plugins( AISLEBELL_BASENAME );
			wp_die(
				esc_html__( 'AisleBell needs WooCommerce. Install and activate WooCommerce first.', 'aisle-bell' ),
				esc_html__( 'WooCommerce required', 'aisle-bell' ),
				array( 'back_link' => true )
			);
		}
		Schema::install();
		Settings::maybe_seed();
		Links::add_rewrite();
		flush_rewrite_rules();
		delete_transient( 'aislebell_sweep_checked' );
		delete_transient( 'aislebell_retention_checked' );
	}

	/**
	 * Deactivation: stop background jobs; keep data.
	 */
	public static function deactivate() {
		Sweep::unschedule();
		Retention::unschedule();
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), Dispatcher::GROUP );
		}
		flush_rewrite_rules();
	}
}
