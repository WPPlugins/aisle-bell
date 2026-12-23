<?php
/**
 * Data minimisation: remove waitlist data the store no longer needs.
 *
 * Daily job:
 *  - finished rows (notified, unsubscribed, failed) after "retention_days";
 *  - unconfirmed double opt-in requests after 14 days;
 *  - still-waiting rows after "waiting_expiry_days" (0 keeps them);
 *  - delivery log entries after 90 days.
 *
 * @package AisleBell
 */

namespace CleverHooks\AisleBell\Privacy;

use CleverHooks\AisleBell\Core\Settings;
use CleverHooks\AisleBell\Delivery\Dispatcher;
use CleverHooks\AisleBell\Delivery\Send_Log;
use CleverHooks\AisleBell\Waitlist\Subscribers;

defined( 'ABSPATH' ) || exit;

/**
 * Retention.
 */
class Retention {

	const HOOK = 'aislebell_retention';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'action_scheduler_init', array( __CLASS__, 'ensure_scheduled' ) );
	}

	/**
	 * Keep one daily job scheduled.
	 */
	public static function ensure_scheduled() {
		if ( get_transient( 'aislebell_retention_checked' ) || ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}
		set_transient( 'aislebell_retention_checked', 1, DAY_IN_SECONDS );
		if ( ! as_has_scheduled_action( self::HOOK, array(), Dispatcher::GROUP ) ) {
			as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, self::HOOK, array(), Dispatcher::GROUP );
		}
	}

	/**
	 * Remove the schedule.
	 */
	public static function unschedule() {
		delete_transient( 'aislebell_retention_checked' );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, array(), Dispatcher::GROUP );
		}
	}

	/**
	 * MySQL datetime $days ago (site time, matching stored values).
	 *
	 * @param int $days Days.
	 * @return string
	 */
	private static function days_ago( $days ) {
		return gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - ( absint( $days ) * DAY_IN_SECONDS ) );
	}

	/**
	 * Run the clean-up.
	 *
	 * @return array Counts removed.
	 */
	public static function run() {
		$out      = array(
			'finished' => 0,
			'pending'  => 0,
			'waiting'  => 0,
			'log'      => 0,
		);
		$finished = (int) Settings::get( 'retention_days', 90 );
		$waiting  = (int) Settings::get( 'waiting_expiry_days', 365 );

		if ( $finished > 0 ) {
			$out['finished'] = Subscribers::purge(
				array( Subscribers::STATUS_NOTIFIED, Subscribers::STATUS_UNSUB, Subscribers::STATUS_FAILED ),
				'notified_at',
				self::days_ago( $finished )
			);
		}
		$out['pending'] = Subscribers::purge( array( Subscribers::STATUS_PENDING ), 'created_at', self::days_ago( 14 ) );
		if ( $waiting > 0 ) {
			$out['waiting'] = Subscribers::purge( array( Subscribers::STATUS_CONFIRMED ), 'created_at', self::days_ago( $waiting ) );
		}
		$out['log'] = Send_Log::purge_before( self::days_ago( 90 ) );

		update_option( 'aislebell_last_retention', array_merge( array( 'time' => current_time( 'mysql' ) ), $out ), false );
		return $out;
	}
}
