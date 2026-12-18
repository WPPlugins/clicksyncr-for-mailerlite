<?php
/**
 * @package   clicksyncr-for-mailerlite
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\MailerLite\WPForms;

use ClickSyncr\MailerLite\Core\Builder;
use ClickSyncr\MailerLite\Core\Credentials;
use ClickSyncr\MailerLite\Core\Dispatch;
use ClickSyncr\MailerLite\Core\StatusPreference;
use ClickSyncr\MailerLite\Core\StatusResolver;
use ClickSyncr\MailerLite\Core\SubscriberSync;
use ClickSyncr\MailerLite\Core\Val;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SubmissionHandler {

	private const MAP_PREFIX = 'syncr_ml_map_';

	public const TASK = 'clicksyncr_ml_wpforms_send';

	public function __construct() {
		add_action( 'wpforms_process_complete', array( $this, 'handle_submission' ), 10, 4 );
		add_action( self::TASK, array( self::class, 'run_task' ) );
	}

	/**
	 * @param mixed $fields
	 * @param mixed $entry
	 * @param mixed $form_data
	 * @param mixed $entry_id
	 */
	public function handle_submission( $fields, $entry, $form_data, $entry_id ): void {
		unset( $entry, $entry_id );

		$form_data = Val::arr( $form_data );
		$fields    = Val::arr( $fields );
		$settings  = Val::arr( $form_data['settings'] ?? null );

		$subscriber_data = array();
		foreach ( $settings as $key => $wpforms_field_id ) {
			$key = (string) $key;
			if ( strncmp( $key, self::MAP_PREFIX, strlen( self::MAP_PREFIX ) ) !== 0 ) {
				continue;
			}
			$wpforms_field_id = Val::str( $wpforms_field_id );
			if ( '' === $wpforms_field_id ) {
				continue;
			}
			$value = Val::flat( Val::arr( $fields[ $wpforms_field_id ] ?? null )['value'] ?? '' );
			if ( '' !== $value ) {
				$subscriber_data[ substr( $key, strlen( self::MAP_PREFIX ) ) ] = $value;
			}
		}

		$consent_field = Val::str( $settings['syncr_ml_consent_field'] ?? '' );

		$form_id = Val::int( $form_data['id'] ?? 0 );
		$status  = StatusResolver::resolve_value(
			StatusPreference::from_setting( $settings['syncr_ml_status_preference'] ?? '' ),
			$consent_field,
			Val::arr( $fields[ $consent_field ] ?? null )['value'] ?? '',
			Val::str( Val::arr( Val::arr( $form_data['fields'] ?? null )[ $consent_field ] ?? null )['type'] ?? '' )
		);
		$answers = self::answers( $fields );
		Dispatch::later( array( self::class, 'send' ), array( $form_id, $subscriber_data, $status, $answers ) );
	}

	/**
	 * @param mixed $meta_id
	 */
	public static function run_task( $meta_id ): void {
		if ( ! class_exists( '\\WPForms\\Tasks\\Meta' ) ) {
			return;
		}
		$meta = ( new \WPForms\Tasks\Meta() )->get( Val::int( $meta_id ) );
		$args = is_object( $meta ) ? Val::arr( $meta->data ?? null ) : array();
		if ( 4 !== count( $args ) ) {
			return;
		}
		$status = $args[2] ?? null;
		self::send( Val::int( $args[0] ?? 0 ), Val::str_map( $args[1] ?? null ), is_string( $status ) ? $status : null, Val::arr( $args[3] ?? null ) );
	}

	/**
	 * @param array<string,string>   $subscriber_data
	 * @param array<array-key,mixed> $answers
	 */
	public static function send( int $form_id, array $subscriber_data, ?string $status, array $answers ): void {
		$handler   = function_exists( 'wpforms' ) ? wpforms()->obj( 'form' ) : null;
		$args      = array(
			'content_only' => true,
			'cap'          => false,
		);
		$form_data = is_object( $handler ) && method_exists( $handler, 'get' ) ? Val::arr( $handler->get( $form_id, $args ) ) : array();
		$settings  = Val::arr( $form_data['settings'] ?? null );

		SubscriberSync::push(
			Credentials::resolve( Val::str( $settings['syncr_ml_api_key'] ?? '' ) ),
			Val::str( $settings['syncr_ml_group_id'] ?? '' ),
			$subscriber_data,
			$status,
			Builder::WPForms,
			$form_id,
			$answers
		);
	}

	/**
	 * @param array<mixed> $fields
	 * @return array<array-key,mixed>
	 */
	private static function answers( array $fields ): array {
		$out = array();
		foreach ( $fields as $field_id => $field ) {
			$out[ (string) $field_id ] = Val::arr( $field )['value'] ?? '';
		}

		return $out;
	}
}
