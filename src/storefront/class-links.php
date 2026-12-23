<?php
/**
 * Private confirm and leave-waitlist links.
 *
 * @package AisleBell
 */

namespace CleverHooks\AisleBell\Storefront;

use CleverHooks\AisleBell\Core\Settings;
use CleverHooks\AisleBell\Waitlist\Subscribers;

defined( 'ABSPATH' ) || exit;

/**
 * Links.
 */
class Links {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrite' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Pretty URLs.
	 */
	public static function add_rewrite() {
		add_rewrite_rule( '^aislebell/(confirm|unsubscribe)/([a-f0-9]+)/?$', 'index.php?aislebell_action=$matches[1]&aislebell_token=$matches[2]', 'top' );
	}

	/**
	 * Query vars.
	 *
	 * @param array $vars Vars.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = 'aislebell_action';
		$vars[] = 'aislebell_token';
		return $vars;
	}

	/**
	 * Leave-waitlist URL (works without pretty permalinks too).
	 *
	 * @param string $token Token.
	 * @return string
	 */
	public static function unsubscribe_url( $token ) {
		return self::url( 'unsubscribe', $token );
	}

	/**
	 * Confirm URL.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	public static function confirm_url( $token ) {
		return self::url( 'confirm', $token );
	}

	/**
	 * Build a link.
	 *
	 * @param string $action confirm|unsubscribe.
	 * @param string $token  Token.
	 * @return string
	 */
	private static function url( $action, $token ) {
		$token = preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $token ) );
		if ( get_option( 'permalink_structure' ) ) {
			return home_url( '/aislebell/' . $action . '/' . $token . '/' );
		}
		return add_query_arg(
			array(
				'aislebell_action' => $action,
				'aislebell_token'  => $token,
			),
			home_url( '/' )
		);
	}

	/**
	 * Handle a link visit.
	 */
	public static function handle() {
		$action = (string) get_query_var( 'aislebell_action' );
		$token  = (string) get_query_var( 'aislebell_token' );
		if ( '' === $action || '' === $token ) {
			return;
		}

		if ( 'confirm' === $action ) {
			$message = Subscribers::confirm( $token )
				? __( 'You are on the list. We will email you once, as soon as it is back.', 'aisle-bell' )
				: __( 'This link has already been used or has expired. If you still want updates, sign up again on the product page.', 'aisle-bell' );
		} elseif ( 'unsubscribe' === $action ) {
			$message = Subscribers::unsubscribe( $token, Settings::get( 'unsubscribe_scope', 'product' ) )
				? __( 'Done. You will not hear from us about this again.', 'aisle-bell' )
				: __( 'We could not find that waitlist request. It may already have been removed.', 'aisle-bell' );
		} else {
			return;
		}

		status_header( 200 );
		nocache_headers();
		$aislebell_message = $message;
		include AISLEBELL_PATH . 'templates/public-message.php';
		exit;
	}
}
