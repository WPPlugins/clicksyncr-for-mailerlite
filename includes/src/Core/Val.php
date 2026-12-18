<?php
/**
 * @package   clicksyncr-for-mailerlite
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\MailerLite\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Val {

	/**
	 * @param mixed $value
	 */
	public static function str( $value ): string {
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * @param mixed $value
	 */
	public static function str_or( $value, string $fallback ): string {
		$str = self::str( $value );
		return '' !== $str ? $str : $fallback;
	}

	/**
	 * @param mixed $value
	 */
	public static function int( $value ): int {
		return is_numeric( $value ) ? (int) $value : 0;
	}

	/**
	 * @return array<mixed>
	 * @param mixed $value
	 */
	public static function arr( $value ): array {
		return is_array( $value ) ? $value : array();
	}

	/**
	 * @param mixed $value
	 */
	public static function flat( $value ): string {
		return is_scalar( $value ) ? trim( (string) $value ) : implode( ', ', self::str_list( $value ) );
	}

	/**
	 * @return list<string>
	 * @param mixed $value
	 */
	public static function str_list( $value ): array {
		$out = array();
		foreach ( self::arr( $value ) as $member ) {
			$member = self::str( $member );
			if ( '' !== $member ) {
				$out[] = $member;
			}
		}
		return $out;
	}

	public static function get( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- single audited input gate; unslashed, narrowed and sanitized here.
		return sanitize_text_field( self::str( wp_unslash( $_GET[ $key ] ?? '' ) ) );
	}

	public static function get_int( string $key ): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- single audited input gate; unslashed and cast to a non-negative int here.
		return absint( self::str( wp_unslash( $_GET[ $key ] ?? '' ) ) );
	}

	public static function post( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- single audited input gate; callers verify nonces, value is unslashed, narrowed, and sanitized here.
		$raw = wp_unslash( $_POST[ $key ] ?? '' );

		return sanitize_text_field( self::str( $raw ) );
	}

	/** @return list<int> */
	public static function post_ids( string $key ): array {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- native ID parser sanitizes every member; callers verify the request nonce.
		return array_values( wp_parse_id_list( self::arr( wp_unslash( $_POST[ $key ] ?? array() ) ) ) );
	}

	/**
	 * @return array<string,string>
	 * @param mixed $value
	 */
	public static function str_map( $value ): array {
		$out = array();
		foreach ( self::arr( $value ) as $key => $member ) {
			$member = self::str( $member );
			if ( '' !== $member ) {
				$out[ (string) $key ] = $member;
			}
		}
		return $out;
	}
}
