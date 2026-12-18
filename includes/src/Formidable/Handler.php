<?php
/**
 * @package   clicksyncr-for-mailerlite
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\MailerLite\Formidable;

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

final class Handler {

	public function __construct() {
		add_action( 'frm_trigger_clicksyncr_ml_action', array( $this, 'handle' ), 10, 3 );
	}

	/**
	 * @param mixed $action
	 * @param mixed $entry
	 * @param mixed $form
	 */
	public function handle( $action, $entry, $form ): void {
		unset( $form );

		$vars     = is_object( $action ) ? get_object_vars( $action ) : array();
		$settings = Val::arr( $vars['post_content'] ?? null );
		$api_key  = Credentials::resolve( Val::str( $settings['api_key'] ?? '' ) );

		$subscriber_data = array(
			'email' => self::field_value( $entry, Val::str( $settings['email_field'] ?? '' ) ),
		);
		foreach ( $settings as $setting => $field_id ) {
			$setting = (string) $setting;
			if ( strncmp( $setting, 'map_', strlen( 'map_' ) ) !== 0 ) {
				continue;
			}
			$ml_key   = (string) substr( $setting, strlen( 'map_' ) );
			$field_id = Val::str( $field_id );
			if ( '' === $ml_key || 'email' === $ml_key || '' === $field_id ) {
				continue;
			}
			$value = self::field_value( $entry, $field_id );
			if ( '' !== $value ) {
				$subscriber_data[ $ml_key ] = $value;
			}
		}

		$entry_vars    = is_object( $entry ) ? get_object_vars( $entry ) : array();
		$consent_field = Val::str( $settings['consent_field'] ?? '' );

		Dispatch::later(
			array( SubscriberSync::class, 'push' ),
			array(
				$api_key,
				Val::str( $settings['group_id'] ?? '' ),
				$subscriber_data,
				StatusResolver::resolve_value(
					StatusPreference::from_setting( $settings['status_preference'] ?? '' ),
					$consent_field,
					self::field_value( $entry, $consent_field ),
					StatusResolver::kind( ( new \ClickSyncr\MailerLite\Builders\Formidable() )->fields( Val::int( $entry_vars['form_id'] ?? 0 ) ), $consent_field )
				),
				Builder::Formidable,
				Val::int( $entry_vars['form_id'] ?? 0 ),
				self::answers( $entry_vars ),
			)
		);
	}

	/**
	 * @param mixed $entry
	 */
	private static function field_value( $entry, string $field_id ): string {
		if ( '' === $field_id || ! is_object( $entry ) ) {
			return '';
		}

		$vars  = get_object_vars( $entry );
		$metas = Val::arr( $vars['metas'] ?? null );

		if ( isset( $metas[ $field_id ] ) ) {
			return Val::flat( $metas[ $field_id ] );
		}

		$entry_id = Val::int( $vars['id'] ?? 0 );
		if ( $entry_id > 0 && class_exists( 'FrmEntryMeta' ) ) {
			return Val::flat( \FrmEntryMeta::get_entry_meta_by_field( $entry_id, $field_id ) );
		}

		return '';
	}

	/**
	 * @param array<array-key,mixed> $entry_vars
	 * @return array<array-key,mixed>
	 */
	private static function answers( array $entry_vars ): array {
		$out = array();
		foreach ( Val::arr( $entry_vars['metas'] ?? null ) as $field_id => $value ) {
			$out[ (string) $field_id ] = $value;
		}

		return $out;
	}
}
