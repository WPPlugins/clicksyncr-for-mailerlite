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

final class SubscriberStatus {
	public const Active      = 'active';
	public const Unconfirmed = 'unconfirmed';

	/** @return list<string> */
	public static function cases(): array {
		return array( self::Active, self::Unconfirmed );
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
