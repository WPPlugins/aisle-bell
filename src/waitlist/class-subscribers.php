<?php
/**
 * Waitlist repository: every read and write of waitlist rows goes through here.
 *
 * @package AisleBell
 */

namespace CleverHooks\AisleBell\Waitlist;

use CleverHooks\AisleBell\Core\Schema;
use CleverHooks\AisleBell\Channels\Registry;
use CleverHooks\AisleBell\Privacy\Consent_Receipt;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; rows change on every signup/send, so object caching would only serve stale data.

/**
 * Waitlist rows.
 */
class Subscribers {

	const STATUS_PENDING   = 'pending';
	const STATUS_CONFIRMED = 'confirmed';
	const STATUS_SENDING   = 'sending';
	const STATUS_NOTIFIED  = 'notified';
	const STATUS_FAILED    = 'failed';
	const STATUS_UNSUB     = 'unsubscribed';

	/**
	 * Send attempts before a row is parked as failed.
	 */
	const MAX_ATTEMPTS = 3;

	/**
	 * Add or refresh a signup.
	 *
	 * @param string $email        Email.
	 * @param int    $product_id   Product (parent) ID.
	 * @param int    $variation_id Variation ID or 0.
	 * @param bool   $consent      Whether the shopper ticked the consent box.
	 * @param string $status       pending|confirmed.
	 * @param array  $extras       preferred_channel, phone, meta, source.
	 * @return array|\WP_Error { id, token, status, created, exists? }
	 */
	public static function subscribe( $email, $product_id, $variation_id, $consent, $status, $extras = array() ) {
		global $wpdb;

		$email        = sanitize_email( $email );
		$product_id   = absint( $product_id );
		$variation_id = absint( $variation_id );
		$extras       = is_array( $extras ) ? $extras : array();
		$status       = in_array( $status, array( self::STATUS_PENDING, self::STATUS_CONFIRMED ), true ) ? $status : self::STATUS_CONFIRMED;

		if ( ! is_email( $email ) || ! $product_id ) {
			return new \WP_Error( 'aislebell_invalid', __( 'That email address or product could not be used.', 'aisle-bell' ) );
		}

		$channel = isset( $extras['preferred_channel'] ) ? sanitize_key( $extras['preferred_channel'] ) : 'email';
		if ( ! in_array( $channel, Registry::ids(), true ) ) {
			$channel = 'email';
		}

		$meta = array();
		if ( ! empty( $extras['phone'] ) ) {
			$meta['phone'] = sanitize_text_field( $extras['phone'] );
		}
		if ( ! empty( $extras['meta'] ) && is_array( $extras['meta'] ) ) {
			$meta = array_merge( $meta, $extras['meta'] );
		}

		$source = isset( $extras['source'] ) ? sanitize_key( $extras['source'] ) : 'form';

		$data = array(
			'email'             => $email,
			'product_id'        => $product_id,
			'variation_id'      => $variation_id,
			'status'            => $status,
			'consent'           => $consent ? 1 : 0,
			'preferred_channel' => $channel,
			'meta'              => $meta ? wp_json_encode( $meta ) : null,
		);

		/**
		 * Filter a signup before it is written.
		 *
		 * @param array $data   Row data.
		 * @param array $extras Raw extras from the request.
		 */
		$data = apply_filters( 'aislebell_subscriber_data', $data, $extras );

		/**
		 * Fires before a signup is written.
		 *
		 * @param array $data Row data.
		 */
		do_action( 'aislebell_before_subscribe', $data );

		$receipt  = $data['consent'] ? Consent_Receipt::current_hash() : '';
		$now      = current_time( 'mysql' );
		$existing = self::get_row( $email, $product_id, $variation_id );

		if ( $existing && in_array( $existing->status, array( self::STATUS_UNSUB, self::STATUS_NOTIFIED, self::STATUS_FAILED ), true ) ) {
			// A finished or withdrawn signup starts again from scratch, with a fresh receipt.
			$token = self::generate_token();
			$wpdb->update(
				Schema::table_name(),
				array(
					'status'            => $data['status'],
					'consent'           => $data['consent'],
					'consent_hash'      => $receipt,
					'consent_at'        => $data['consent'] ? $now : null,
					'source'            => $source,
					'token'             => $token,
					'preferred_channel' => $data['preferred_channel'],
					'meta'              => $data['meta'],
					'attempts'          => 0,
					'claim_key'         => '',
					'claimed_at'        => null,
					'created_at'        => $now,
					'confirmed_at'      => self::STATUS_CONFIRMED === $data['status'] ? $now : null,
					'notified_at'       => null,
				),
				array( 'id' => (int) $existing->id ),
				array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s' ),
				array( '%d' )
			);
			$result = array(
				'id'      => (int) $existing->id,
				'token'   => $token,
				'status'  => $data['status'],
				'created' => false,
			);
			/** This action is documented below. */
			do_action( 'aislebell_after_subscribe', $result, $data );
			aislebell_log_event(
				'subscribe_resubscribe',
				array(
					'id'         => $result['id'],
					'product_id' => $product_id,
				)
			);
			return $result;
		}

		if ( $existing ) {
			$result = array(
				'id'      => (int) $existing->id,
				'token'   => $existing->token,
				'status'  => $existing->status,
				'created' => false,
				'exists'  => true,
			);
			/** This action is documented below. */
			do_action( 'aislebell_after_subscribe', $result, $data );
			aislebell_log_event(
				'subscribe_exists',
				array(
					'id'         => $result['id'],
					'product_id' => $product_id,
				)
			);
			return $result;
		}

		$token    = self::generate_token();
		$inserted = $wpdb->insert(
			Schema::table_name(),
			array(
				'email'             => $data['email'],
				'product_id'        => $data['product_id'],
				'variation_id'      => $data['variation_id'],
				'status'            => $data['status'],
				'consent'           => $data['consent'],
				'consent_hash'      => $receipt,
				'consent_at'        => $data['consent'] ? $now : null,
				'source'            => $source,
				'token'             => $token,
				'preferred_channel' => $data['preferred_channel'],
				'meta'              => $data['meta'],
				'created_at'        => $now,
				'confirmed_at'      => self::STATUS_CONFIRMED === $data['status'] ? $now : null,
			),
			array( '%s', '%d', '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( ! $inserted ) {
			return new \WP_Error( 'aislebell_db', __( 'We could not save your request. Please refresh the page and try again.', 'aisle-bell' ) );
		}

		$result = array(
			'id'      => (int) $wpdb->insert_id,
			'token'   => $token,
			'status'  => $data['status'],
			'created' => true,
		);

		/**
		 * Fires after a signup is written (created, refreshed or already present).
		 *
		 * @param array $result Result payload.
		 * @param array $data   Row data.
		 */
		do_action( 'aislebell_after_subscribe', $result, $data );
		aislebell_log_event(
			'subscribe',
			array(
				'id'         => $result['id'],
				'product_id' => $product_id,
				'status'     => $data['status'],
			)
		);
		return $result;
	}

	/**
	 * Decode the JSON meta column.
	 *
	 * @param object $row Row.
	 * @return array
	 */
	public static function get_meta( $row ) {
		if ( empty( $row->meta ) ) {
			return array();
		}
		$decoded = json_decode( (string) $row->meta, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Row by email and product.
	 *
	 * @param string $email        Email.
	 * @param int    $product_id   Product.
	 * @param int    $variation_id Variation.
	 * @return object|null
	 */
	public static function get_row( $email, $product_id, $variation_id = 0 ) {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE email = %s AND product_id = %d AND variation_id = %d LIMIT 1',
				Schema::table_name(),
				sanitize_email( $email ),
				absint( $product_id ),
				absint( $variation_id )
			)
		);
	}

	/**
	 * Row by ID.
	 *
	 * @param int $id Row ID.
	 * @return object|null
	 */
	public static function get_by_id( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table_name(), absint( $id ) ) );
	}

	/**
	 * Row by its private link token.
	 *
	 * @param string $token Token.
	 * @return object|null
	 */
	public static function get_by_token( $token ) {
		global $wpdb;
		$token = preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $token ) );
		if ( '' === $token ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE token = %s LIMIT 1', Schema::table_name(), $token ) );
	}

	/**
	 * Confirm a pending (double opt-in) signup.
	 *
	 * @param string $token Token.
	 * @return bool
	 */
	public static function confirm( $token ) {
		global $wpdb;
		$row = self::get_by_token( $token );
		if ( ! $row || self::STATUS_PENDING !== $row->status ) {
			return false;
		}
		$wpdb->update(
			Schema::table_name(),
			array(
				'status'       => self::STATUS_CONFIRMED,
				'confirmed_at' => current_time( 'mysql' ),
			),
			array( 'id' => (int) $row->id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		aislebell_log_event( 'confirm', array( 'id' => (int) $row->id ) );
		return true;
	}

	/**
	 * Atomically reserve up to $limit confirmed rows (oldest first) for one send.
	 *
	 * A single UPDATE flips rows to "sending" under a unique claim key, so two
	 * overlapping jobs can never pick the same shopper.
	 *
	 * @param int $product_id   Product.
	 * @param int $variation_id Variation.
	 * @param int $limit        Maximum rows.
	 * @return array Claimed rows.
	 */
	public static function claim( $product_id, $variation_id, $limit ) {
		global $wpdb;
		$limit = absint( $limit );
		if ( $limit < 1 ) {
			return array();
		}
		$key   = substr( self::generate_token(), 0, 32 );
		$table = Schema::table_name();
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET status = %s, claim_key = %s, claimed_at = %s WHERE product_id = %d AND variation_id = %d AND status = %s ORDER BY id ASC LIMIT %d',
				$table,
				self::STATUS_SENDING,
				$key,
				current_time( 'mysql' ),
				absint( $product_id ),
				absint( $variation_id ),
				self::STATUS_CONFIRMED,
				$limit
			)
		);
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE claim_key = %s ORDER BY id ASC', $table, $key ) );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Put a claimed row back in the queue (not sent this time).
	 *
	 * @param int $id Row ID.
	 */
	public static function release( $id ) {
		global $wpdb;
		$wpdb->update(
			Schema::table_name(),
			array(
				'status'     => self::STATUS_CONFIRMED,
				'claim_key'  => '',
				'claimed_at' => null,
			),
			array(
				'id'     => absint( $id ),
				'status' => self::STATUS_SENDING,
			),
			array( '%s', '%s', '%s' ),
			array( '%d', '%s' )
		);
	}

	/**
	 * Record a failed attempt: back to the queue, or parked after MAX_ATTEMPTS.
	 *
	 * @param object $row Row.
	 * @return string New status.
	 */
	public static function mark_failed( $row ) {
		global $wpdb;
		$attempts = (int) $row->attempts + 1;
		$status   = $attempts >= self::MAX_ATTEMPTS ? self::STATUS_FAILED : self::STATUS_CONFIRMED;
		$wpdb->update(
			Schema::table_name(),
			array(
				'status'     => $status,
				'attempts'   => $attempts,
				'claim_key'  => '',
				'claimed_at' => null,
			),
			array( 'id' => (int) $row->id ),
			array( '%s', '%d', '%s', '%s' ),
			array( '%d' )
		);
		return $status;
	}

	/**
	 * Mark a row as notified.
	 *
	 * @param int $id Row ID.
	 */
	public static function mark_notified( $id ) {
		global $wpdb;
		$wpdb->update(
			Schema::table_name(),
			array(
				'status'      => self::STATUS_NOTIFIED,
				'notified_at' => current_time( 'mysql' ),
				'claim_key'   => '',
			),
			array( 'id' => absint( $id ) ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Return rows stuck in "sending" (e.g. a PHP fatal mid-batch) to the queue.
	 *
	 * @param int $older_than_minutes Age threshold.
	 * @return int Rows released.
	 */
	public static function release_stale_claims( $older_than_minutes = 30 ) {
		global $wpdb;
		$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - ( absint( $older_than_minutes ) * MINUTE_IN_SECONDS ) );
		return (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET status = %s, claim_key = '', claimed_at = NULL WHERE status = %s AND claimed_at < %s",
				Schema::table_name(),
				self::STATUS_CONFIRMED,
				self::STATUS_SENDING,
				$cutoff
			)
		);
	}

	/**
	 * Unsubscribe by token.
	 *
	 * @param string $token Token.
	 * @param string $scope product|all.
	 * @return bool
	 */
	public static function unsubscribe( $token, $scope = 'product' ) {
		global $wpdb;
		$row = self::get_by_token( $token );
		if ( ! $row ) {
			return false;
		}
		$where = 'all' === $scope ? array( 'email' => $row->email ) : array( 'id' => (int) $row->id );
		$wpdb->update(
			Schema::table_name(),
			array(
				'status'    => self::STATUS_UNSUB,
				'claim_key' => '',
			),
			$where,
			array( '%s', '%s' ),
			array( 'all' === $scope ? '%s' : '%d' )
		);
		aislebell_log_event(
			'unsubscribe',
			array(
				'id'    => (int) $row->id,
				'scope' => $scope,
			)
		);
		return true;
	}

	/**
	 * Confirmed rows for a product, oldest first (read-only view).
	 *
	 * @param int $product_id   Product.
	 * @param int $variation_id Variation.
	 * @param int $limit        Limit.
	 * @param int $offset       Offset.
	 * @return array
	 */
	public static function get_confirmed_for_product( $product_id, $variation_id, $limit = 50, $offset = 0 ) {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE product_id = %d AND variation_id = %d AND status = %s ORDER BY id ASC LIMIT %d OFFSET %d',
				Schema::table_name(),
				absint( $product_id ),
				absint( $variation_id ),
				self::STATUS_CONFIRMED,
				absint( $limit ),
				absint( $offset )
			)
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Count rows for a product.
	 *
	 * @param int         $product_id   Product.
	 * @param int         $variation_id Variation.
	 * @param string|null $status       Status, or null for everything except unsubscribed.
	 * @return int
	 */
	public static function count_for_product( $product_id, $variation_id = 0, $status = null ) {
		global $wpdb;
		if ( $status ) {
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE product_id = %d AND variation_id = %d AND status = %s',
					Schema::table_name(),
					absint( $product_id ),
					absint( $variation_id ),
					$status
				)
			);
		}
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE product_id = %d AND variation_id = %d AND status != %s',
				Schema::table_name(),
				absint( $product_id ),
				absint( $variation_id ),
				self::STATUS_UNSUB
			)
		);
	}

	/**
	 * Status counts for a product (all variations).
	 *
	 * @param int $product_id Product.
	 * @return array status => count
	 */
	public static function status_counts( $product_id ) {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT status, COUNT(*) AS n FROM %i WHERE product_id = %d GROUP BY status', Schema::table_name(), absint( $product_id ) )
		);
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row->status ] = (int) $row->n;
		}
		return $out;
	}

	/**
	 * Rows for a product (admin list / CSV).
	 *
	 * @param int      $product_id   Product.
	 * @param int|null $variation_id Variation or null for all.
	 * @return array
	 */
	public static function list_for_product( $product_id, $variation_id = null ) {
		global $wpdb;
		if ( null === $variation_id ) {
			return (array) $wpdb->get_results(
				$wpdb->prepare( 'SELECT * FROM %i WHERE product_id = %d ORDER BY created_at DESC', Schema::table_name(), absint( $product_id ) )
			);
		}
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE product_id = %d AND variation_id = %d ORDER BY created_at DESC',
				Schema::table_name(),
				absint( $product_id ),
				absint( $variation_id )
			)
		);
	}

	/**
	 * Rows for one email address (privacy export / erase).
	 *
	 * @param string $email Email.
	 * @param int    $limit Limit.
	 * @param int    $offset Offset.
	 * @return array
	 */
	public static function list_for_email( $email, $limit = 100, $offset = 0 ) {
		global $wpdb;
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE email = %s ORDER BY id ASC LIMIT %d OFFSET %d',
				Schema::table_name(),
				sanitize_email( $email ),
				absint( $limit ),
				absint( $offset )
			)
		);
	}

	/**
	 * Delete every row for an email address.
	 *
	 * @param string $email Email.
	 * @return int Rows deleted.
	 */
	public static function delete_for_email( $email ) {
		global $wpdb;
		return (int) $wpdb->delete( Schema::table_name(), array( 'email' => sanitize_email( $email ) ), array( '%s' ) );
	}

	/**
	 * Products/variations that have people waiting.
	 *
	 * @param int $limit Limit.
	 * @return array Objects with product_id, variation_id, waiting.
	 */
	public static function waiting_targets( $limit = 200 ) {
		global $wpdb;
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT product_id, variation_id, COUNT(*) AS waiting FROM %i WHERE status = %s GROUP BY product_id, variation_id ORDER BY MIN(id) ASC LIMIT %d',
				Schema::table_name(),
				self::STATUS_CONFIRMED,
				absint( $limit )
			)
		);
	}

	/**
	 * Delete rows in the given statuses older than a cutoff.
	 *
	 * @param string[] $statuses Statuses.
	 * @param string   $column   Date column to compare.
	 * @param string   $cutoff   MySQL datetime.
	 * @return int Rows deleted.
	 */
	public static function purge( $statuses, $column, $cutoff ) {
		global $wpdb;
		if ( ! in_array( $column, array( 'created_at', 'notified_at', 'confirmed_at' ), true ) || empty( $statuses ) ) {
			return 0;
		}
		$statuses     = array_values( array_map( 'sanitize_key', (array) $statuses ) );
		$placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
		$args         = array_merge( array( Schema::table_name() ), $statuses, array( $column, $cutoff ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Placeholder list is built from a fixed '%s' repeat.
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE status IN ( {$placeholders} ) AND COALESCE( %i, created_at ) < %s", $args ) );
	}

	/**
	 * Random token for private links.
	 *
	 * @return string 32 hex characters.
	 */
	public static function generate_token() {
		return bin2hex( random_bytes( 16 ) );
	}
}
