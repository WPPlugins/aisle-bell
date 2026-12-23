<?php
/**
 * Product edit screen panel: who is waiting, delivery receipts, health, test send, CSV.
 *
 * @package AisleBell
 */

namespace CleverHooks\AisleBell\Admin;

use CleverHooks\AisleBell\Delivery\Dispatcher;
use CleverHooks\AisleBell\Delivery\Send_Log;
use CleverHooks\AisleBell\Detection\Sweep;
use CleverHooks\AisleBell\Privacy\Consent_Receipt;
use CleverHooks\AisleBell\Waitlist\Subscribers;

defined( 'ABSPATH' ) || exit;

/**
 * Product panel.
 */
class Product_Panel {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add' ) );
		add_action( 'admin_post_aislebell_export_csv', array( __CLASS__, 'export_csv' ) );
		add_action( 'admin_post_aislebell_test_send', array( __CLASS__, 'test_send' ) );
	}

	/**
	 * Register the meta box.
	 */
	public static function add() {
		add_meta_box( 'aislebell_waitlist', __( 'AisleBell: waitlist and delivery receipts', 'aisle-bell' ), array( __CLASS__, 'render' ), 'product', 'normal', 'default' );
	}

	/**
	 * Background job health.
	 *
	 * @return array { last_sweep, overdue, stale }
	 */
	public static function health() {
		$overdue = 0;
		if ( function_exists( 'as_get_scheduled_actions' ) ) {
			$overdue = count(
				as_get_scheduled_actions(
					array(
						'group'        => Dispatcher::GROUP,
						'status'       => 'pending',
						'date'         => gmdate( 'Y-m-d H:i:s', time() - 10 * MINUTE_IN_SECONDS ),
						'date_compare' => '<=',
						'per_page'     => 20,
					),
					'ids'
				)
			);
		}
		$last  = Sweep::last();
		$stale = ! $last || ( strtotime( current_time( 'mysql' ) ) - strtotime( $last['time'] ) ) > 3 * HOUR_IN_SECONDS;
		return array(
			'last_sweep' => $last,
			'overdue'    => $overdue,
			'stale'      => $stale,
		);
	}

	/**
	 * Render.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function render( $post ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$product_id = (int) $post->ID;
		$rows       = Subscribers::list_for_product( $product_id );
		$counts     = Subscribers::status_counts( $product_id );
		$log        = Send_Log::recent( $product_id, 15 );
		$health     = self::health();
		$export_url = wp_nonce_url( admin_url( 'admin-post.php?action=aislebell_export_csv&product_id=' . $product_id ), 'aislebell_export_' . $product_id );
		$test_url   = wp_nonce_url( admin_url( 'admin-post.php?action=aislebell_test_send&product_id=' . $product_id ), 'aislebell_test_' . $product_id );
		$user       = wp_get_current_user();
		$test_note  = self::test_result();
		include AISLEBELL_PATH . 'templates/admin/product-panel.php';
	}

	/**
	 * Send a test restock email for this product to the current user.
	 */
	public static function test_send() {
		$product_id = isset( $_GET['product_id'] ) ? absint( $_GET['product_id'] ) : 0;
		check_admin_referer( 'aislebell_test_' . $product_id );
		if ( ! $product_id || ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'edit_post', $product_id ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'aisle-bell' ), 403 );
		}
		$user   = wp_get_current_user();
		$result = Dispatcher::send_test( $product_id, $user->user_email );
		$url    = add_query_arg(
			array(
				'post'           => $product_id,
				'action'         => 'edit',
				'aislebell_test' => $result['ok'] ? 'sent' : 'failed',
			),
			admin_url( 'post.php' )
		);
		wp_safe_redirect( $url . '#aislebell_waitlist' );
		exit;
	}

	/**
	 * Result of the last test send, shown inside the panel.
	 *
	 * WooCommerce hides regular admin notices on product screens, so the
	 * panel shows this itself.
	 *
	 * @return array|null { class, text } or null.
	 */
	public static function test_result() {
		if ( ! isset( $_GET['aislebell_test'] ) || ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only flag after a nonce-checked redirect.
			return null;
		}
		$state = sanitize_key( wp_unslash( $_GET['aislebell_test'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only flag.
		if ( 'sent' === $state ) {
			return array(
				'class' => 'notice-success',
				/* translators: %s: admin email address. */
				'text'  => sprintf( __( 'Test email handed to your mail server for %s. Check that inbox (and spam). The result is in the delivery receipts below.', 'aisle-bell' ), wp_get_current_user()->user_email ),
			);
		}
		return array(
			'class' => 'notice-error',
			'text'  => __( 'The test email could not be sent. The reason is in the delivery receipts below.', 'aisle-bell' ),
		);
	}

	/**
	 * CSV export, including consent receipts.
	 */
	public static function export_csv() {
		$product_id = isset( $_GET['product_id'] ) ? absint( $_GET['product_id'] ) : 0;
		check_admin_referer( 'aislebell_export_' . $product_id );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'aisle-bell' ), 403 );
		}

		$rows = Subscribers::list_for_product( $product_id );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=aislebell-' . $product_id . '-' . gmdate( 'Ymd-His' ) . '.csv' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming CSV to the browser.
		fputcsv( $out, array( 'id', 'email', 'product_id', 'variation_id', 'status', 'consent', 'consent_at', 'consent_version', 'consent_wording', 'source', 'preferred_channel', 'created_at', 'confirmed_at', 'notified_at' ), ',', '"', '\\' );
		foreach ( $rows as $row ) {
			fputcsv(
				$out,
				array(
					$row->id,
					self::csv_safe( $row->email ),
					$row->product_id,
					$row->variation_id,
					$row->status,
					$row->consent,
					$row->consent_at,
					Consent_Receipt::short_label( (string) $row->consent_hash ),
					self::csv_safe( Consent_Receipt::text_for( (string) $row->consent_hash ) ),
					$row->source,
					$row->preferred_channel,
					$row->created_at,
					$row->confirmed_at,
					$row->notified_at,
				),
				',',
				'"',
				'\\'
			);
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired with fopen above.
		exit;
	}

	/**
	 * Neutralise spreadsheet formulas in user-supplied cells.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private static function csv_safe( $value ) {
		$value = (string) $value;
		return ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@' ), true ) ) ? "'" . $value : $value;
	}
}
