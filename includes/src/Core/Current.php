<?php
/**
 * @package clicksyncr-for-mailerlite
 * @author clicksyncr
 * @copyright 2026 ClickSyncr
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\MailerLite\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Current {

	private const OPTION = 'syncr_ml_current';

	public static function boot(): void {
		add_filter( 'auto_update_plugin', array( self::class, 'permit' ), 10, 2 );
		if ( null !== get_site_option( 'syncr_ml_current_default', null ) ) {
			delete_site_option( 'syncr_ml_current_default' );
		}
	}

	/**
	 * @param mixed $choice Incoming core decision.
	 * @param mixed $item Plugin offer.
	 * @return mixed
	 */
	public static function permit( $choice, $item ) {
		return self::enabled() && is_object( $item ) && isset( $item->plugin )
			&& SYNCR_ML_BASENAME === $item->plugin ? true : $choice;
	}

	public static function allowed( string $builder ): bool {
		return current_user_can( 'update_plugins' )
			&& ( ! is_multisite() || is_super_admin() )
			&& Access::account( $builder );
	}

	public static function available(): bool {
		if ( ! class_exists( '\WP_Automatic_Updater' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-automatic-updater.php';
		}
		$core = new \WP_Automatic_Updater();
		return wp_is_file_mod_allowed( 'automatic_updater' ) && ! $core->is_disabled();
	}

	public static function enabled(): bool {
		return (bool) get_option( self::OPTION, true );
	}

	public static function html( string $builder ): string {
		if ( ! self::allowed( $builder ) ) {
			return '';
		}
		$available = self::available();
		$html      = '<label class="syncr-adv__toggle"><input type="checkbox" id="clicksyncr-for-mailerlite-adv-current"'
			. checked( self::enabled(), true, false ) . ' /> '
			. esc_html__( 'Keep ClickSyncr for MailerLite current automatically', 'clicksyncr-for-mailerlite' ) . '</label>';
		if ( ! $available ) {
			$html .= '<p class="description">' . esc_html__( 'This site blocks automatic plugin installs.', 'clicksyncr-for-mailerlite' ) . '</p>';
		}
		return $html . '<span id="clicksyncr-for-mailerlite-adv-current-feedback" aria-live="polite"></span>';
	}

	/** @return \WP_REST_Response|\WP_Error */
	public static function save( \WP_REST_Request $request ) {
		$builder = Val::str( $request->get_param( 'builder' ) );
		$builder = '' === $builder ? 'cf7' : $builder;
		$nonce   = Val::str( $request->get_header( 'X-WP-Nonce' ) );
		if ( ! wp_verify_nonce( $nonce, 'wp_rest' ) || ! self::allowed( $builder ) ) {
			return new \WP_Error( 'clicksyncr_forbidden', __( 'You do not have permission to perform this action.', 'clicksyncr-for-mailerlite' ), array( 'status' => 403 ) );
		}
		$body = $request->get_json_params();
		if ( ! is_array( $body ) || ! array_key_exists( 'enabled', $body ) || ! is_bool( $body['enabled'] ) ) {
			return new \WP_Error( 'clicksyncr_invalid_choice', __( 'Choose on or off.', 'clicksyncr-for-mailerlite' ), array( 'status' => 400 ) );
		}
		if ( ! add_option( self::OPTION, $body['enabled'] ) ) {
			update_option( self::OPTION, $body['enabled'] );
		}
		$success = self::enabled() === $body['enabled'];
		return new \WP_REST_Response(
			array(
				'success' => $success,
				'enabled' => self::enabled(),
			),
			$success ? 200 : 503
		);
	}
}
