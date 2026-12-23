<?php
/**
 * Database tables: the waitlist and the delivery log.
 *
 * @package AisleBell
 */

namespace CleverHooks\AisleBell\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades AisleBell tables.
 */
class Schema {

	/**
	 * Schema version. 1.2.0 adds consent receipts, send claims and the delivery log.
	 */
	const DB_VERSION = '1.2.0';

	/**
	 * Waitlist table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'aislebell_waitlist';
	}

	/**
	 * Delivery log table name.
	 *
	 * @return string
	 */
	public static function log_table_name() {
		global $wpdb;
		return $wpdb->prefix . 'aislebell_log';
	}

	/**
	 * Run dbDelta when the stored version differs.
	 */
	public static function maybe_upgrade() {
		if ( self::DB_VERSION !== get_option( 'aislebell_db_version' ) ) {
			self::install();
		}
		if ( '1.1.0' !== get_option( 'aislebell_copy_version' ) ) {
			// Translations load at init, so compare wording then.
			add_action( 'init', array( __CLASS__, 'upgrade_copy' ), 20 );
		}
	}

	/**
	 * One-time swap of untouched 1.0 wording (runs on init).
	 */
	public static function upgrade_copy() {
		Settings::refresh_untouched_copy();
		update_option( 'aislebell_copy_version', '1.1.0', false );
	}

	/**
	 * Create or upgrade both tables.
	 */
	public static function install() {
		global $wpdb;

		$waitlist = self::table_name();
		$log      = self::log_table_name();
		$collate  = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$waitlist} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			email varchar(191) NOT NULL,
			product_id bigint(20) unsigned NOT NULL,
			variation_id bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'confirmed',
			consent tinyint(1) NOT NULL DEFAULT 0,
			consent_hash varchar(64) NOT NULL DEFAULT '',
			consent_at datetime DEFAULT NULL,
			source varchar(20) NOT NULL DEFAULT 'form',
			token varchar(64) NOT NULL DEFAULT '',
			preferred_channel varchar(32) NOT NULL DEFAULT 'email',
			meta longtext NULL,
			attempts smallint(5) unsigned NOT NULL DEFAULT 0,
			claim_key varchar(32) NOT NULL DEFAULT '',
			claimed_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			confirmed_at datetime DEFAULT NULL,
			notified_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY email_product (email, product_id, variation_id),
			KEY product_status (product_id, variation_id, status),
			KEY status_created (status, created_at),
			KEY email_idx (email),
			KEY token_idx (token),
			KEY claim_idx (claim_key)
		) {$collate};
		CREATE TABLE {$log} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			product_id bigint(20) unsigned NOT NULL,
			variation_id bigint(20) unsigned NOT NULL DEFAULT 0,
			event varchar(24) NOT NULL,
			source varchar(20) NOT NULL DEFAULT '',
			quantity int(11) NOT NULL DEFAULT 0,
			detail varchar(255) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY product_time (product_id, created_at),
			KEY created_idx (created_at)
		) {$collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		update_option( 'aislebell_db_version', self::DB_VERSION, false );
	}
}
