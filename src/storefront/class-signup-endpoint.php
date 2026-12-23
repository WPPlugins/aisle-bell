<?php
/**
 * REST routes for the signup form: GET /token and POST /subscribe.
 *
 * Both are public by design (shoppers are usually logged out). They are
 * protected by the signed token, the spam trap and the rate limit in Guard.
 * POST /subscribe returns the same success message for new, duplicate and
 * resubscribed addresses so it cannot be used to probe a waitlist. The token
 * proves the form was loaded recently; it does not prove ownership of the email.
 *
 * @package AisleBell
 */

namespace CleverHooks\AisleBell\Storefront;

use CleverHooks\AisleBell\Channels\Registry;
use CleverHooks\AisleBell\Core\Settings;
use CleverHooks\AisleBell\Delivery\Dispatcher;
use CleverHooks\AisleBell\Waitlist\Subscribers;

defined( 'ABSPATH' ) || exit;

/**
 * Signup endpoint.
 */
class Signup_Endpoint {

	const NAMESPACE_V1 = 'aislebell/v1';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Register routes.
	 */
	public static function routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/token',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'token' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NAMESPACE_V1,
			'/subscribe',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'subscribe' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'email'        => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_email',
					),
					'product_id'   => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'variation_id' => array(
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
					'token'        => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * Response that no cache may store.
	 *
	 * @param array $data   Body.
	 * @param int   $status HTTP status.
	 * @return \WP_REST_Response
	 */
	private static function respond( $data, $status = 200 ) {
		$response = new \WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private' );
		$response->header( 'Pragma', 'no-cache' );
		return $response;
	}

	/**
	 * Hand out a fresh signed token.
	 *
	 * @return \WP_REST_Response
	 */
	public static function token() {
		return self::respond(
			array(
				'token'   => Guard::mint(),
				'expires' => time() + Guard::TTL,
			)
		);
	}

	/**
	 * Handle a signup.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function subscribe( $request ) {
		if ( ! Settings::is_yes( 'enabled' ) ) {
			return self::respond( array( 'message' => __( 'Waitlists are paused on this store right now.', 'aisle-bell' ) ), 403 );
		}

		// Spam trap: answer like a success so bots learn nothing.
		if ( Guard::trapped( $request->get_param( Guard::TRAP_FIELD ) ) ) {
			return self::generic_success();
		}

		if ( ! Guard::allow_attempt() ) {
			return self::respond( array( 'message' => __( 'Too many tries from this connection. Please wait a few minutes.', 'aisle-bell' ) ), 429 );
		}

		$valid = Guard::verify( $request->get_param( 'token' ) );
		if ( is_wp_error( $valid ) ) {
			return self::respond(
				array(
					'message' => $valid->get_error_message(),
					'code'    => $valid->get_error_code(),
				),
				400
			);
		}

		$email = (string) $request->get_param( 'email' );
		if ( ! is_email( $email ) ) {
			return self::respond( array( 'message' => __( 'That email address does not look right. Please check it.', 'aisle-bell' ) ), 400 );
		}

		$product_id   = (int) $request->get_param( 'product_id' );
		$variation_id = (int) $request->get_param( 'variation_id' );
		$product      = wc_get_product( $variation_id ? $variation_id : $product_id );
		if ( ! $product || 'publish' !== get_post_status( $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id() ) ) {
			return self::respond( array( 'message' => __( 'We could not find that product.', 'aisle-bell' ) ), 404 );
		}
		if ( $product->is_type( 'variation' ) ) {
			$variation_id = (int) $product->get_id();
			$product_id   = (int) $product->get_parent_id();
		} else {
			$variation_id = 0;
			$product_id   = (int) $product->get_id();
		}
		if ( $product->is_in_stock() ) {
			return self::respond( array( 'message' => __( 'Good news: this is in stock now, so you can order it straight away.', 'aisle-bell' ) ), 409 );
		}

		$consent = (bool) $request->get_param( 'consent' );
		if ( Settings::is_yes( 'require_consent' ) && ! $consent ) {
			return self::respond( array( 'message' => __( 'Please tick the box so we are allowed to email you.', 'aisle-bell' ) ), 400 );
		}

		$extras = array(
			'preferred_channel' => sanitize_key( (string) $request->get_param( 'preferred_channel' ) ),
			'phone'             => '',
			'meta'              => array(),
			'source'            => 'shortcode' === $request->get_param( 'placement' ) ? 'shortcode' : 'form',
		);
		if ( '' === $extras['preferred_channel'] ) {
			$extras['preferred_channel'] = 'email';
		}
		if ( Registry::any_requires_phone() && $request->get_param( 'phone' ) ) {
			$extras['phone'] = sanitize_text_field( (string) $request->get_param( 'phone' ) );
		}

		/**
		 * Filter signup extras (add-ons may read their own fields).
		 *
		 * @param array $extras Extras.
		 */
		$extras = apply_filters( 'aislebell_subscribe_extras', $extras );

		$double = Settings::is_yes( 'double_optin' );
		$status = $double ? Subscribers::STATUS_PENDING : Subscribers::STATUS_CONFIRMED;
		$result = Subscribers::subscribe( $email, $product_id, $variation_id, $consent, $status, $extras );
		if ( is_wp_error( $result ) ) {
			return self::respond( array( 'message' => $result->get_error_message() ), 500 );
		}

		// New pending signups still get a confirm email, but the HTTP body never
		// reveals whether the address was new, already waiting, or unsubscribed.
		if ( empty( $result['exists'] ) && $double && Subscribers::STATUS_PENDING === $result['status'] ) {
			Dispatcher::send_confirm_email( $email, $product_id, $variation_id, $result['token'] );
		}

		return self::generic_success();
	}

	/**
	 * Same success payload for new, duplicate and resubscribed signups (and for
	 * the spam-trap fake success). Does not include waitlist status.
	 *
	 * @return \WP_REST_Response
	 */
	private static function generic_success() {
		return self::respond(
			array(
				'message' => Settings::get( 'success_message' ),
				'status'  => 'ok',
			)
		);
	}
}
