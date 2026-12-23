<?php
/**
 * Turns a restock into notifications: evaluate stock, plan a wave, claim, send, record.
 *
 * Flow: Stock_Watcher / Sweep -> request_evaluation() -> evaluate() (async)
 * -> deliver() batches (async) -> Send_Log receipts.
 *
 * @package AisleBell
 */

namespace CleverHooks\AisleBell\Delivery;

use CleverHooks\AisleBell\Core\Settings;
use CleverHooks\AisleBell\Waitlist\Subscribers;

defined( 'ABSPATH' ) || exit;

/**
 * Dispatcher.
 */
class Dispatcher {

	const HOOK_EVALUATE = 'aislebell_evaluate';
	const HOOK_DELIVER  = 'aislebell_deliver';
	const GROUP         = 'aislebell';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( self::HOOK_EVALUATE, array( __CLASS__, 'evaluate' ), 10, 2 );
		add_action( self::HOOK_DELIVER, array( __CLASS__, 'deliver' ), 10, 3 );
		// Jobs queued by 1.0.x before an upgrade still run.
		add_action( 'aislebell_send_batch', array( __CLASS__, 'process_batch' ), 10, 3 );
		add_filter( 'woocommerce_email_classes', array( __CLASS__, 'register_emails' ) );
	}

	/**
	 * Register the two WooCommerce emails.
	 *
	 * @param array $emails Emails.
	 * @return array
	 */
	public static function register_emails( $emails ) {
		if ( ! class_exists( 'WC_Email', false ) ) {
			return $emails;
		}
		$emails['AisleBell_Email_Restock'] = new Email_Restock();
		$emails['AisleBell_Email_Confirm'] = new Email_Confirm();
		return $emails;
	}

	/**
	 * Target key for transients.
	 *
	 * @param int $product_id   Product.
	 * @param int $variation_id Variation.
	 * @return string
	 */
	private static function key( $product_id, $variation_id ) {
		return absint( $product_id ) . '_' . absint( $variation_id );
	}

	/**
	 * Whether Action Scheduler is available.
	 *
	 * @return bool
	 */
	private static function has_queue() {
		return function_exists( 'as_enqueue_async_action' ) && function_exists( 'as_has_scheduled_action' );
	}

	/**
	 * Ask for a product/variation to be evaluated. Duplicate requests collapse into one job.
	 *
	 * @param int    $product_id   Parent product ID.
	 * @param int    $variation_id Variation ID or 0.
	 * @param string $source       What noticed the restock.
	 * @return bool Whether a new job was queued (or run inline).
	 */
	public static function request_evaluation( $product_id, $variation_id, $source ) {
		$args = array(
			'product_id'   => absint( $product_id ),
			'variation_id' => absint( $variation_id ),
		);
		set_transient( 'aislebell_src_' . self::key( $product_id, $variation_id ), sanitize_key( $source ), HOUR_IN_SECONDS );

		if ( ! self::has_queue() ) {
			self::evaluate( $args['product_id'], $args['variation_id'] );
			return true;
		}
		if ( self::has_pending( $args, time() + MINUTE_IN_SECONDS ) ) {
			return false;
		}
		as_enqueue_async_action( self::HOOK_EVALUATE, $args, self::GROUP );
		return true;
	}

	/**
	 * Evaluate a target and start a wave if it is in stock and people are waiting.
	 *
	 * @param int $product_id   Parent product ID.
	 * @param int $variation_id Variation ID or 0.
	 * @return string Outcome code (for tests and logs).
	 */
	public static function evaluate( $product_id, $variation_id = 0 ) {
		$product_id   = absint( $product_id );
		$variation_id = absint( $variation_id );
		$key          = self::key( $product_id, $variation_id );
		$source       = get_transient( 'aislebell_src_' . $key );
		$source       = $source ? (string) $source : 'store';
		delete_transient( 'aislebell_src_' . $key );

		if ( ! Settings::is_yes( 'enabled' ) ) {
			return 'disabled';
		}

		$target = wc_get_product( $variation_id ? $variation_id : $product_id );
		if ( ! $target || ! $target->is_in_stock() ) {
			return 'out_of_stock';
		}

		$waiting = Subscribers::count_for_product( $product_id, $variation_id, Subscribers::STATUS_CONFIRMED );
		if ( $waiting < 1 ) {
			return 'nobody_waiting';
		}

		$min = max( 1, (int) Settings::get( 'min_stock', 1 ) );
		if ( $target->managing_stock() && (int) $target->get_stock_quantity() < $min ) {
			if ( 'sweep' !== $source ) {
				Send_Log::add(
					$product_id,
					$variation_id,
					'held',
					$source,
					$waiting,
					/* translators: 1: stock quantity, 2: minimum stock setting. */
					sprintf( __( 'Stock %1$d is below your minimum of %2$d', 'aisle-bell' ), (int) $target->get_stock_quantity(), $min )
				);
			}
			return 'below_minimum';
		}

		if ( get_transient( 'aislebell_inflight_' . $key ) ) {
			return 'in_flight';
		}

		$next = (int) get_transient( 'aislebell_wave_next_' . $key );
		if ( $next > time() ) {
			self::schedule_next_wave( $product_id, $variation_id, $next );
			return 'waiting_for_next_wave';
		}

		$plan = Wave_Planner::plan( $target, $waiting, $product_id, $variation_id );
		if ( $plan['size'] < 1 ) {
			return 'empty_wave';
		}

		if ( null === $plan['stock'] ) {
			/* translators: %d: shoppers waiting. */
			$detail = sprintf( __( 'Emailing all %d waiting (stock not tracked)', 'aisle-bell' ), $plan['waiting'] );
		} else {
			/* translators: 1: wave size, 2: shoppers waiting, 3: units in stock. */
			$detail = sprintf( __( 'Emailing %1$d of %2$d waiting for %3$d in stock', 'aisle-bell' ), $plan['size'], $plan['waiting'], $plan['stock'] );
		}
		Send_Log::add( $product_id, $variation_id, 'signal', $source, $plan['waiting'], '' );
		Send_Log::add( $product_id, $variation_id, 'wave', $source, $plan['size'], $detail );

		aislebell_log_event(
			'restock_queued',
			array(
				'product_id'   => $product_id,
				'variation_id' => $variation_id,
				'count'        => $plan['size'],
				'waiting'      => $plan['waiting'],
				'source'       => $source,
			)
		);

		if ( $plan['waves'] ) {
			$at = time() + ( $plan['gap_hours'] * HOUR_IN_SECONDS );
			set_transient( 'aislebell_wave_next_' . $key, $at, $plan['gap_hours'] * HOUR_IN_SECONDS );
			set_transient( 'aislebell_src_' . $key, 'nextwave', $plan['gap_hours'] * HOUR_IN_SECONDS + HOUR_IN_SECONDS );
			self::schedule_next_wave( $product_id, $variation_id, $at );
		}

		self::queue_delivery( $product_id, $variation_id, $plan['size'] );
		return 'wave_started';
	}

	/**
	 * Evaluate immediately with a known source (used by the sweep and tests).
	 *
	 * @param int    $product_id   Product.
	 * @param int    $variation_id Variation.
	 * @param string $source       Source code.
	 * @return string Outcome.
	 */
	public static function evaluate_from( $product_id, $variation_id, $source ) {
		set_transient( 'aislebell_src_' . self::key( $product_id, $variation_id ), sanitize_key( $source ), HOUR_IN_SECONDS );
		return self::evaluate( $product_id, $variation_id );
	}

	/**
	 * Make sure a single follow-up evaluation exists at $timestamp.
	 *
	 * @param int $product_id   Product.
	 * @param int $variation_id Variation.
	 * @param int $timestamp    When.
	 */
	private static function schedule_next_wave( $product_id, $variation_id, $timestamp ) {
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}
		$args = array(
			'product_id'   => absint( $product_id ),
			'variation_id' => absint( $variation_id ),
		);
		if ( ! self::has_pending( $args ) ) {
			as_schedule_single_action( $timestamp, self::HOOK_EVALUATE, $args, self::GROUP );
		}
	}

	/**
	 * Whether an evaluation for these args is still waiting to run.
	 *
	 * Only pending jobs count: the job that is running right now must still be
	 * able to book the next wave for itself.
	 *
	 * @param array    $args   Job args.
	 * @param int|null $due_by Only count jobs due by this timestamp (null = any time).
	 * @return bool
	 */
	private static function has_pending( $args, $due_by = null ) {
		$query = array(
			'hook'     => self::HOOK_EVALUATE,
			'args'     => $args,
			'group'    => self::GROUP,
			'status'   => \ActionScheduler_Store::STATUS_PENDING,
			'per_page' => 1,
		);
		if ( null !== $due_by ) {
			$query['date']         = as_get_datetime_object( $due_by );
			$query['date_compare'] = '<=';
		}
		$found = as_get_scheduled_actions( $query, 'ids' );
		return ! empty( $found );
	}

	/**
	 * A target sold out: forget the wave gap and any follow-up wave.
	 *
	 * @param int $product_id   Product.
	 * @param int $variation_id Variation.
	 */
	public static function end_waves( $product_id, $variation_id ) {
		$key = self::key( $product_id, $variation_id );
		if ( false === get_transient( 'aislebell_wave_next_' . $key ) ) {
			return;
		}
		delete_transient( 'aislebell_wave_next_' . $key );
		delete_transient( 'aislebell_src_' . $key );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions(
				self::HOOK_EVALUATE,
				array(
					'product_id'   => absint( $product_id ),
					'variation_id' => absint( $variation_id ),
				),
				self::GROUP
			);
		}
	}

	/**
	 * Queue (or run inline) a delivery batch.
	 *
	 * @param int $product_id   Product.
	 * @param int $variation_id Variation.
	 * @param int $quota        Shoppers still to notify in this wave.
	 */
	private static function queue_delivery( $product_id, $variation_id, $quota ) {
		set_transient( 'aislebell_inflight_' . self::key( $product_id, $variation_id ), 1, 15 * MINUTE_IN_SECONDS );
		if ( self::has_queue() ) {
			as_enqueue_async_action(
				self::HOOK_DELIVER,
				array(
					'product_id'   => absint( $product_id ),
					'variation_id' => absint( $variation_id ),
					'quota'        => absint( $quota ),
				),
				self::GROUP
			);
			return;
		}
		self::deliver( $product_id, $variation_id, $quota );
	}

	/**
	 * Send one batch of the current wave.
	 *
	 * @param int $product_id   Product.
	 * @param int $variation_id Variation.
	 * @param int $quota        Shoppers still to notify in this wave.
	 * @return array { sent, failed }
	 */
	public static function deliver( $product_id, $variation_id, $quota ) {
		$product_id   = absint( $product_id );
		$variation_id = absint( $variation_id );
		$quota        = absint( $quota );
		$batch        = min( max( 1, (int) Settings::get( 'batch_size', 50 ) ), $quota );
		$rows         = $quota > 0 ? Subscribers::claim( $product_id, $variation_id, $batch ) : array();

		/**
		 * Filter the shoppers in a delivery batch (1.0-compatible hook).
		 * Rows removed here go back on the waitlist untouched.
		 *
		 * @param array $rows         Claimed rows.
		 * @param int   $product_id   Product.
		 * @param int   $variation_id Variation.
		 * @param int   $limit        Batch size.
		 * @param int   $offset       Always 0.
		 */
		$kept     = apply_filters( 'aislebell_batch_recipients', $rows, $product_id, $variation_id, $batch, 0 );
		$kept     = is_array( $kept ) ? $kept : array();
		$kept_ids = wp_list_pluck( $kept, 'id' );
		foreach ( $rows as $row ) {
			if ( ! in_array( $row->id, $kept_ids, true ) ) {
				Subscribers::release( (int) $row->id );
			}
		}

		$sent   = 0;
		$failed = 0;
		$reason = '';
		Send_Log::begin_capture();
		foreach ( $kept as $row ) {
			Send_Log::clear_error();
			if ( self::notify_subscriber( $row ) ) {
				Subscribers::mark_notified( (int) $row->id );
				++$sent;
			} else {
				Subscribers::mark_failed( $row );
				++$failed;
				$error  = Send_Log::last_error();
				$reason = '' !== $error ? $error : __( 'The mail server did not accept the message', 'aisle-bell' );
			}
		}
		Send_Log::end_capture();

		if ( $sent ) {
			Send_Log::add( $product_id, $variation_id, 'sent', '', $sent, '' );
		}
		if ( $failed ) {
			Send_Log::add( $product_id, $variation_id, 'failed', '', $failed, $reason );
		}

		$key       = self::key( $product_id, $variation_id );
		$remaining = $quota - count( $rows );
		if ( $remaining > 0 && count( $rows ) === $batch && $batch > 0 ) {
			self::queue_delivery( $product_id, $variation_id, $remaining );
		} else {
			delete_transient( 'aislebell_inflight_' . $key );
		}

		return array(
			'sent'   => $sent,
			'failed' => $failed,
		);
	}

	/**
	 * 1.0.x job handler: evaluate the target.
	 *
	 * @param int $product_id   Product.
	 * @param int $variation_id Variation.
	 * @param int $offset       Unused.
	 */
	public static function process_batch( $product_id, $variation_id, $offset = 0 ) {
		unset( $offset );
		self::evaluate( $product_id, $variation_id );
	}

	/**
	 * Notify one shopper on their preferred channel (email unless an add-on handles it).
	 *
	 * @param object $row Waitlist row.
	 * @return bool Sent.
	 */
	public static function notify_subscriber( $row ) {
		$channel = ! empty( $row->preferred_channel ) ? $row->preferred_channel : 'email';

		/**
		 * Filter: send via a non-email channel. Return true when handled.
		 *
		 * @param bool   $handled Already sent.
		 * @param object $row     Row.
		 * @param string $channel Channel ID.
		 */
		$handled = (bool) apply_filters( 'aislebell_send_channel_notification', false, $row, $channel );
		if ( $handled ) {
			aislebell_log_event(
				'restock_sent',
				array(
					'id'      => (int) $row->id,
					'channel' => $channel,
				)
			);
			return true;
		}

		$ok = self::send_restock_email( $row );
		if ( $ok ) {
			aislebell_log_event(
				'restock_sent',
				array(
					'id'      => (int) $row->id,
					'channel' => 'email',
				)
			);
		}
		return $ok;
	}

	/**
	 * Send the back-in-stock email.
	 *
	 * @param object $row Waitlist row (or a stand-in for tests).
	 * @return bool
	 */
	public static function send_restock_email( $row ) {
		$emails = WC()->mailer()->get_emails();
		if ( empty( $emails['AisleBell_Email_Restock'] ) ) {
			return false;
		}
		return (bool) $emails['AisleBell_Email_Restock']->trigger( $row );
	}

	/**
	 * Send the double opt-in confirmation email.
	 *
	 * @param string $email_addr   Email.
	 * @param int    $product_id   Product.
	 * @param int    $variation_id Variation.
	 * @param string $token        Token.
	 * @return bool
	 */
	public static function send_confirm_email( $email_addr, $product_id, $variation_id, $token ) {
		$emails = WC()->mailer()->get_emails();
		if ( empty( $emails['AisleBell_Email_Confirm'] ) ) {
			return false;
		}
		return (bool) $emails['AisleBell_Email_Confirm']->trigger( $email_addr, $product_id, $variation_id, $token );
	}

	/**
	 * Send a test restock email for a product to an admin address and record it.
	 *
	 * @param int    $product_id Product.
	 * @param string $email      Recipient.
	 * @return array { ok, reason }
	 */
	public static function send_test( $product_id, $email ) {
		$product_id = absint( $product_id );
		$row        = (object) array(
			'id'                => 0,
			'email'             => sanitize_email( $email ),
			'product_id'        => $product_id,
			'variation_id'      => 0,
			'status'            => 'test',
			'token'             => str_repeat( '0', 32 ),
			'preferred_channel' => 'email',
			'meta'              => null,
			'attempts'          => 0,
		);
		Send_Log::begin_capture();
		$ok     = self::send_restock_email( $row );
		$reason = Send_Log::end_capture();
		if ( ! $ok && '' === $reason ) {
			$reason = __( 'The mail server did not accept the message', 'aisle-bell' );
		}
		Send_Log::add(
			$product_id,
			0,
			'test',
			'manual',
			$ok ? 1 : 0,
			$ok ? __( 'Delivered to your mail server', 'aisle-bell' ) : $reason
		);
		return array(
			'ok'     => $ok,
			'reason' => $reason,
		);
	}
}
