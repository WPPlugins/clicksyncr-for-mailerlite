<?php
/**
 * @package   clicksyncr-for-mailerlite
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\MailerLite\API;

use ClickSyncr\MailerLite\Core\SubscriberStatus;
use ClickSyncr\MailerLite\Core\Val;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MailerLiteClient {

	/**
	 * @readonly
	 */
	private string $api_key;
	private const API_BASE   = 'https://connect.mailerlite.com/api';
	private const PAGE_LIMIT = 100;

	private const ID_PATTERN = '/^[1-9][0-9]{0,63}$/';

	private const FIELD_TYPES = array( 'text', 'number', 'date' );

	private const METADATA_KEYS = array( 'ip_address', 'optin_ip', 'subscribed_at', 'opted_in_at', 'resubscribe' );

	private const IMPORT_MAX = 1000;


	public function __construct( string $api_key ) {
		$this->api_key = $api_key;
	}

	/**
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	public function test(): array {
		$response = $this->get( '/groups?limit=1' );

		return array(
			'success' => $response['success'],
			'message' => $response['success']
				? __( 'Successfully connected to MailerLite', 'clicksyncr-for-mailerlite' )
				: Val::str_or( $response['message'], __( 'Failed to connect to MailerLite', 'clicksyncr-for-mailerlite' ) ),
			'data'    => $response['data'],
		);
	}

	/**
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	public function get_groups(): array {
		return $this->get( '/groups?limit=' . self::PAGE_LIMIT . '&sort=name' );
	}

	/**
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	public function get_fields(): array {
		return $this->get( '/fields?limit=' . self::PAGE_LIMIT );
	}

	/**
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	public function get_account(): array {
		return $this->get( '/account' );
	}

	/**
	 * @param string|array<int,string> $group_id
	 * @param array<array-key,mixed>      $subscriber_data
	 * @param array<string,string>     $field_types
	 * @param array<array-key,mixed>      $metadata
	 * @return array<array-key,mixed>
	 */
	public function subscribe(
		$group_id,
		array $subscriber_data,
		array $field_types = array(),
		?string $status = SubscriberStatus::Active,
		array $metadata = array()
	): array {
		$email = sanitize_email( Val::str( $subscriber_data['email'] ?? '' ) );
		if ( '' === $email ) {
			return array(
				'success' => false,
				'message' => __( 'Email is required', 'clicksyncr-for-mailerlite' ),
			);
		}

		$groups = array();
		foreach ( is_array( $group_id ) ? $group_id : array( $group_id ) as $one ) {
			$one = Val::str( $one );
			if ( '' !== $one && ! in_array( $one, $groups, true ) ) {
				$groups[] = $one;
			}
		}

		$fields = array();
		foreach ( $subscriber_data as $key => $value ) {
			if ( 'email' === $key || '' === $value || null === $value ) {
				continue;
			}
			$fields[ $key ] = $this->coerce_field_value( $value, $field_types[ $key ] ?? 'text' );
		}

		$payload = array(
			'email'  => $email,
			'groups' => $groups,
		);
		if ( null !== $status ) {
			$payload['status'] = $status;
		}
		if ( array() !== $fields ) {
			$payload['fields'] = $fields;
		}

		$dropped_metadata = array();
		foreach ( self::clean_metadata( $metadata, $dropped_metadata ) as $key => $value ) {
			$payload[ $key ] = $value;
		}

		$result = $this->post( '/subscribers', $payload );
		if ( array() !== $dropped_metadata ) {
			$result['dropped_metadata'] = $dropped_metadata;
		}

		$dropped = array();
		if ( ! $result['success'] && array() !== $fields ) {
			foreach ( $this->invalid_field_keys_from_response( $result['data'], $fields ) as $bad ) {
				unset( $fields[ $bad ] );
				$dropped[] = $bad;
			}
			if ( array() !== $dropped ) {
				if ( array() === $fields ) {
					unset( $payload['fields'] );
				} else {
					$payload['fields'] = $fields;
				}
				$result = $this->post( '/subscribers', $payload );
			}
		}

		if ( $result['success'] && array() !== $dropped ) {
			$result['degraded']       = true;
			$result['dropped_fields'] = $dropped;
		}

		return $result;
	}

	/**
	 * @param array<array-key,mixed> $metadata
	 * @param list<string>        $dropped  Receives the keys that failed validation.
	 * @return array<array-key,mixed>
	 */
	private static function clean_metadata( array $metadata, array &$dropped ): array {
		$clean = array();
		foreach ( $metadata as $key => $value ) {
			$key = (string) $key;
			if ( ! in_array( $key, self::METADATA_KEYS, true ) ) {
				continue;
			}
			if ( 'resubscribe' === $key ) {
				$clean[ $key ] = (bool) $value;
				continue;
			}
			$value = Val::str( $value );
			if ( in_array( $key, array( 'ip_address', 'optin_ip' ), true ) ) {
				if ( false === filter_var( $value, FILTER_VALIDATE_IP ) ) {
					$dropped[] = $key;
					continue;
				}
				$clean[ $key ] = $value;
				continue;
			}
			if ( ! self::is_past_utc_datetime( $value ) ) {
				$dropped[] = $key;
				continue;
			}
			$clean[ $key ] = $value;
		}

		return $clean;
	}

	private static function is_past_utc_datetime( string $value ): bool {
		$utc    = new \DateTimeZone( 'UTC' );
		$parsed = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, $utc );
		if ( ! $parsed instanceof \DateTimeImmutable || $parsed->format( 'Y-m-d H:i:s' ) !== $value ) {
			return false;
		}

		return $parsed <= new \DateTimeImmutable( 'now', $utc );
	}

	/**
	 * @param mixed $id
	 */
	private static function valid_id( $id ): ?string {
		$id = Val::str( $id );

		return 1 === preg_match( self::ID_PATTERN, $id ) ? $id : null;
	}

	/**
	 * @param mixed $name
	 */
	private static function valid_name( $name ): ?string {
		$name = sanitize_text_field( Val::str( $name ) );

		return '' !== $name && strlen( $name ) <= 255 ? $name : null;
	}

	/**
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	private static function refused( string $message ): array {
		return array(
			'success' => false,
			'message' => $message,
			'data'    => array(),
		);
	}

	/**
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	public function create_field( string $name, string $type ): array {
		$name = self::valid_name( $name );
		$type = strtolower( trim( $type ) );
		if ( null === $name || ! in_array( $type, self::FIELD_TYPES, true ) ) {
			return self::refused( __( 'A field needs a name of up to 255 characters and a type of text, number or date.', 'clicksyncr-for-mailerlite' ) );
		}

		return $this->post(
			'/fields',
			array(
				'name' => $name,
				'type' => $type,
			)
		);
	}

	/**
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	public function create_group( string $name ): array {
		$name = self::valid_name( $name );
		if ( null === $name ) {
			return self::refused( __( 'A group needs a name of up to 255 characters.', 'clicksyncr-for-mailerlite' ) );
		}

		return $this->post( '/groups', array( 'name' => $name ) );
	}

	/**
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	public function subscriber( string $id ): array {
		$id = self::valid_id( $id );
		if ( null === $id ) {
			return self::refused( __( 'Invalid subscriber id.', 'clicksyncr-for-mailerlite' ) );
		}

		return $this->get( '/subscribers/' . $id );
	}

	/**
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	public function subscriber_activity( string $id, int $page = 1, int $limit = 25 ): array {
		$id = self::valid_id( $id );
		if ( null === $id ) {
			return self::refused( __( 'Invalid subscriber id.', 'clicksyncr-for-mailerlite' ) );
		}
		$page  = max( 1, $page );
		$limit = min( 100, max( 1, $limit ) );

		return $this->get( '/subscribers/' . $id . '/activity-log?page=' . $page . '&limit=' . $limit );
	}

	/**
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	public function set_unsubscribed( string $id ): array {
		$id = self::valid_id( $id );
		if ( null === $id ) {
			return self::refused( __( 'Invalid subscriber id.', 'clicksyncr-for-mailerlite' ) );
		}

		$current = $this->get( '/subscribers/' . $id );
		if ( ! $current['success'] ) {
			return $current;
		}
		$email = sanitize_email( Val::str( Val::arr( $current['data']['data'] ?? null )['email'] ?? '' ) );
		if ( '' === $email ) {
			return self::refused( __( 'The subscriber has no address to act on.', 'clicksyncr-for-mailerlite' ) );
		}

		$changed = $this->post(
			'/subscribers',
			array(
				'email'  => $email,
				'status' => 'unsubscribed',
			)
		);
		if ( ! $changed['success'] ) {
			return $changed;
		}

		$after = $this->get( '/subscribers/' . $id );
		if ( ! $after['success'] ) {
			return $after;
		}
		$row = Val::arr( $after['data']['data'] ?? null );

		return array(
			'success' => 'unsubscribed' === Val::str( $row['status'] ?? '' ),
			'message' => '',
			'data'    => array(
				'id'     => Val::str( $row['id'] ?? $id ),
				'status' => Val::str( $row['status'] ?? '' ),
				'groups' => array_values( array_map( static fn ( $g ): string => Val::str( Val::arr( $g )['id'] ?? '' ), Val::arr( $row['groups'] ?? null ) ) ),
			),
		);
	}

	/**
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	public function forget( string $id ): array {
		$id = self::valid_id( $id );
		if ( null === $id ) {
			return self::refused( __( 'Invalid subscriber id.', 'clicksyncr-for-mailerlite' ) );
		}

		return $this->post( '/subscribers/' . $id . '/forget' );
	}

	/**
	 * @param list<array{email:string,fields?:array<array-key,mixed>}> $subscribers
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	public function bulk_import( string $group_id, array $subscribers ): array {
		$group_id = self::valid_id( $group_id );
		if ( null === $group_id ) {
			return self::refused( __( 'Invalid group id.', 'clicksyncr-for-mailerlite' ) );
		}
		if ( array() === $subscribers || count( $subscribers ) > self::IMPORT_MAX ) {
			return self::refused(
				sprintf(
				/* translators: %d: the maximum number of subscribers in one import request */
					__( 'An import needs between 1 and %d subscribers.', 'clicksyncr-for-mailerlite' ),
					self::IMPORT_MAX
				)
			);
		}

		$rows = array();
		foreach ( $subscribers as $subscriber ) {
			$subscriber = Val::arr( $subscriber );
			$email      = sanitize_email( Val::str( $subscriber['email'] ?? '' ) );
			if ( '' === $email ) {
				return self::refused( __( 'Every imported subscriber needs an email address.', 'clicksyncr-for-mailerlite' ) );
			}
			$row    = array( 'email' => $email );
			$fields = array();
			foreach ( Val::arr( $subscriber['fields'] ?? null ) as $key => $value ) {
				if ( is_scalar( $value ) && '' !== (string) $value ) {
					$fields[ sanitize_key( (string) $key ) ] = sanitize_text_field( (string) $value );
				}
			}
			if ( array() !== $fields ) {
				$row['fields'] = $fields;
			}
			$rows[] = $row;
		}

		$result = $this->post( '/groups/' . $group_id . '/import-subscribers', array( 'subscribers' => $rows ) );
		if ( ! $result['success'] ) {
			return $result;
		}

		$url       = Val::str( $result['data']['import_progress_url'] ?? '' );
		$import_id = null;
		if ( 1 === preg_match( '#^' . preg_quote( 'https://connect.mailerlite.com/api/subscribers/import', '#' ) . '/([1-9][0-9]{0,63})$#', $url, $m ) ) {
			$import_id = $m[1];
		}
		if ( null === $import_id ) {
			return self::refused( __( 'The provider did not return a recognizable import id.', 'clicksyncr-for-mailerlite' ) );
		}

		return array(
			'success' => true,
			'message' => '',
			'data'    => array( 'import_id' => $import_id ),
		);
	}

	/**
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	public function import_status( string $import_id ): array {
		$import_id = self::valid_id( $import_id );
		if ( null === $import_id ) {
			return self::refused( __( 'Invalid import id.', 'clicksyncr-for-mailerlite' ) );
		}

		return $this->get( '/subscribers/import/' . $import_id );
	}

	/**
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	public function list_automations( string $group_id ): array {
		$group_id = self::valid_id( $group_id );
		if ( null === $group_id ) {
			return self::refused( __( 'Invalid group id.', 'clicksyncr-for-mailerlite' ) );
		}

		return $this->get( '/automations?filter[enabled]=true&filter[group]=' . $group_id . '&limit=' . self::PAGE_LIMIT );
	}

	/**
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	public function all_automations(): array {
		return $this->get( '/automations?filter[enabled]=true&limit=' . self::PAGE_LIMIT );
	}

	/**
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	public function subscriber_by_email( string $email ): array {
		$email = sanitize_email( $email );
		if ( '' === $email ) {
			return self::refused( __( 'Invalid email address.', 'clicksyncr-for-mailerlite' ) );
		}

		return $this->get( '/subscribers/' . rawurlencode( $email ) );
	}

	/**
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	public function list_webhooks(): array {
		return $this->get( '/webhooks' );
	}

	/**
	 * @param list<string> $events
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	public function create_webhook( string $name, string $url, array $events, bool $batchable = false ): array {
		$name   = self::valid_name( $name );
		$url    = esc_url_raw( $url, array( 'https' ) );
		$events = array_values( array_unique( array_filter( array_map( static fn ( $e ): string => sanitize_text_field( Val::str( $e ) ), $events ) ) ) );
		if ( null === $name || '' === $url || array() === $events ) {
			return self::refused( __( 'A webhook needs a name, an https URL and at least one event.', 'clicksyncr-for-mailerlite' ) );
		}

		return $this->post(
			'/webhooks',
			array(
				'name'      => $name,
				'url'       => $url,
				'events'    => $events,
				'enabled'   => true,
				'batchable' => $batchable,
			)
		);
	}

	/**
	 * @param array<array-key,mixed> $changes Any of name, url, events, enabled, batchable.
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	public function update_webhook( string $id, array $changes ): array {
		$id = self::valid_id( $id );
		if ( null === $id ) {
			return self::refused( __( 'Invalid webhook id.', 'clicksyncr-for-mailerlite' ) );
		}
		$allowed = array();
		foreach ( array( 'name', 'url', 'events', 'enabled', 'batchable' ) as $key ) {
			if ( array_key_exists( $key, $changes ) ) {
				$allowed[ $key ] = $changes[ $key ];
			}
		}
		if ( array() === $allowed ) {
			return self::refused( __( 'Nothing to change.', 'clicksyncr-for-mailerlite' ) );
		}

		return $this->put( '/webhooks/' . $id, $allowed );
	}

	/**
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	public function delete_webhook( string $id ): array {
		$id = self::valid_id( $id );
		if ( null === $id ) {
			return self::refused( __( 'Invalid webhook id.', 'clicksyncr-for-mailerlite' ) );
		}

		return $this->delete( '/webhooks/' . $id );
	}

	/**
	 * @param array<mixed>        $data
	 * @param array<array-key,mixed> $fields
	 * @return list<string>
	 */
	private function invalid_field_keys_from_response( array $data, array $fields ): array {
		$errors = Val::arr( $data['errors'] ?? null );

		$bad = array();
		foreach ( array_keys( $errors ) as $error_key ) {
			$error_key = (string) $error_key;
			if ( strncmp( $error_key, 'fields.', strlen( 'fields.' ) ) !== 0 ) {
				continue;
			}
			$field_key = (string) substr( $error_key, strlen( 'fields.' ) );
			if ( '' !== $field_key && isset( $fields[ $field_key ] ) ) {
				$bad[] = $field_key;
			}
		}

		return array_values( array_unique( $bad ) );
	}

	/**
	 * @param mixed $value
	 * @return mixed
	 */
	private function coerce_field_value( $value, string $type ) {
		switch ( strtolower( $type ) ) {
			case 'number':
				return $this->coerce_number( $value );
			default:
				return sanitize_text_field( Val::flat( $value ) );
		}
	}

	/**
	 * @param mixed $value
	 * @return mixed
	 */
	private function coerce_number( $value ) {
		$clean = is_string( $value ) ? str_replace( ',', '', trim( $value ) ) : $value;
		if ( ! is_numeric( $clean ) ) {
			return sanitize_text_field( Val::flat( $value ) );
		}
		$number = (float) $clean;
		return floor( $number ) === $number ? (int) $number : $number;
	}

	/**
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	private function get( string $endpoint ): array {
		return $this->request( 'GET', $endpoint );
	}

	/**
	 * @param array<array-key,mixed> $data
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	private function post( string $endpoint, array $data = array() ): array {
		return $this->request( 'POST', $endpoint, $data );
	}

	/**
	 * @param array<array-key,mixed> $data
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	private function put( string $endpoint, array $data = array() ): array {
		return $this->request( 'PUT', $endpoint, $data );
	}

	/**
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	private function delete( string $endpoint ): array {
		return $this->request( 'DELETE', $endpoint );
	}

	/**
	 * @param array<array-key,mixed> $data
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	private function request( string $method, string $endpoint, array $data = array() ): array {
		$args = array(
			'method'     => $method,
			'headers'    => array(
				'Authorization' => 'Bearer ' . $this->api_key,
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
			),
			'timeout'    => 30,
			'user-agent' => 'ClickSyncr-MailerLite/' . SYNCR_ML_VER . ' (WordPress)',
		);

		if ( array() !== $data && in_array( $method, array( 'POST', 'PUT' ), true ) ) {
			$body = wp_json_encode( $data );
			if ( ! is_string( $body ) ) {
				return array(
					'success' => false,
					'message' => __( 'Failed to encode request', 'clicksyncr-for-mailerlite' ),
					'data'    => array(),
				);
			}
			$args['body'] = $body;
		}

		$response = wp_remote_request( self::API_BASE . $endpoint, $args );

		if ( ! is_wp_error( $response ) && 429 === wp_remote_retrieve_response_code( $response ) ) {
			$parsed                 = $this->parse_response( $response );
			$parsed['rate_limited'] = true;
			$parsed['retry_after']  = max( 1, (int) Val::str( wp_remote_retrieve_header( $response, 'retry-after' ) ) );
			$parsed['message']      = __( 'MailerLite is rate limiting this account. Try again shortly.', 'clicksyncr-for-mailerlite' );
			return $parsed;
		}

		return $this->parse_response( $response );
	}

	/**
	 * @param array<mixed>|\WP_Error $response
	 * @return array{success:bool,message:string,data:array<mixed>}
	 */
	private function parse_response( $response ): array {
		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'message' => $response->get_error_message(),
				'data'    => array(),
			);
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$body        = (string) wp_remote_retrieve_body( $response );
		$data        = Val::arr( '' !== $body ? json_decode( $body, true ) : array() );

		if ( in_array( $status_code, array( 200, 201, 204 ), true ) ) {

			return array(
				'success' => true,
				'message' => '',
				'data'    => $data,
				'status'  => $status_code,
			);
		}

		return array(
			'success' => false,
			'message' => Val::str_or( $data['message'] ?? '', __( 'API request failed', 'clicksyncr-for-mailerlite' ) ),
			'data'    => $data,
		);
	}
}
