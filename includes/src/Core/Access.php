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

final class Access {

	public static function require_form( string $builder, int $form_id ): void {
		if ( ! self::form( $builder, $form_id ) ) {
			wp_die( esc_html__( 'You do not have permission to save this form.', 'clicksyncr-for-mailerlite' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * @param array<string,mixed> $routes
	 * @return array<string,mixed>
	 */
	public static function routes( array $routes ): array {
		$prefix = '/clicksyncr-ml/v1/';
		foreach ( $routes as $path => &$handlers ) {
			if ( 0 !== strpos( $path, $prefix ) || ! is_array( $handlers ) ) {
				continue;
			}
			foreach ( $handlers as &$handler ) {
				if ( is_array( $handler ) && isset( $handler['callback'], $handler['methods'] ) ) {
					$handler['permission_callback'] = array( self::class, 'rest_permission' );
				}
			}
			unset( $handler );
		}
		unset( $handlers );
		return $routes;
	}

	/** @return true|\WP_Error */
	public static function rest_permission( \WP_REST_Request $request ) {
		$nonce = Val::str( $request->get_header( 'X-WP-Nonce' ) );
		$nonce = '' !== $nonce ? $nonce : Val::str( $request->get_param( '_wpnonce' ) );
		if ( wp_verify_nonce( $nonce, 'wp_rest' ) && self::route_allowed( $request ) ) {
			return true;
		}
		return new \WP_Error( 'clicksyncr_forbidden', __( 'You do not have permission to perform this action.', 'clicksyncr-for-mailerlite' ), array( 'status' => 403 ) );
	}

	public static function route_allowed( \WP_REST_Request $request ): bool {
		$prefix = '/clicksyncr-ml/v1';
		$route = $request->get_route();
		if ( 0 !== strpos( $route, $prefix . '/' ) ) {
			return false;
		}
		$route = substr( $route, strlen( $prefix ) );
		if ( '/advanced/current' === $route ) {
			$builder = Val::str( $request->get_param( 'builder' ) );
			return Current::allowed( '' === $builder ? 'cf7' : $builder );
		}
		if ( '/advanced/sharing' === $route ) {
			$builder = Val::str( $request->get_param( 'builder' ) );
			return class_exists( \ClickSyncr\MailerLite\Signals\Sharing::class ) && \ClickSyncr\MailerLite\Signals\Sharing::allowed( '' === $builder ? 'cf7' : $builder );
		}
		if ( '/notices/act' === $route ) {
			return current_user_can( 'manage_options' );
		}
		$builder = Val::str( $request->get_param( 'builder' ) );
		$builder = '' === $builder ? 'cf7' : $builder;
		if ( ( null !== $request->get_param( 'api_key' ) || null !== $request->get_param( 'apiKey' ) ) && ! self::credentials() ) {
			return false;
		}
		if ( in_array( $route, array( '/sync', '/save-api-key', '/reveal-key', '/advanced/found-key' ), true ) ) {
			return self::credential_request( $request );
		}
		if ( in_array( $route, array( '/advanced/settings', '/advanced/log', '/advanced/log-clear', '/advanced/log-download', '/advanced/report' ), true ) ) {
			return self::account( $builder );
		}
		if ( in_array( $route, array( '/groups', '/fields', '/save-settings', '/advanced/refresh', '/advanced/stats', '/advanced/stats-reset', '/advanced/test', '/advanced/form-reset' ), true ) || 1 === preg_match( '#^/cf7-fields/[0-9]+$#', $route ) ) {
			return self::request( $request );
		}
		return false;
	}

	public static function builder( string $builder ): bool {
		if ( ! Builder::is_active( $builder ) ) {
			return false;
		}
		switch ( $builder ) {
			case 'wpforms':
				return function_exists( 'wpforms_current_user_can' ) && wpforms_current_user_can( 'edit_forms' );
			case 'fluentforms':
				return class_exists( '\FluentForm\App\Modules\Acl\Acl' ) && \FluentForm\App\Modules\Acl\Acl::hasPermission( 'fluentform_forms_manager' );
			case 'ninjaforms':
				return current_user_can( Val::str( apply_filters( 'ninja_forms_admin_all_forms_capabilities', 'manage_options' ) ) );
			case 'forminator':
				return function_exists( 'forminator_get_permission' ) && current_user_can( forminator_get_permission( 'forminator-cform' ) );
			default:
				return current_user_can( Builder::capability( $builder ) ) || ( 'gravity' === $builder && current_user_can( 'gform_full_access' ) );
		}
	}

	public static function account( string $builder ): bool {
		if ( null === Builder::tryFrom( $builder ) || ! Builder::is_active( $builder ) ) {
			return false;
		}
		switch ( $builder ) {
			case 'cf7':
				return current_user_can( 'wpcf7_manage_integration' );
			case 'wpforms':
				return function_exists( 'wpforms_get_capability_manage_options' ) && current_user_can( wpforms_get_capability_manage_options() );
			case 'gravity':
				return current_user_can( 'gravityforms_edit_settings' ) || current_user_can( 'gform_full_access' );
			case 'ninjaforms':
				return current_user_can( Val::str( apply_filters( 'ninja_forms_admin_settings_capabilities', 'manage_options' ) ) );
			case 'fluentforms':
				return class_exists( '\FluentForm\App\Modules\Acl\Acl' ) && \FluentForm\App\Modules\Acl\Acl::hasPermission( 'fluentform_settings_manager' );
			case 'formidable':
				return current_user_can( 'frm_change_settings' );
			case 'forminator':
				return function_exists( 'forminator_get_permission' ) && current_user_can( forminator_get_permission( 'forminator-integrations' ) );
		}
		return false;
	}

	public static function credentials(): bool {
		return current_user_can( 'manage_options' );
	}

	public static function request( \WP_REST_Request $request ): bool {
		$builder = Val::str( $request->get_param( 'builder' ) );
		$builder = '' === $builder ? 'cf7' : $builder;
		if ( ( false !== strpos( $request->get_route(), '/cf7-fields/' ) || false !== strpos( $request->get_route(), '/save-settings' ) ) && 'cf7' !== $builder ) {
			return false;
		}
		return self::form( $builder, Val::int( $request->get_param( 'form_id' ) ) );
	}

	public static function credential_request( \WP_REST_Request $request ): bool {
		$builder = Val::str( $request->get_param( 'builder' ) );
		$builder = '' === $builder ? 'cf7' : $builder;
		return self::credentials() && self::account( $builder ) && self::exists( $builder, Val::int( $request->get_param( 'form_id' ) ) );
	}

	public static function form( string $builder, int $form_id ): bool {
		if ( ! self::exists( $builder, $form_id ) ) {
			return false;
		}
		switch ( $builder ) {
			case 'cf7':
				return current_user_can( 'wpcf7_edit_contact_form', $form_id );
			case 'wpforms':
				return function_exists( 'wpforms_current_user_can' ) && wpforms_current_user_can( 'edit_form_single', $form_id );
			case 'fluentforms':
				return class_exists( '\FluentForm\App\Modules\Acl\Acl' ) && \FluentForm\App\Modules\Acl\Acl::hasPermission( 'fluentform_forms_manager', $form_id );
			case 'gravity':
				return current_user_can( 'gravityforms_edit_forms', $form_id ) || current_user_can( 'gform_full_access' );
			case 'formidable':
				return current_user_can( 'frm_edit_forms', $form_id );
			case 'ninjaforms':
				return current_user_can( Val::str( apply_filters( 'ninja_forms_admin_all_forms_capabilities', 'manage_options' ) ), $form_id );
			case 'forminator':
				return function_exists( 'forminator_get_permission' ) && current_user_can( forminator_get_permission( 'forminator-cform' ), $form_id );
		}
		return false;
	}

	public static function exists( string $builder, int $form_id ): bool {
		if ( null === Builder::tryFrom( $builder ) || $form_id <= 0 || ! Builder::is_active( $builder ) ) {
			return false;
		}
		switch ( $builder ) {
			case 'cf7':
				return 'wpcf7_contact_form' === get_post_type( $form_id );
			case 'wpforms':
				return 'wpforms' === get_post_type( $form_id );
			case 'fluentforms':
				return class_exists( '\FluentForm\App\Api\Form' ) && null !== ( new \FluentForm\App\Api\Form() )->find( $form_id );
			case 'gravity':
				$form = \GFAPI::get_form( $form_id );
				return is_array( $form ) && Val::int( $form['id'] ?? 0 ) === $form_id;
			case 'formidable':
				$form = \FrmForm::getOne( $form_id );
				return is_object( $form ) && $form_id === (int) $form->id;
			case 'ninjaforms':
				foreach ( Val::arr( Ninja_Forms()->form()->get_forms() ) as $form ) {
					if ( is_object( $form ) && method_exists( $form, 'get_id' ) && $form_id === (int) $form->get_id() ) {
						return true;
					}
				}
				return false;
			case 'forminator':
				return 'forminator_forms' === get_post_type( $form_id );
		}
		return false;
	}
}
