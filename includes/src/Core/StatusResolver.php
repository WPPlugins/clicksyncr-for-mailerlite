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

final class StatusResolver {

	public const YES = array( '1', 'true', 'on', 'yes', 'checked' );

	private const NO = array( '0', 'false', 'off', 'no', 'unchecked', 'not checked' );

	public const BOXES = array( 'acceptance', 'checkbox', 'gdpr-checkbox', 'gdprcheckbox', 'consent', 'listcheckbox', 'input_checkbox', 'terms_and_condition', 'gdpr_agreement' );

	/**
	 * @param array<mixed> $posted_data
	 */
	public static function resolve(
		string $preference,
		string $consent_field,
		array $posted_data,
		string $kind = ''
	): ?string {
		return self::resolve_value( $preference, $consent_field, $posted_data[ $consent_field ] ?? '', $kind );
	}

	/**
	 * @param mixed $consent_value
	 */
	public static function resolve_value(
		string $preference,
		string $consent_field,
		$consent_value,
		string $kind = ''
	): ?string {
		if ( '' === $consent_field ) {
			return StatusPreference::to_status( $preference );
		}

		return self::consent_given( $consent_value, $kind )
			? SubscriberStatus::Active
			: SubscriberStatus::Unconfirmed;
	}

	/**
	 * @param array<array-key,mixed> $fields
	 */
	public static function kind( array $fields, string $consent_field ): string {
		return Val::str( Val::arr( $fields[ $consent_field ] ?? null )['kind'] ?? '' );
	}

	/**
	 * @param mixed $raw
	 */
	public static function consent_given( $raw, string $kind = '' ): bool {
		$answers = is_array( $raw ) ? $raw : array( $raw );
		foreach ( $answers as $answer ) {
			if ( ! is_scalar( $answer ) ) {
				continue;
			}
			$answer = strtolower( trim( (string) $answer ) );
			if ( '' === $answer || in_array( $answer, self::NO, true ) ) {
				continue;
			}
			if ( in_array( $answer, self::YES, true ) || in_array( $kind, self::BOXES, true ) ) {
				return true;
			}
		}

		return false;
	}
}
