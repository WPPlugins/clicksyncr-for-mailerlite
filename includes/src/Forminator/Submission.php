<?php
/**
 * @package clicksyncr-for-mailerlite
 */

declare(strict_types=1);

namespace ClickSyncr\MailerLite\Forminator;

use ClickSyncr\MailerLite\Core\Val;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Submission {

	/**
	 * @param array<array-key,mixed> $submitted
	 * @param array<array-key,mixed> $original
	 * @return array<array-key,mixed>
	 */
	public static function normalize( array $submitted, array $original ): array {
		foreach ( $submitted as $element => $value ) {
			if ( ! is_string( $element ) || 0 !== strpos( $element, 'textarea-' ) || ! is_string( $value ) ) {
				continue;
			}
			$source = $original[ $element ] ?? null;
			if ( ! is_string( $source ) || Val::flat( wp_kses_post( $source ) ) !== Val::flat( $value ) ) {
				continue;
			}
			$decoded = wp_specialchars_decode( $value, ENT_QUOTES );
			$plain   = sanitize_textarea_field( $source );
			$submitted[ $element ] = $decoded === $plain ? $decoded : $plain;
		}
		return $submitted;
	}
}
