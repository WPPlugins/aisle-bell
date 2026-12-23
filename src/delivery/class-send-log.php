<?php
/**
 * Delivery receipts: a per-product log of restock signals, waves, sends and failures.
 *
 * The log never stores email addresses; it stores counts and reasons only.
 *
 * @package AisleBell
 */

namespace CleverHooks\AisleBell\Delivery;

use CleverHooks\AisleBell\Core\Schema;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Append-only custom log table.

/**
 * Send log.
 */
class Send_Log {

	/**
	 * Last wp_mail failure message seen while capturing.
	 *
	 * @var string
	 */
	private static $mail_error = '';

	/**
	 * Whether wp_mail_failed is currently being captured.
	 *
	 * @var bool
	 */
	private static $capturing = false;

	/**
	 * Append an entry.
	 *
	 * @param int    $product_id   Product.
	 * @param int    $variation_id Variation.
	 * @param string $event        signal|wave|sent|failed|held|test|sweep.
	 * @param string $source       Where it came from (rest, import, sweep, admin, ...).
	 * @param int    $quantity     Count involved.
	 * @param string $detail       Short human-readable detail.
	 */
	public static function add( $product_id, $variation_id, $event, $source = '', $quantity = 0, $detail = '' ) {
		global $wpdb;
		$wpdb->insert(
			Schema::log_table_name(),
			array(
				'product_id'   => absint( $product_id ),
				'variation_id' => absint( $variation_id ),
				'event'        => substr( sanitize_key( $event ), 0, 24 ),
				'source'       => substr( sanitize_key( $source ), 0, 20 ),
				'quantity'     => (int) $quantity,
				'detail'       => mb_substr( sanitize_text_field( $detail ), 0, 255 ),
				'created_at'   => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%s', '%s', '%d', '%s', '%s' )
		);
	}

	/**
	 * Latest entries for a product (all variations).
	 *
	 * @param int $product_id Product.
	 * @param int $limit      Limit.
	 * @return array
	 */
	public static function recent( $product_id, $limit = 15 ) {
		global $wpdb;
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE product_id = %d ORDER BY id DESC LIMIT %d',
				Schema::log_table_name(),
				absint( $product_id ),
				absint( $limit )
			)
		);
	}

	/**
	 * Remove entries older than a cutoff.
	 *
	 * @param string $cutoff MySQL datetime.
	 * @return int
	 */
	public static function purge_before( $cutoff ) {
		global $wpdb;
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', Schema::log_table_name(), $cutoff ) );
	}

	/**
	 * Start listening for wp_mail failures.
	 */
	public static function begin_capture() {
		self::$mail_error = '';
		if ( ! self::$capturing ) {
			add_action( 'wp_mail_failed', array( __CLASS__, 'on_mail_failed' ) );
			self::$capturing = true;
		}
	}

	/**
	 * Stop listening and return the last failure message.
	 *
	 * @return string
	 */
	public static function end_capture() {
		remove_action( 'wp_mail_failed', array( __CLASS__, 'on_mail_failed' ) );
		self::$capturing  = false;
		$error            = self::$mail_error;
		self::$mail_error = '';
		return $error;
	}

	/**
	 * Most recent captured error, without stopping capture.
	 *
	 * @return string
	 */
	public static function last_error() {
		return self::$mail_error;
	}

	/**
	 * Reset the captured error between recipients.
	 */
	public static function clear_error() {
		self::$mail_error = '';
	}

	/**
	 * Record a wp_mail failure.
	 *
	 * @param \WP_Error $error Error.
	 */
	public static function on_mail_failed( $error ) {
		if ( is_wp_error( $error ) ) {
			self::$mail_error = $error->get_error_message();
		}
	}

	/**
	 * Translated label for an event code.
	 *
	 * @param string $event Event.
	 * @return string
	 */
	public static function label( $event ) {
		$labels = array(
			'signal' => __( 'Restock detected', 'aisle-bell' ),
			'wave'   => __( 'Wave started', 'aisle-bell' ),
			'sent'   => __( 'Sent', 'aisle-bell' ),
			'failed' => __( 'Failed', 'aisle-bell' ),
			'held'   => __( 'Held for stock', 'aisle-bell' ),
			'test'   => __( 'Test email', 'aisle-bell' ),
		);
		return isset( $labels[ $event ] ) ? $labels[ $event ] : $event;
	}

	/**
	 * Translated label for a source code.
	 *
	 * @param string $source Source.
	 * @return string
	 */
	public static function source_label( $source ) {
		$labels = array(
			'admin'     => __( 'admin edit', 'aisle-bell' ),
			'rest'      => __( 'REST API', 'aisle-bell' ),
			'import'    => __( 'CSV import', 'aisle-bell' ),
			'cli'       => __( 'WP-CLI', 'aisle-bell' ),
			'cron'      => __( 'scheduled sync', 'aisle-bell' ),
			'order'     => __( 'order/refund', 'aisle-bell' ),
			'store'     => __( 'stock update', 'aisle-bell' ),
			'sweep'     => __( 'self-healing check', 'aisle-bell' ),
			'nextwave'  => __( 'next wave', 'aisle-bell' ),
			'manual'    => __( 'manual', 'aisle-bell' ),
			'dashboard' => __( 'dashboard', 'aisle-bell' ),
		);
		return isset( $labels[ $source ] ) ? $labels[ $source ] : $source;
	}
}
