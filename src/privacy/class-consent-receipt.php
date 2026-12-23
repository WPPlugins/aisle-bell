<?php
/**
 * Consent receipts: proof of exactly what wording a shopper agreed to, and when.
 *
 * Each distinct consent wording is fingerprinted (SHA-256) and kept in a small
 * versions option, so a receipt on a row can always be expanded back to the
 * exact sentence that was on screen, even after the setting is edited.
 *
 * @package AisleBell
 */

namespace CleverHooks\AisleBell\Privacy;

use CleverHooks\AisleBell\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Consent wording versions.
 */
class Consent_Receipt {

	const OPTION_KEY = 'aislebell_consent_versions';

	/**
	 * Fingerprint of the current consent wording, registering it if new.
	 *
	 * @return string 64-character hash.
	 */
	public static function current_hash() {
		$text = (string) Settings::get( 'consent_text', '' );
		$hash = hash( 'sha256', $text );
		$all  = self::versions();
		if ( ! isset( $all[ $hash ] ) ) {
			$all[ $hash ] = array(
				'text'       => $text,
				'first_used' => current_time( 'mysql' ),
			);
			update_option( self::OPTION_KEY, $all, false );
		}
		return $hash;
	}

	/**
	 * All known wordings.
	 *
	 * @return array hash => { text, first_used }
	 */
	public static function versions() {
		$all = get_option( self::OPTION_KEY, array() );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * Wording for a fingerprint.
	 *
	 * @param string $hash Hash.
	 * @return string Empty when unknown.
	 */
	public static function text_for( $hash ) {
		$all = self::versions();
		return isset( $all[ $hash ]['text'] ) ? (string) $all[ $hash ]['text'] : '';
	}

	/**
	 * Short human label for a receipt, e.g. "v3f9a1c2".
	 *
	 * @param string $hash Hash.
	 * @return string
	 */
	public static function short_label( $hash ) {
		return '' === $hash ? '' : 'v' . substr( $hash, 0, 8 );
	}

	/**
	 * One-line receipt summary for a row (admin list, CSV, export).
	 *
	 * @param object $row Waitlist row.
	 * @return string
	 */
	public static function describe( $row ) {
		if ( empty( $row->consent ) ) {
			return __( 'No consent checkbox was shown', 'aisle-bell' );
		}
		$parts = array(
			/* translators: %s: date and time consent was given. */
			sprintf( __( 'Agreed %s', 'aisle-bell' ), (string) $row->consent_at ),
		);
		if ( ! empty( $row->consent_hash ) ) {
			$parts[] = self::short_label( $row->consent_hash );
		}
		if ( ! empty( $row->confirmed_at ) && 'pending' !== $row->status ) {
			/* translators: %s: date and time the signup was confirmed. */
			$parts[] = sprintf( __( 'confirmed %s', 'aisle-bell' ), (string) $row->confirmed_at );
		}
		return implode( ' · ', $parts );
	}
}
