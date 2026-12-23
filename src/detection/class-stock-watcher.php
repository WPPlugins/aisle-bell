<?php
/**
 * Notices restocks from every path WooCommerce stock can change through.
 *
 * Covered: admin edits, wc_update_product_stock() (orders, refunds, most
 * inventory sync plugins), product CRUD saves (REST API, CSV import, WP-CLI,
 * custom code). Anything that bypasses WooCommerce entirely (direct SQL) is
 * caught by the hourly Sweep.
 *
 * @package AisleBell
 */

namespace CleverHooks\AisleBell\Detection;

use CleverHooks\AisleBell\Core\Settings;
use CleverHooks\AisleBell\Delivery\Dispatcher;
use CleverHooks\AisleBell\Waitlist\Subscribers;

defined( 'ABSPATH' ) || exit;

/**
 * Stock watcher.
 */
class Stock_Watcher {

	/**
	 * Targets already signalled in this request.
	 *
	 * @var array<string,bool>
	 */
	private static $seen = array();

	/**
	 * True while WooCommerce's product CSV importer is running.
	 *
	 * @var bool
	 */
	private static $importing = false;

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_product_set_stock_status', array( __CLASS__, 'on_status' ), 10, 3 );
		add_action( 'woocommerce_variation_set_stock_status', array( __CLASS__, 'on_status' ), 10, 3 );
		add_action( 'woocommerce_product_object_updated_props', array( __CLASS__, 'on_props' ), 10, 2 );
		add_action( 'woocommerce_product_set_stock', array( __CLASS__, 'on_stock_object' ) );
		add_action( 'woocommerce_variation_set_stock', array( __CLASS__, 'on_stock_object' ) );
		add_filter( 'woocommerce_product_import_pre_insert_product_object', array( __CLASS__, 'flag_import' ) );
	}

	/**
	 * Mark that a CSV import is in progress (filter passthrough).
	 *
	 * @param \WC_Product $product Product.
	 * @return \WC_Product
	 */
	public static function flag_import( $product ) {
		self::$importing = true;
		return $product;
	}

	/**
	 * Stock status changed.
	 *
	 * @param int              $product_id Product or variation ID.
	 * @param string           $status     New status.
	 * @param \WC_Product|null $product    Product.
	 */
	public static function on_status( $product_id, $status, $product = null ) {
		if ( ! in_array( $status, array( 'instock', 'outofstock' ), true ) ) {
			return;
		}
		self::consider( $product ? $product : wc_get_product( $product_id ) );
	}

	/**
	 * Stock quantity changed through wc_update_product_stock().
	 *
	 * @param \WC_Product $product Product.
	 */
	public static function on_stock_object( $product ) {
		self::consider( $product );
	}

	/**
	 * Product saved through CRUD with stock-related props changed.
	 *
	 * @param \WC_Product $product Product.
	 * @param array       $props   Changed props.
	 */
	public static function on_props( $product, $props ) {
		if ( array_intersect( (array) $props, array( 'stock_status', 'stock_quantity', 'manage_stock', 'backorders' ) ) ) {
			self::consider( $product );
		}
	}

	/**
	 * Raise a signal when an in-stock target has people waiting.
	 *
	 * @param \WC_Product|false|null $product Product or variation.
	 * @param string|null            $source  Override the detected source.
	 * @return bool Whether a signal was raised.
	 */
	public static function consider( $product, $source = null ) {
		if ( ! $product instanceof \WC_Product || ! Settings::is_yes( 'enabled' ) ) {
			return false;
		}
		if ( $product->is_type( 'variable' ) ) {
			// Variable parents are handled per variation.
			return false;
		}
		$variation_id = $product->is_type( 'variation' ) ? (int) $product->get_id() : 0;
		$product_id   = $variation_id ? (int) $product->get_parent_id() : (int) $product->get_id();
		if ( ! $product->is_in_stock() ) {
			// Sold out again: the current run of waves is over; the next restock starts fresh.
			Dispatcher::end_waves( $product_id, $variation_id );
			return false;
		}
		$key = $product_id . '_' . $variation_id;
		if ( isset( self::$seen[ $key ] ) ) {
			return false;
		}
		self::$seen[ $key ] = true;

		if ( Subscribers::count_for_product( $product_id, $variation_id, Subscribers::STATUS_CONFIRMED ) < 1 ) {
			return false;
		}
		return Dispatcher::request_evaluation( $product_id, $variation_id, null === $source ? self::detect_source() : $source );
	}

	/**
	 * Best guess at what changed the stock.
	 *
	 * @return string
	 */
	public static function detect_source() {
		if ( self::$importing ) {
			return 'import';
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return 'rest';
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return 'cli';
		}
		if ( wp_doing_cron() ) {
			return 'cron';
		}
		if ( did_action( 'woocommerce_checkout_order_processed' ) || did_action( 'woocommerce_order_refunded' ) ) {
			return 'order';
		}
		if ( is_admin() ) {
			return 'admin';
		}
		return 'store';
	}

	/**
	 * Forget per-request de-duplication (used by tests).
	 */
	public static function reset() {
		self::$seen      = array();
		self::$importing = false;
	}
}
