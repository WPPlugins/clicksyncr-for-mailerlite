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


final class Provider {

	public const PREFIX       = 'ml';
	public const SLUG         = 'clicksyncr-for-mailerlite';
	public const TEXTDOMAIN   = 'clicksyncr-for-mailerlite';
	public const PANEL_ID     = 'clicksyncr-for-mailerlite';
	public const CLIENT       = '\\ClickSyncr\\MailerLite\\API\\MailerLiteClient';
	public const OPTION       = '_clicksyncr_ml_settings';
	public const CONSTANT     = 'SYNCR_ML_VER';
	public const STATUS_MODEL = 'active_unconfirmed';
	public const NAME_FIRST   = 'name';
	public const NAME_LAST    = 'last_name';
	public const KEY_HINTS    = 'mailerlite_api_key|MailerLite - Signup forms';

	public const CAPABILITIES = array( 'multi_destination', 'exists_lookup' );

	public static function label(): string {
		return 'MailerLite';
	}

	public static function per_form_line(): string {
		/* translators: %s: provider name */
		return sprintf( __( 'Each form has its own %s API key. Enter it in the ClickSyncr panel of the form.', 'clicksyncr-for-mailerlite' ), self::label() );
	}

	public static function destination( bool $plural = false ): string {
		return $plural ? __( 'groups', 'clicksyncr-for-mailerlite' ) : __( 'group', 'clicksyncr-for-mailerlite' );
	}

	public static function record(): string {
		return __( 'subscriber', 'clicksyncr-for-mailerlite' );
	}

	public static function name_first(): string {
		return self::NAME_FIRST;
	}

	public static function name_last(): string {
		return self::NAME_LAST;
	}

	public static function key_label(): string {
		return __( 'API key', 'clicksyncr-for-mailerlite' );
	}

	public static function key_url(): string {
		return 'https://dashboard.mailerlite.com/integrations/api';
	}

	public static function key_path(): string {
		return __( 'MailerLite → Integrations → API', 'clicksyncr-for-mailerlite' );
	}

	/**
	 * @return array<string,bool>
	 */
	public static function capabilities(): array {
		return array(
			'multi_destination' => true,
			'tags'              => false,
			'exists_lookup'     => true,
			'consent_field'     => true,
			'status_choice'     => true,
		);
	}

	/**
	 * @return array{prefix:string,slug:string,namespace:string,client:string,option:string,constant:string,label:string,textdomain:string,capabilities:array<string,bool>}
	 */
	public static function describe(): array {
		return array(
			'prefix'       => self::PREFIX,
			'slug'         => self::SLUG,
			'namespace'    => 'ClickSyncr\\MailerLite',
			'client'       => self::CLIENT,
			'option'       => self::OPTION,
			'constant'     => self::CONSTANT,
			'label'        => self::label(),
			'textdomain'   => self::TEXTDOMAIN,
			'capabilities' => self::capabilities(),
		);
	}

	/**
	 * @param string $builder The Builder enum value.
	 */
	public static function announce( string $builder ): void {
		do_action( 'clicksyncr_panel_enqueued', self::PREFIX, $builder, self::PANEL_ID );
	}

	public static function register(): void {
		add_filter(
			'clicksyncr_providers',
			static function ( $providers ): array {
				$providers                 = is_array( $providers ) ? $providers : array();
				$providers[ self::PREFIX ] = self::describe();

				return $providers;
			}
		);
		add_filter( 'rest_endpoints', array( Access::class, 'routes' ) );
		add_action( 'rest_api_init', array( self::class, 'register_reveal' ) );
	}

	public static function register_reveal(): void {
		register_rest_route(
			'clicksyncr-' . self::PREFIX . '/v1',
			'/reveal-key',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'reveal_key' ),
				'permission_callback' => array( self::class, 'can_reveal' ),
			)
		);
	}

	/** @return true|\WP_Error */
	public static function can_reveal( \WP_REST_Request $request ) {
		return Access::rest_permission( $request );
	}

	/**
	 * @return array{success:bool,data?:array{key:string},message?:string}
	 */
	public static function reveal_key( \WP_REST_Request $request ): array {
		if ( ! Access::credentials() ) {
			return array( 'success' => false );
		}
		$params  = Val::arr( $request->get_json_params() );
		$form_id = Val::int( $params['form_id'] ?? $request->get_param( 'form_id' ) );
		$builder = (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( Val::str( $params['builder'] ?? $request->get_param( 'builder' ) ) ) );
		$case    = Builder::tryFrom( '' === $builder ? 'cf7' : $builder );
		$class   = null === $case ? '' : Builder::adapter( $case );
		$key     = $form_id > 0 && '' !== $class && class_exists( $class ) ? ( new $class() )->key( $form_id ) : '';
		if ( '' === $key ) {
			return array(
				'success' => false,
				'message' => __( 'No key is saved for this form.', 'clicksyncr-for-mailerlite' ),
			);
		}

		return array(
			'success' => true,
			'data'    => array( 'key' => $key ),
		);
	}
}
