<?php
/**
 * Plugin settings with defaults and sanitising.
 *
 * @package AisleBell
 */

namespace CleverHooks\AisleBell\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Settings store (one option array).
 */
class Settings {

	const OPTION_KEY = 'aislebell_settings';

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'                  => 'yes',
			'show_on_simple'           => 'yes',
			'show_on_variable'         => 'yes',
			'button_label'             => __( 'Tell me when it is back', 'aisle-bell' ),
			'email_placeholder'        => __( 'you@example.com', 'aisle-bell' ),
			'success_message'          => __( 'Done. You will get one email from us when this is back on the shelf.', 'aisle-bell' ),
			'already_subscribed'       => __( 'Good news: you are already on the list for this item.', 'aisle-bell' ),
			'require_consent'          => 'yes',
			'consent_text'             => __( 'Email me once when this item is back in stock. I can unsubscribe at any time.', 'aisle-bell' ),
			'double_optin'             => 'no',
			'min_stock'                => 1,
			'fair_waves'               => 'yes',
			'wave_per_unit'            => 2,
			'wave_gap_hours'           => 6,
			'unsubscribe_scope'        => 'product',
			'batch_size'               => 50,
			'retention_days'           => 90,
			'waiting_expiry_days'      => 365,
			'delete_data_on_uninstall' => 'no',
		);
	}

	/**
	 * Swap 1.0 default wording for the 1.1 wording, only where the store never edited it.
	 *
	 * Text a merchant typed themselves is never touched.
	 *
	 * @return int Number of fields updated.
	 */
	public static function refresh_untouched_copy() {
		$stored = get_option( self::OPTION_KEY, null );
		if ( ! is_array( $stored ) ) {
			return 0;
		}
		$old_defaults = array(
			'button_label'       => 'Notify me',
			'email_placeholder'  => 'Your email address',
			'success_message'    => 'Thanks — we will email you when this item is back in stock.',
			'already_subscribed' => 'You are already on the waitlist for this item.',
			'consent_text'       => 'I agree to receive a one-time email when this product is back in stock.',
		);
		$new          = self::defaults();
		$changed      = 0;
		foreach ( $old_defaults as $key => $old ) {
			if ( isset( $stored[ $key ] ) && $old === $stored[ $key ] ) {
				$stored[ $key ] = $new[ $key ];
				++$changed;
			}
		}
		if ( $changed ) {
			update_option( self::OPTION_KEY, $stored );
		}
		return $changed;
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return wp_parse_args( $stored, self::defaults() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key      Key.
	 * @param mixed  $fallback Value when the key is unknown.
	 * @return mixed
	 */
	public static function get( $key, $fallback = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Whether a yes/no setting is on.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function is_yes( $key ) {
		return 'yes' === self::get( $key, 'no' );
	}

	/**
	 * Register with the Settings API.
	 */
	public static function register() {
		register_setting(
			'aislebell_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Sanitise a submitted settings array.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$defaults = self::defaults();
		$output   = $defaults;
		if ( ! is_array( $input ) ) {
			return $output;
		}

		$toggles = array( 'enabled', 'show_on_simple', 'show_on_variable', 'require_consent', 'double_optin', 'fair_waves', 'delete_data_on_uninstall' );
		foreach ( $toggles as $key ) {
			$output[ $key ] = ( isset( $input[ $key ] ) && 'yes' === $input[ $key ] ) ? 'yes' : 'no';
		}

		$texts = array( 'button_label', 'email_placeholder', 'success_message', 'consent_text' );
		foreach ( $texts as $key ) {
			$value          = isset( $input[ $key ] ) ? sanitize_text_field( (string) $input[ $key ] ) : '';
			$output[ $key ] = '' !== $value ? $value : $defaults[ $key ];
		}

		// Kept in storage for backwards compatibility. The public signup endpoint
		// always returns success_message, so this wording is no longer shown.
		$stored                       = get_option( 'aislebell_settings', array() );
		$stored                       = is_array( $stored ) ? $stored : array();
		$output['already_subscribed'] = isset( $stored['already_subscribed'] ) && '' !== (string) $stored['already_subscribed']
			? sanitize_text_field( (string) $stored['already_subscribed'] )
			: $defaults['already_subscribed'];

		$scope                       = isset( $input['unsubscribe_scope'] ) ? sanitize_key( $input['unsubscribe_scope'] ) : 'product';
		$output['unsubscribe_scope'] = in_array( $scope, array( 'product', 'all' ), true ) ? $scope : 'product';

		$output['min_stock']           = self::bounded( $input, 'min_stock', 1, 100000, 1 );
		$output['batch_size']          = self::bounded( $input, 'batch_size', 1, 500, 50 );
		$output['wave_per_unit']       = self::bounded( $input, 'wave_per_unit', 1, 10, 2 );
		$output['wave_gap_hours']      = self::bounded( $input, 'wave_gap_hours', 1, 72, 6 );
		$output['retention_days']      = self::bounded( $input, 'retention_days', 0, 3650, 90 );
		$output['waiting_expiry_days'] = self::bounded( $input, 'waiting_expiry_days', 0, 3650, 365 );

		return $output;
	}

	/**
	 * Integer within bounds.
	 *
	 * @param array  $input    Input.
	 * @param string $key      Key.
	 * @param int    $min      Minimum.
	 * @param int    $max      Maximum.
	 * @param int    $fallback Fallback when missing.
	 * @return int
	 */
	private static function bounded( $input, $key, $min, $max, $fallback ) {
		if ( ! isset( $input[ $key ] ) || '' === $input[ $key ] ) {
			return $fallback;
		}
		return max( $min, min( $max, absint( $input[ $key ] ) ) );
	}

	/**
	 * Store defaults on first activation.
	 */
	public static function maybe_seed() {
		if ( false === get_option( self::OPTION_KEY, false ) ) {
			add_option( self::OPTION_KEY, self::defaults() );
		}
	}
}
