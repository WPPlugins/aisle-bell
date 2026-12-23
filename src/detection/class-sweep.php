<?php
/**
 * Self-healing check: hourly, find in-stock items that still have people waiting.
 *
 * This catches restocks that never fired a WooCommerce hook (direct database
 * writes, sync tools that skip the CRUD layer, a crashed job). It only reads
 * products that have a waitlist, never the whole catalogue.
 *
 * @package AisleBell
 */

namespace CleverHooks\AisleBell\Detection;

use CleverHooks\AisleBell\Core\Settings;
use CleverHooks\AisleBell\Delivery\Dispatcher;
use CleverHooks\AisleBell\Waitlist\Subscribers;

defined( 'ABSPATH' ) || exit;

/**
 * Sweep.
 */
class Sweep {

	const HOOK   = 'aislebell_sweep';
	const OPTION = 'aislebell_last_sweep';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'action_scheduler_init', array( __CLASS__, 'ensure_scheduled' ) );
	}

	/**
	 * Keep one recurring sweep scheduled (checked at most once a day).
	 */
	public static function ensure_scheduled() {
		if ( get_transient( 'aislebell_sweep_checked' ) || ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}
		set_transient( 'aislebell_sweep_checked', 1, DAY_IN_SECONDS );
		if ( ! as_has_scheduled_action( self::HOOK, array(), Dispatcher::GROUP ) ) {
			/**
			 * Filter the sweep interval in seconds (default one hour).
			 *
			 * @param int $interval Seconds.
			 */
			$interval = max( 5 * MINUTE_IN_SECONDS, (int) apply_filters( 'aislebell_sweep_interval', HOUR_IN_SECONDS ) );
			as_schedule_recurring_action( time() + 5 * MINUTE_IN_SECONDS, $interval, self::HOOK, array(), Dispatcher::GROUP );
		}
	}

	/**
	 * Remove the schedule.
	 */
	public static function unschedule() {
		delete_transient( 'aislebell_sweep_checked' );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, array(), Dispatcher::GROUP );
		}
	}

	/**
	 * Run one sweep.
	 *
	 * @return array { checked, healed, released }
	 */
	public static function run() {
		$released = Subscribers::release_stale_claims( 30 );
		$checked  = 0;
		$healed   = 0;

		if ( Settings::is_yes( 'enabled' ) ) {
			foreach ( Subscribers::waiting_targets( 200 ) as $target ) {
				++$checked;
				$product = wc_get_product( $target->variation_id ? (int) $target->variation_id : (int) $target->product_id );
				if ( ! $product || ! $product->is_in_stock() ) {
					continue;
				}
				$outcome = Dispatcher::evaluate_from( (int) $target->product_id, (int) $target->variation_id, 'sweep' );
				if ( 'wave_started' === $outcome ) {
					++$healed;
				}
			}
		}

		$result = array(
			'time'     => current_time( 'mysql' ),
			'checked'  => $checked,
			'healed'   => $healed,
			'released' => $released,
		);
		update_option( self::OPTION, $result, false );
		return $result;
	}

	/**
	 * Last sweep summary.
	 *
	 * @return array|null
	 */
	public static function last() {
		$last = get_option( self::OPTION );
		return is_array( $last ) ? $last : null;
	}
}
