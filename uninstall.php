<?php
/**
 * Uninstall: remove everything only if the store owner opted in.
 *
 * @package AisleBell
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$aislebell_settings = get_option( 'aislebell_settings', array() );
if ( ! is_array( $aislebell_settings ) || empty( $aislebell_settings['delete_data_on_uninstall'] ) || 'yes' !== $aislebell_settings['delete_data_on_uninstall'] ) {
	return;
}

global $wpdb;

foreach ( array( 'aislebell_waitlist', 'aislebell_log' ) as $aislebell_table ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removing our own tables on uninstall.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $aislebell_table ) );
}

foreach ( array( 'aislebell_settings', 'aislebell_db_version', 'aislebell_consent_versions', 'aislebell_last_sweep', 'aislebell_last_retention', 'aislebell_copy_version' ) as $aislebell_option ) {
	delete_option( $aislebell_option );
}

// Transients for waves, sources, in-flight locks and rate limits.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off clean-up of our own transient rows.
$wpdb->query(
	$wpdb->prepare(
		'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s',
		$wpdb->options,
		$wpdb->esc_like( '_transient_aislebell_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_aislebell_' ) . '%'
	)
);

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	foreach ( array( 'aislebell_evaluate', 'aislebell_deliver', 'aislebell_sweep', 'aislebell_retention', 'aislebell_send_batch' ) as $aislebell_hook ) {
		as_unschedule_all_actions( $aislebell_hook );
	}
}
