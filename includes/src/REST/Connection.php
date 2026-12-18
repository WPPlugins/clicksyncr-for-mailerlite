<?php

declare(strict_types=1);

namespace ClickSyncr\MailerLite\REST;

use ClickSyncr\MailerLite\API\MailerLiteClient;
use ClickSyncr\MailerLite\Core\BuilderPanel;
use ClickSyncr\MailerLite\Core\Catalog;
use ClickSyncr\MailerLite\Core\Settings;
use ClickSyncr\MailerLite\Core\Val;
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait Connection {
	public function save_api_key( \WP_REST_Request $request ): \WP_REST_Response {
		$params  = Val::arr( $request->get_json_params() );
		$form_id = Val::int( $params['form_id'] ?? 0 );
		$api_key = Val::str( $params['api_key'] ?? '' );

		if ( $form_id <= 0 ) {
			return $this->error( __( 'Form ID is required', 'clicksyncr-for-mailerlite' ) );
		}
		if ( '' === $api_key ) {
			return $this->error_missing_key();
		}

		$api_key = sanitize_text_field( $api_key );
		$client  = new MailerLiteClient( $api_key );
		$verified = Val::arr( apply_filters( 'clicksyncr_ml_credential_validation', $client->test(), $api_key, $params ) );
		if ( empty( $verified['success'] ) ) {
			$rate_limited = ! empty( Val::arr( $verified['data'] ?? null )['rate_limited'] );
			return new \WP_REST_Response(
				array(
					'success' => false,
					'message' => $rate_limited
						? Val::str( $verified['message'] ?? '' )
						: __( 'Connection could not be verified. Check the API key and try again. Your saved connection has not changed.', 'clicksyncr-for-mailerlite' ),
				),
				400
			);
		}
		$adapter = $this->adapter( $request );
		if ( null !== $adapter ) {
			if ( ! $adapter->store_key( $form_id, $api_key ) ) {
				return new \WP_REST_Response(
					array(
						'success' => false,
						'message' => __( 'The connection could not be saved. Reload the form and try again.', 'clicksyncr-for-mailerlite' ),
					),
					400
				);
			}
		} elseif ( ! Settings::store_api_key( $form_id, $api_key ) ) {
			return $this->error( __( 'The connection could not be saved. Reload the form and try again.', 'clicksyncr-for-mailerlite' ) );
		}

		$groups_response = Catalog::panel_response( $api_key, 'groups' );
		if ( $groups_response['success'] ) {
			$groups = Val::arr( $groups_response['data']['data'] ?? null );

			$first_group_id = Val::str( Val::arr( $groups[0] ?? null )['id'] ?? '' );
			if ( '' !== $first_group_id && null === $adapter && '' === Val::str( Settings::get( $form_id, 'group_id', '' ) ) ) {
				Settings::update( $form_id, 'group_id', $first_group_id );
			}
		}

		$field_count     = 0;
		$fields_response = Catalog::panel_response( $api_key, 'fields_' );
		if ( $fields_response['success'] && null === $adapter ) {
			$raw_fields  = Val::arr( $fields_response['data']['data'] ?? null );
			$field_count = max( 0, count( $this->mappable_fields( $raw_fields ) ) - 1 );

			$saved_by_key = array();
			foreach ( Val::arr( Settings::get( $form_id, 'field_map', array() ) ) as $row ) {
				$row       = Val::arr( $row );
				$ms_field  = Val::str( $row['ml_field'] ?? '' );
				$cf7_field = Val::str( $row['cf7_field'] ?? '' );
				if ( '' !== $ms_field && '' !== $cf7_field ) {
					$saved_by_key[ $ms_field ] = $cf7_field;
				}
			}

			$field_map = array();
			foreach ( $this->mappable_fields( $raw_fields ) as $field ) {
				$field_map[] = array(
					'ml_field'  => $field['id'],
					'cf7_field' => $saved_by_key[ $field['id'] ] ?? '',
				);
			}

			Settings::update( $form_id, 'field_map', $field_map );
		}

		$values = null !== $adapter ? $adapter->values( $form_id ) : array();
		$response = array(
			'success'     => true,
			'connected'   => true,
			'message'     => __( 'API key saved', 'clicksyncr-for-mailerlite' ),
			'group_id'    => null !== $adapter ? Val::str( $values['group_id'] ?? '' ) : Val::str( Settings::get( $form_id, 'group_id', '' ) ),
			'field_count' => $field_count,
		);
		if ( null !== $adapter && 'ninjaforms' === $adapter->builder() ) {
			$response['panel'] = BuilderPanel::render( $adapter, $form_id, $values );
		}

		return new \WP_REST_Response( $response, 200 );
	}
}
