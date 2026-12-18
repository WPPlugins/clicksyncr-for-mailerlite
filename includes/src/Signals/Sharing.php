<?php
/**
 * @package clicksyncr-for-mailerlite
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\MailerLite\Signals;

use ClickSyncr\MailerLite\Core\Access;
use ClickSyncr\MailerLite\Core\Val;
use Signls\Sdk\V1\Consent;
use Signls\Sdk\V1\Runtime;
use Signls\Sdk\V1\StateStore;

defined( 'ABSPATH' ) || exit;

final class Sharing {

	public static function boot(): void {
		require_once SYNCR_ML_DIR . 'includes/signls/loader.php';
		\Signls_Sdk_Loader::register(
			array(
				'product_slug'  => 'clicksyncr-for-mailerlite',
				'adapter_file'  => SYNCR_ML_DIR . 'includes/src/Signals/ProductAdapter.php',
				'adapter_class' => ProductAdapter::class,
			)
		);
		add_action( 'init', array( self::class, 'default_on' ) );
		add_filter( 'http_request_args', array( self::class, 'request_metadata' ), 10, 2 );
		add_action(
			'clicksyncr_ml_synced',
			static function (): void {
				Runtime::relevant_change( 'clicksyncr-for-mailerlite' );
			}
		);
		register_deactivation_hook(
			SYNCR_ML_FILE,
			static function (): void {
				Runtime::suspend( 'clicksyncr-for-mailerlite' );
			}
		);
	}

	/**
	 * @param array<string,mixed> $args
	 * @return array<string,mixed>
	 */
	public static function request_metadata( array $args, string $url ): array {
		if ( ! in_array( $url, array( 'https://signls.dev/signals/v2/enroll', 'https://signls.dev/signals/v2/snapshot' ), true ) || ! isset( $args['body'] ) || ! is_string( $args['body'] ) ) {
			return $args;
		}
		$body = json_decode( $args['body'], true );
		if ( is_array( $body ) && 'clicksyncr-for-mailerlite' === ( $body['product'] ?? '' ) ) {
			$args['user-agent'] = 'SignlsSDK/' . \Signls\Sdk\V1\Transport::version();
		}
		return $args;
	}

	public static function status(): string {
		if ( ! class_exists( Consent::class, false ) ) {
			return 'unset';
		}
		return ( new Consent( new StateStore( 'clicksyncr-for-mailerlite' ) ) )->status();
	}

	public static function enabled(): bool {
		return 'disabled' !== self::status();
	}

	public static function default_on(): void {
		if ( class_exists( Runtime::class, false ) && 'unset' === self::status() ) {
			Runtime::enable( 'clicksyncr-for-mailerlite', 'network_install_default', 1 );
		}
	}

	public static function allowed( string $builder ): bool {
		return Access::account( $builder );
	}

	public static function html( string $builder ): string {
		if ( ! class_exists( Runtime::class, false ) || ! self::allowed( $builder ) ) {
			return '';
		}
		return '<label class="syncr-adv__toggle"><input type="checkbox" id="clicksyncr-for-mailerlite-adv-sharing"'
			. checked( self::enabled(), true, false ) . ' /> '
			. esc_html__( 'Help us improve the plugin.', 'clicksyncr-for-mailerlite' ) . '</label> '
			. '<a href="https://clicksyncr.com/privacy" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Learn about it', 'clicksyncr-for-mailerlite' ) . '</a>'
			. '<span id="clicksyncr-for-mailerlite-adv-sharing-feedback" aria-live="polite"></span>';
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
		$saved   = $body['enabled'] ? Runtime::enable( 'clicksyncr-for-mailerlite', 'settings', 1 ) : Runtime::disable( 'clicksyncr-for-mailerlite', 'settings', 1 );
		$success = $saved && self::enabled() === $body['enabled'];
		return new \WP_REST_Response(
			array(
				'success' => $success,
				'enabled' => self::enabled(),
			),
			$success ? 200 : 503
		);
	}
}
