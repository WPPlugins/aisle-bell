<?php
/**
 * Cache-proof signup protection, with no third-party CAPTCHA.
 *
 * Instead of printing a nonce into the page (which page caches freeze and
 * break), the form fetches a short-lived signed token from an uncached REST
 * route when the shopper starts using it. Submissions also pass a hidden
 * spam-trap field and a per-visitor rate limit. Double opt-in, if enabled,
 * is the final check.
 *
 * @package AisleBell
 */

namespace CleverHooks\AisleBell\Storefront;

defined( 'ABSPATH' ) || exit;

/**
 * Guard.
 */
class Guard {

	/**
	 * Token lifetime in seconds.
	 */
	const TTL = 2 * HOUR_IN_SECONDS;

	/**
	 * Minimum token age at submit; bots that fetch and post instantly fail.
	 */
	const MIN_AGE = 1;

	/**
	 * Name of the spam-trap field.
	 */
	const TRAP_FIELD = 'aislebell_website';

	/**
	 * Signature for a payload.
	 *
	 * @param string $payload Payload.
	 * @return string
	 */
	private static function sign( $payload ) {
		return substr( hash_hmac( 'sha256', 'aislebell|' . $payload, wp_salt( 'nonce' ) ), 0, 40 );
	}

	/**
	 * Create a token.
	 *
	 * @param int|null $now Timestamp override (tests).
	 * @return string
	 */
	public static function mint( $now = null ) {
		$ts   = null === $now ? time() : (int) $now;
		$salt = bin2hex( random_bytes( 8 ) );
		return $ts . '.' . $salt . '.' . self::sign( $ts . '|' . $salt );
	}

	/**
	 * Check a token.
	 *
	 * @param string   $token Token.
	 * @param int|null $now   Timestamp override (tests).
	 * @return true|\WP_Error
	 */
	public static function verify( $token, $now = null ) {
		$now   = null === $now ? time() : (int) $now;
		$parts = explode( '.', (string) $token );
		if ( 3 !== count( $parts ) || ! ctype_digit( $parts[0] ) || ! ctype_xdigit( $parts[1] ) ) {
			return new \WP_Error( 'aislebell_token', __( 'This page has been open a while. Please try again.', 'aisle-bell' ) );
		}
		if ( ! hash_equals( self::sign( $parts[0] . '|' . $parts[1] ), $parts[2] ) ) {
			return new \WP_Error( 'aislebell_token', __( 'This page has been open a while. Please try again.', 'aisle-bell' ) );
		}
		$age = $now - (int) $parts[0];
		if ( $age > self::TTL || $age < -60 ) {
			return new \WP_Error( 'aislebell_token_expired', __( 'This page has been open a while. Please try again.', 'aisle-bell' ) );
		}
		if ( $age < self::MIN_AGE ) {
			return new \WP_Error( 'aislebell_too_fast', __( 'That was quick. Please wait a moment and try again.', 'aisle-bell' ) );
		}
		return true;
	}

	/**
	 * Whether the spam trap was filled in.
	 *
	 * @param mixed $value Field value.
	 * @return bool
	 */
	public static function trapped( $value ) {
		return is_string( $value ) && '' !== trim( $value );
	}

	/**
	 * Visitor fingerprint for rate limiting (a keyed hash; the IP itself is never stored).
	 *
	 * @return string
	 */
	private static function visitor_key() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		/**
		 * Filter the client IP used for rate limiting (e.g. behind a trusted proxy).
		 *
		 * @param string $ip IP address.
		 */
		$ip = (string) apply_filters( 'aislebell_client_ip', $ip );
		return 'aislebell_rl_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ), 0, 24 );
	}

	/**
	 * Count an attempt and say whether it is within the limit.
	 *
	 * @return bool
	 */
	public static function allow_attempt() {
		/**
		 * Filter signup attempts allowed per visitor per 10 minutes.
		 *
		 * @param int $limit Attempts.
		 */
		$limit = max( 1, (int) apply_filters( 'aislebell_rate_limit', 8 ) );
		$key   = self::visitor_key();
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return false;
		}
		set_transient( $key, $count + 1, 10 * MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * Clear the current visitor's counter (tests).
	 */
	public static function reset_attempts() {
		delete_transient( self::visitor_key() );
	}
}
