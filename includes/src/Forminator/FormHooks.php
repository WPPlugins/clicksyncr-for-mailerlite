<?php
/**
 * @package   clicksyncr-for-mailerlite
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

use ClickSyncr\MailerLite\Builders\Forminator;
use ClickSyncr\MailerLite\Core\Builder;
use ClickSyncr\MailerLite\Core\Catalog;
use ClickSyncr\MailerLite\Core\Dispatch;
use ClickSyncr\MailerLite\Core\Credentials;
use ClickSyncr\MailerLite\Core\StatusPreference;
use ClickSyncr\MailerLite\Core\StatusResolver;
use ClickSyncr\MailerLite\Core\SubscriberSync;
use ClickSyncr\MailerLite\Core\Val;
use ClickSyncr\MailerLite\Forminator\Submission;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Forminator_Integration_Form_Hooks' ) ) {
	return;
}


final class Forminator_Clicksyncrml_Form_Hooks extends Forminator_Integration_Form_Hooks {

	/**
	 * @param array<array-key,mixed> $submitted_data Keyed by element_id; raw values.
	 * @param array<int,mixed>    $current_entry_fields
	 * @param mixed               $entry
	 * @return array<int,array<array-key,mixed>>
	 */
	public function add_entry_fields( $submitted_data, $current_entry_fields = array(), $entry = null ) {
		unset( $current_entry_fields );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Forminator validates the submission before invoking this hook.
		$submitted_data = Submission::normalize( Val::arr( $submitted_data ), wp_unslash( $_POST ) );
		$api_key        = ( new \ClickSyncr\MailerLite\Builders\Forminator() )->key( (int) $this->module_id );
		$settings       = Val::arr( $this->settings_instance instanceof Forminator_Integration_Settings ? $this->settings_instance->get_settings_values() : array() );

		$subscriber_data = array(
			'email' => Val::flat( $submitted_data[ Val::str( $settings['email_field'] ?? '' ) ] ?? '' ),
		);
		foreach ( Val::str_map( $settings['fields_map'] ?? null ) as $ml_key => $element_id ) {
			$value = Val::flat( $submitted_data[ $element_id ] ?? '' );
			if ( '' !== $value ) {
				$subscriber_data[ $ml_key ] = $value;
			}
		}
		unset( $subscriber_data[''] );

		$consent_field = Val::str( $settings['consent_field'] ?? '' );
		$group_id      = Val::str( Forminator::values_from( $settings )['group_id'] );

		Dispatch::later(
			array( self::class, 'deliver' ),
			array(
				$api_key,
				$group_id,
				$subscriber_data,
				StatusResolver::resolve_value(
					StatusPreference::from_setting( $settings['status_preference'] ?? '' ),
					$consent_field,
					'' === $consent_field ? '' : ( $submitted_data[ $consent_field ] ?? '' ),
					StatusResolver::kind( ( new \ClickSyncr\MailerLite\Builders\Forminator() )->fields( (int) $this->module_id ), $consent_field )
				),
				Val::int( $this->module_id ),
				$submitted_data,
				$entry,
			)
		);

		return array();
	}

	/**
	 * @param array<string,string>   $subscriber_data
	 * @param array<array-key,mixed> $submitted_data
	 * @param mixed                  $entry
	 */
	public static function deliver( string $api_key, string $group_id, array $subscriber_data, ?string $status, int $form_id, array $submitted_data, $entry ): void {
		$result = SubscriberSync::push( $api_key, $group_id, $subscriber_data, $status, Builder::Forminator, $form_id, $submitted_data );
		if ( ! empty( $result['skipped'] ) || ! is_object( $entry ) || ! method_exists( $entry, 'set_fields' ) ) {
			return;
		}
		$rows = array();
		foreach ( self::entry_fields( $result, Val::str( Catalog::group_options( $api_key )[ $group_id ] ?? '' ) ) as $row ) {
			$rows[] = array(
				'name'  => 'forminator_addon_clicksyncrml_' . $row['name'],
				'value' => $row['value'],
			);
		}
		$entry->set_fields( $rows );
	}

	/**
	 * @param array<array-key,mixed> $result
	 * @return list<array{name:string,value:string}>
	 */
	public static function entry_fields( array $result, string $group_name ): array {
		if ( ! empty( $result['skipped'] ) ) {
			return array();
		}

		return array(
			array(
				'name'  => 'is_sent',
				'value' => empty( $result['success'] ) ? 'false' : 'true',
			),
			array(
				'name'  => 'description',
				'value' => empty( $result['success'] )
					? Val::str_or( Val::str( $result['message'] ?? '' ), esc_html__( 'MailerLite sync failed', 'clicksyncr-for-mailerlite' ) )
					: esc_html__( 'Added to MailerLite by ClickSyncr', 'clicksyncr-for-mailerlite' ),
			),
			array(
				'name'  => 'group_name',
				'value' => $group_name,
			),
		);
	}
}
