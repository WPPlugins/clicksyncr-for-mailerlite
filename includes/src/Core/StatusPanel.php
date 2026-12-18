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


final class StatusPanel {


	public static function heading(): string {
		return __( 'Override for this form', 'clicksyncr-for-mailerlite' );
	}

	public static function status_label(): string {
		return __( 'Subscriber status', 'clicksyncr-for-mailerlite' );
	}

	public static function consent_label(): string {
		return __( 'Consent field', 'clicksyncr-for-mailerlite' );
	}

	public static function consent_placeholder(): string {
		return __( 'Not used', 'clicksyncr-for-mailerlite' );
	}

	public static function kept_state(): string {
		return '';
	}

	public static function consent_description(): string {
		return __( 'Ticked subscribes them. Unticked sends nothing to MailerLite.', 'clicksyncr-for-mailerlite' );
	}

	public static function hinge_html(): string {
		return '<p style="margin:14px 0 2px;font-size:12px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#787c82">'
			. esc_html( self::heading() ) . '</p>';
	}

	/**
	 * @return array<string,string>
	 */
	public static function status_options( string $api_key ): array {
		return self::status_options_for( Catalog::double_optin( $api_key ) );
	}

	/**
	 * @return array<string,string>
	 */
	public static function status_options_for( ?bool $double_optin ): array {
		unset( $double_optin );

		return array(
			StatusPreference::Account     => __( 'Use MailerLite account setting', 'clicksyncr-for-mailerlite' ),
			StatusPreference::Active      => __( 'Active (can be emailed right away)', 'clicksyncr-for-mailerlite' ),
			StatusPreference::Unconfirmed => __( 'Unconfirmed (must confirm by email first)', 'clicksyncr-for-mailerlite' ),
		);
	}

	public static function confirmation_setting(): string {
		return 'account';
	}

	public static function confirmation_managed(): string {
		return __( 'Double opt-in is an account-wide setting in MailerLite, applied to everything added through the API.', 'clicksyncr-for-mailerlite' );
	}

	public static function confirmation_note(): string {
		return __( 'MailerLite subscribers are Active or Unconfirmed. With double opt-in on, new subscribers start Unconfirmed until they confirm by email. The status choice below can override it for this form.', 'clicksyncr-for-mailerlite' );
	}

	public static function status_explanation(): string {
		return __( 'Use MailerLite account setting follows the account\'s double opt-in. Active and Unconfirmed set the status directly. When a consent field is chosen, it decides instead: see Consent field.', 'clicksyncr-for-mailerlite' );
	}
}
