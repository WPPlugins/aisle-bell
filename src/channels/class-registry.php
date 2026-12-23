<?php
/**
 * Notification channel registry. Free ships email; add-ons may register more.
 *
 * @package AisleBell
 */

namespace CleverHooks\AisleBell\Channels;

defined( 'ABSPATH' ) || exit;

/**
 * Channels.
 */
class Registry {

	/**
	 * Built-in channels.
	 *
	 * @return array
	 */
	public static function default_channels() {
		return array(
			'email' => array(
				'id'             => 'email',
				'label'          => __( 'Email', 'aisle-bell' ),
				'requires_phone' => false,
				'priority'       => 10,
			),
		);
	}

	/**
	 * All channels (email is always present).
	 *
	 * @return array<string,array>
	 */
	public static function get_channels() {
		/**
		 * Filter notification channels. Each: id, label, requires_phone, priority.
		 *
		 * @param array $channels Channels keyed by id.
		 */
		$channels = apply_filters( 'aislebell_notification_channels', self::default_channels() );
		if ( ! is_array( $channels ) || empty( $channels['email'] ) ) {
			$channels = self::default_channels();
		}
		return $channels;
	}

	/**
	 * Whether any channel needs a phone number field.
	 *
	 * @return bool
	 */
	public static function any_requires_phone() {
		foreach ( self::get_channels() as $channel ) {
			if ( ! empty( $channel['requires_phone'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Channel IDs.
	 *
	 * @return string[]
	 */
	public static function ids() {
		return array_keys( self::get_channels() );
	}
}
