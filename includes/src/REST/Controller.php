<?php
/**
 * @package   clicksyncr-for-mailerlite
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\MailerLite\REST;

use ClickSyncr\MailerLite\API\MailerLiteClient;
use ClickSyncr\MailerLite\CF7\FieldService;
use ClickSyncr\MailerLite\Core\Builder;
use ClickSyncr\MailerLite\Core\Catalog;
use ClickSyncr\MailerLite\Core\Credentials;
use ClickSyncr\MailerLite\Core\Settings;
use ClickSyncr\MailerLite\Core\StatusPreference;
use ClickSyncr\MailerLite\Core\Val;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Controller {
	use Permissions;
	use Connection;

	private const REST_NAMESPACE = 'clicksyncr-ml/v1';

	private const FIELD_ORDER = array( 'email', 'name', 'last_name', 'phone', 'company', 'city', 'country', 'state', 'z_i_p' );

	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		$routes = array(
			'/sync'          => array( 'connect', 'check_permissions' ),
			'/groups'        => array( 'get_groups', 'check_permissions' ),
			'/fields'        => array( 'get_fields', 'check_permissions' ),
			'/save-api-key'  => array( 'save_api_key', 'check_credential_permissions' ),
			'/save-settings' => array( 'save_settings', 'check_permissions' ),
		);

		foreach ( $routes as $route => $handlers ) {
			list( $callback, $permission ) = $handlers;
			register_rest_route(
				self::REST_NAMESPACE,
				$route,
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, $callback ),
					'permission_callback' => array( $this, $permission ),
				)
			);
		}

		register_rest_route(
			self::REST_NAMESPACE,
			'/cf7-fields/(?P<form_id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_cf7_fields' ),
				'permission_callback' => array( $this, 'check_permissions' ),
				'args'                => array(
					'form_id' => array(
						'required'          => true,
						'validate_callback' => static fn ( $param ): bool => is_numeric( $param ),
					),
				),
			)
		);
	}





	private function form_id( \WP_REST_Request $request ): int {
		$params = Val::arr( $request->get_json_params() );

		return Val::int( $params['form_id'] ?? $request->get_param( 'form_id' ) );
	}

	private function saved_key( \WP_REST_Request $request ): string {
		$form_id = $this->form_id( $request );
		if ( $form_id <= 0 ) {
			return '';
		}
		$adapter = $this->adapter( $request );

		return null !== $adapter ? $adapter->key( $form_id ) : ( new \ClickSyncr\MailerLite\Builders\CF7() )->key( $form_id );
	}

	private function adapter( \WP_REST_Request $request ): ?\ClickSyncr\MailerLite\Builders\Adapter {
		$params  = Val::arr( $request->get_json_params() );
		$builder = sanitize_key( Val::str( $params['builder'] ?? $request->get_param( 'builder' ) ) );
		$case    = '' === $builder ? null : Builder::tryFrom( $builder );
		if ( null === $case || Builder::CF7 === $case ) {
			return null;
		}
		$class = Builder::adapter( $case );

		return class_exists( $class ) ? new $class() : null;
	}

	public function connect( \WP_REST_Request $request ): \WP_REST_Response {
		$api_key = $this->saved_key( $request );

		if ( '' === $api_key ) {
			return $this->error_missing_key();
		}

		$response = ( new MailerLiteClient( $api_key ) )->test();
		$success  = ! empty( $response['success'] );

		return new \WP_REST_Response(
			array(
				'success'   => $success,
				'connected' => $success,
				'message'   => Val::str( $response['message'] ?? '' ),
			),
			$success ? 200 : 400
		);
	}

	public function get_groups( \WP_REST_Request $request ): \WP_REST_Response {
		$api_key = $this->saved_key( $request );

		if ( '' === $api_key ) {
			return $this->error_missing_key();
		}

		$response = Catalog::panel_response( $api_key, 'groups' );

		if ( ! $response['success'] ) {
			return $this->error( Val::str( $response['message'] ?? '' ) );
		}

		$field_count = count( Catalog::fields( $api_key ) );

		$groups = array();
		foreach ( Val::arr( $response['data']['data'] ?? null ) as $group ) {
			$group = Val::arr( $group );

			$groups[] = array(
				'id'    => Val::str( $group['id'] ?? '' ),
				'label' => Catalog::group_label(
					Val::str( $group['name'] ?? '' ),
					Val::int( $group['active_count'] ?? 0 ),
					$field_count
				),
			);
		}

		return new \WP_REST_Response(
			array(
				'success' => true,
				'data'    => $groups,
			),
			200
		);
	}

	public function get_fields( \WP_REST_Request $request ): \WP_REST_Response {
		$api_key = $this->saved_key( $request );

		if ( '' === $api_key ) {
			return $this->error_missing_key();
		}

		$response = Catalog::panel_response( $api_key, 'fields' );

		if ( ! $response['success'] ) {
			return $this->error( Val::str( $response['message'] ?? '' ) );
		}

		$raw_fields = Val::arr( $response['data']['data'] ?? null );

		return new \WP_REST_Response(
			array(
				'success' => true,
				'data'    => $this->mappable_fields( $raw_fields ),
			),
			200
		);
	}

	/**
	 * @param array<mixed> $raw_fields
	 * @return list<array{id:string,label:string,type:string}>
	 */
	private function mappable_fields( array $raw_fields ): array {
		$all = array(
			array(
				'id'    => 'email',
				'label' => __( 'Email', 'clicksyncr-for-mailerlite' ),
				'type'  => 'text',
			),
		);

		foreach ( $raw_fields as $field ) {
			$field = Val::arr( $field );
			$key   = Val::str( $field['key'] ?? '' );
			if ( '' === $key ) {
				continue;
			}
			$label = Val::str( $field['name'] ?? '' );
			$type  = Val::str( $field['type'] ?? '' );
			$all[] = array(
				'id'    => $key,
				'label' => '' !== $label ? $label : $key,
				'type'  => '' !== $type ? $type : 'text',
			);
		}

		$order    = array_flip( self::FIELD_ORDER );
		$max_rank = count( self::FIELD_ORDER );

		usort(
			$all,
			static fn ( array $a, array $b ): int =>
				( $order[ $a['id'] ] ?? $max_rank ) <=> ( $order[ $b['id'] ] ?? $max_rank )
		);

		return $all;
	}

	public function get_cf7_fields( \WP_REST_Request $request ): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'success' => true,
				'data'    => FieldService::get_form_fields( Val::int( $request->get_param( 'form_id' ) ) ),
			),
			200
		);
	}



	public function save_settings( \WP_REST_Request $request ): \WP_REST_Response {
		$params  = Val::arr( $request->get_json_params() );
		$form_id = Val::int( $params['form_id'] ?? 0 );

		if ( $form_id <= 0 ) {
			return $this->error( __( 'Form ID is required', 'clicksyncr-for-mailerlite' ) );
		}

		if ( isset( $params['group_id'] ) ) {
			Settings::update( $form_id, 'group_id', sanitize_text_field( Val::str( $params['group_id'] ) ) );
		}

		if ( array_key_exists( 'consent_field', $params ) ) {
			Settings::update( $form_id, 'consent_field', sanitize_text_field( Val::str( $params['consent_field'] ) ) );
		}

		if ( array_key_exists( 'status_preference', $params ) ) {
			Settings::update( $form_id, 'status_preference', StatusPreference::from_setting( $params['status_preference'] ) );
		}

		if ( isset( $params['field_map'] ) ) {
			$clean_map = array();
			foreach ( Val::arr( $params['field_map'] ) as $entry ) {
				$entry    = Val::arr( $entry );
				$ml_field = sanitize_text_field( Val::str( $entry['ml_field'] ?? '' ) );
				if ( '' === $ml_field ) {
					continue;
				}
				$clean_map[] = array(
					'ml_field'  => $ml_field,
					'cf7_field' => sanitize_text_field( Val::str( $entry['cf7_field'] ?? '' ) ),
				);
			}
			Settings::update( $form_id, 'field_map', $clean_map );
		}

		return new \WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Settings saved', 'clicksyncr-for-mailerlite' ),
			),
			200
		);
	}

	private function error_missing_key(): \WP_REST_Response {
		return $this->error( __( 'API key is required', 'clicksyncr-for-mailerlite' ) );
	}

	private function error( string $message, int $status = 400 ): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'success' => false,
				'message' => $message,
			),
			$status
		);
	}
}
