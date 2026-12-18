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

final class ConsentField {

	private const META = 'clicksyncr_ml_consent_refused';

	private const KEEP = 600;

	private static bool $refused_now = false;

	public static function message(): string {
		return __( 'This field cannot show consent. Choose an acceptance box, a single checkbox, or a choice with a Yes answer.', 'clicksyncr-for-mailerlite' );
	}

	public static function refused(): string {
		return __( 'The consent field was not changed: the field chosen cannot show consent. Choose an acceptance box, a single checkbox, or a choice with a Yes answer.', 'clicksyncr-for-mailerlite' );
	}

	/**
	 * @param array<array-key,mixed> $fields
	 * @param list<string>           $kinds
	 */
	public static function eligible( array $fields, string $field_id, array $kinds ): bool {
		$id = self::bare( $field_id );
		if ( '' === $id || ! is_array( $fields[ $id ] ?? null ) ) {
			return false;
		}
		$field = $fields[ $id ];
		$kind  = Val::str( $field['kind'] ?? '' );
		if ( array() !== $kinds && ! in_array( $kind, $kinds, true ) ) {
			return false;
		}
		$options = is_array( $field['options'] ?? null ) ? $field['options'] : null;
		if ( in_array( $kind, StatusResolver::BOXES, true ) ) {
			return null === $options || count( $options ) <= 1;
		}
		foreach ( $options ?? array() as $option ) {
			$option = Val::arr( $option );
			foreach ( array( 'value', 'label' ) as $part ) {
				if ( in_array( strtolower( trim( Val::str( $option[ $part ] ?? '' ) ) ), StatusResolver::YES, true ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * @param array<array-key,mixed> $fields
	 * @param list<string>           $kinds
	 * @return array<array-key,mixed>
	 */
	public static function offered( array $fields, array $kinds, string $stored ): array {
		$stored = self::bare( $stored );
		$out    = array();
		foreach ( $fields as $id => $field ) {
			$id = (string) $id;
			if ( self::eligible( $fields, $id, $kinds ) ) {
				$out[ $id ] = $field;
			} elseif ( '' !== $stored && $id === $stored && is_array( $field ) ) {
				/* translators: %s: form field label */
				$field['label'] = sprintf( __( '%s (cannot show consent, choose another)', 'clicksyncr-for-mailerlite' ), Val::str( $field['label'] ?? $id ) );
				$out[ $id ]     = $field;
			}
		}

		return $out;
	}

	/**
	 * @param array<array-key,mixed> $fields
	 * @param list<string>           $kinds
	 */
	public static function unfit( array $fields, array $kinds, string $stored ): bool {
		$stored = self::bare( $stored );

		return '' !== $stored && is_array( $fields[ $stored ] ?? null ) && ! self::eligible( $fields, $stored, $kinds );
	}

	public static function keep( string $builder, int $form_id, string $posted ): ?string {
		$posted = self::bare( $posted );
		if ( '' === $posted || $form_id <= 0 ) {
			return null;
		}
		try {
			$class = Builder::adapter( $builder );
		} catch ( \InvalidArgumentException $e ) {
			return null;
		}
		if ( ! class_exists( $class ) ) {
			return null;
		}
		$adapter = new $class();
		if ( ! $adapter instanceof \ClickSyncr\MailerLite\Builders\Adapter ) {
			return null;
		}
		$stored = Val::str( $adapter->values( $form_id )['consent_field'] ?? '' );
		if ( self::bare( $stored ) === $posted || self::eligible( $adapter->fields( $form_id ), $posted, $adapter->consent_kinds() ) ) {
			return null;
		}

		return $stored;
	}

	public static function refuse( string $builder, int $form_id ): void {
		self::$refused_now = true;
		$user = get_current_user_id();
		if ( $user <= 0 ) {
			return;
		}
		$state                              = Val::arr( get_user_meta( $user, self::META, true ) );
		$state[ $builder . ':' . $form_id ] = time();
		update_user_meta( $user, self::META, $state );
	}

	public static function refusal( string $builder, int $form_id ): string {
		$user  = get_current_user_id();
		$key   = $builder . ':' . $form_id;
		$state = $user > 0 ? Val::arr( get_user_meta( $user, self::META, true ) ) : array();
		$at    = Val::int( $state[ $key ] ?? 0 );
		if ( array_key_exists( $key, $state ) ) {
			unset( $state[ $key ] );
			update_user_meta( $user, self::META, $state );
		}

		return self::$refused_now || $at > time() - self::KEEP ? self::refused() : '';
	}

	public static function bare( string $field_id ): string {
		$field_id = trim( $field_id );
		if ( 1 === preg_match( '/^\{field:(.+)\}$/', $field_id, $m ) || 1 === preg_match( '/^\{inputs\.([^}]+)\}$/', $field_id, $m ) ) {
			return $m[1];
		}

		return $field_id;
	}
}
