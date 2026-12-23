<?php
/**
 * WordPress privacy tools: export, erase, and suggested policy text.
 *
 * @package AisleBell
 */

namespace CleverHooks\AisleBell\Privacy;

use CleverHooks\AisleBell\Waitlist\Subscribers;

defined( 'ABSPATH' ) || exit;

/**
 * Personal data integration.
 */
class Personal_Data {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
	}

	/**
	 * Register exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['aislebell'] = array(
			'exporter_friendly_name' => __( 'AisleBell waitlists', 'aisle-bell' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['aislebell'] = array(
			'eraser_friendly_name' => __( 'AisleBell waitlists', 'aisle-bell' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export one page of waitlist rows, including the full consent receipt.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page (1-based).
	 * @return array
	 */
	public static function export( $email, $page = 1 ) {
		$per   = 50;
		$rows  = Subscribers::list_for_email( $email, $per, ( max( 1, (int) $page ) - 1 ) * $per );
		$items = array();
		foreach ( $rows as $row ) {
			$product = wc_get_product( $row->variation_id ? (int) $row->variation_id : (int) $row->product_id );
			$data    = array(
				array(
					'name'  => __( 'Product', 'aisle-bell' ),
					'value' => $product ? $product->get_name() : '#' . (int) $row->product_id,
				),
				array(
					'name'  => __( 'Status', 'aisle-bell' ),
					'value' => $row->status,
				),
				array(
					'name'  => __( 'Joined', 'aisle-bell' ),
					'value' => $row->created_at,
				),
				array(
					'name'  => __( 'Consent', 'aisle-bell' ),
					'value' => Consent_Receipt::describe( $row ),
				),
				array(
					'name'  => __( 'Consent wording shown', 'aisle-bell' ),
					'value' => Consent_Receipt::text_for( (string) $row->consent_hash ),
				),
				array(
					'name'  => __( 'Notified', 'aisle-bell' ),
					'value' => (string) $row->notified_at,
				),
				array(
					'name'  => __( 'Channel', 'aisle-bell' ),
					'value' => $row->preferred_channel,
				),
			);
			$items[] = array(
				'group_id'          => 'aislebell',
				'group_label'       => __( 'Back-in-stock waitlists', 'aisle-bell' ),
				'group_description' => __( 'Products you asked to be told about when back in stock.', 'aisle-bell' ),
				'item_id'           => 'aislebell-' . (int) $row->id,
				'data'              => $data,
			);
		}
		return array(
			'data' => $items,
			'done' => count( $rows ) < $per,
		);
	}

	/**
	 * Erase all waitlist rows for an email address.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page (unused; one pass).
	 * @return array
	 */
	public static function erase( $email, $page = 1 ) {
		unset( $page );
		$removed = Subscribers::delete_for_email( $email );
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Suggested privacy policy text.
	 */
	public static function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<p>' . esc_html__( 'If you ask to be told when an out-of-stock product is available, we store your email address, the product, the time you asked, and a record of the consent wording you agreed to. We use it only to send that one notification.', 'aisle-bell' ) . '</p>';
		$text .= '<p>' . esc_html__( 'Requests are deleted automatically after the notification is sent (or after a set period), and you can leave any waitlist with the link in our emails. This data stays on our website and is not shared with third parties.', 'aisle-bell' ) . '</p>';
		wp_add_privacy_policy_content( 'AisleBell', wp_kses_post( $text ) );
	}
}
