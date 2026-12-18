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


final class StatusPreference {

	public const Account     = 'account';
	public const Active      = 'active';
	public const Unconfirmed = 'unconfirmed';

	public const FALLBACK = 'active';

	/**
	 * @param mixed $raw
	 */
	public static function from_setting( $raw ): string {
		return self::tryFrom( Val::str( $raw ) ) ?? self::from( self::FALLBACK );
	}

	public static function to_status( string $preference ): ?string {
		switch ( $preference ) {
			case self::Account:
				return null;
			case self::Active:
				return SubscriberStatus::Active;
			case self::Unconfirmed:
				return SubscriberStatus::Unconfirmed;
		}
		throw new \InvalidArgumentException( 'Unknown status.' );
	}

	public static function label( string $preference ): string {
		switch ( $preference ) {
			case self::Account:
				return __( 'Use MailerLite account setting', 'clicksyncr-for-mailerlite' );
			case self::Active:
				return __( 'Active', 'clicksyncr-for-mailerlite' );
			case self::Unconfirmed:
				return __( 'Unconfirmed', 'clicksyncr-for-mailerlite' );
		}
		throw new \InvalidArgumentException( 'Unknown status.' );
	}

	/**
	 * @return array<string,string>
	 */
	public static function options(): array {
		$options = array();
		foreach ( self::cases() as $case ) {
			$options[ $case ] = self::label( $case );
		}
		return $options;
	}

	/** @return list<string> */
	public static function cases(): array {
		return array( self::Account, self::Active, self::Unconfirmed );
	}

	// phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Backed-enum compatibility API.
	public static function tryFrom( string $value ): ?string {
		return in_array( $value, self::cases(), true ) ? $value : null;
	}
	public static function from( string $value ): string {
		if ( null === self::tryFrom( $value ) ) {
			throw new \InvalidArgumentException( 'Unknown status.' );
		}
		return $value;
	}
}
