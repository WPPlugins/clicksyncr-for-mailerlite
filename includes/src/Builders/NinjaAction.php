<?php
/**
 * @package   clicksyncr-for-mailerlite
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\MailerLite\Builders;

use ClickSyncr\MailerLite\Core\Builder;
use ClickSyncr\MailerLite\Core\Brand;
use ClickSyncr\MailerLite\Core\Catalog;
use ClickSyncr\MailerLite\Core\Dispatch;
use ClickSyncr\MailerLite\Core\Edition;
use ClickSyncr\MailerLite\Core\Panel;
use ClickSyncr\MailerLite\Core\Provider;
use ClickSyncr\MailerLite\Core\StatusPreference;
use ClickSyncr\MailerLite\Core\StatusResolver;
use ClickSyncr\MailerLite\Core\SubscriberStatus;
use ClickSyncr\MailerLite\Core\SubscriberSync;
use ClickSyncr\MailerLite\Core\Val;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'NF_Abstracts_Action' ) ) {
	return;
}


final class NinjaAction extends \NF_Abstracts_Action {


	protected $_name = NinjaForms::ACTION; // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore -- Ninja Forms API.

	protected $_group = 'core'; // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore -- Ninja Forms drawer renders only defined groups.

	private bool $built = false;

	public function __construct() {
		parent::__construct();

		$this->_nicename = 'ClickSyncr for MailerLite';
	}

	public function get_nicename(): string {
		return __( 'ClickSyncr for MailerLite', 'clicksyncr-for-mailerlite' );
	}

	/**
	 * @return mixed
	 */
	public function get_settings() {
		$this->build();

		return $this->_settings;
	}

	public static function nf_name( string $key ): string {
		return str_replace( ':', '__', $key );
	}

	/**
	 * @param array<array-key,mixed> $values
	 * @return list<array<array-key,mixed>>
	 */
	public static function describe( int $form_id, array $values ): array {
		$adapter = new NinjaForms();
		$key     = $adapter->key( $form_id );

		return Panel::describe(
			'' !== $key ? Catalog::group_options( $key ) : array(),
			$adapter->fields( $form_id ),
			$values,
			$form_id,
			'ninjaforms',
			$adapter->consent_kinds(),
			Panel::rule_targets_for( $key )
		);
	}

	private function build(): void {
		if ( $this->built ) {
			return;
		}
		$this->built = true;

		$adapter = new NinjaForms();
		$form_id = Val::int( Val::get( 'form_id' ) );
		$values  = $form_id > 0 ? $adapter->values( $form_id ) : array();
		$pro     = Edition::pro_active();
		$key     = $adapter->key( $form_id );

		$this->_settings['csml_panel'] = array(
			'name' => 'csml_panel',
			'type' => 'clicksyncr_mailerlite_panel',
			'label' => '',
			'width' => 'full',
			'group' => 'primary',
			'html' => $form_id > 0
				? \ClickSyncr\MailerLite\Core\BuilderPanel::render( $adapter, $form_id, $values )
				: esc_html__( 'Publish this form, then reload the page to connect.', 'clicksyncr-for-mailerlite' ),
		);
	}

	/**
	 * @param mixed $action_settings
	 * @param mixed $form_id
	 * @param mixed $data
	 * @return mixed
	 */
	public function process( $action_settings, $form_id, $data ) {
		$action_settings = Val::arr( $action_settings );
		$api_key         = ( new NinjaForms() )->key( Val::int( $form_id ) );

		$subscriber_data = array(
			'email' => self::resolve( Val::str( $action_settings[ NinjaForms::S . 'map_email' ] ?? '' ), $data ),
		);
		$prefix = NinjaForms::S . 'map_';
		foreach ( $action_settings as $setting => $field_ref ) {
			$setting = (string) $setting;
			if ( strncmp( $setting, $prefix, strlen( $prefix ) ) !== 0 ) {
				continue;
			}
			$provider_key = (string) substr( $setting, strlen( $prefix ) );
			if ( '' === $provider_key || 'email' === $provider_key ) {
				continue;
			}
			$value = self::resolve( Val::str( $field_ref ), $data );
			if ( '' !== $value ) {
				$subscriber_data[ (string) $provider_key ] = $value;
			}
		}

		$consent_field = Val::str( $action_settings[ NinjaForms::S . 'consent_field' ] ?? '' );
		$answers       = array();
		foreach ( Val::arr( Val::arr( $data )['fields'] ?? null ) as $field ) {
			$field = Val::arr( $field );
			$fkey  = Val::str( $field['key'] ?? '' );
			if ( '' !== $fkey ) {
				$answers[ $fkey ] = $field['value'] ?? '';
			}
		}

		Dispatch::later(
			array( SubscriberSync::class, 'push' ),
			array(
				$api_key,
				Val::str( $action_settings[ NinjaForms::S . 'group_id' ] ?? '' ),
				$subscriber_data,
				self::consent_status( $action_settings, Val::int( $form_id ), $answers ),
				Builder::NinjaForms,
				Val::int( $form_id ),
				$answers,
			)
		);

		return $data;
	}

	/**
	 * @param array<array-key,mixed> $settings
	 * @param array<string,mixed> $answers
	 */
	private static function consent_status( array $settings, int $form_id, array $answers ): ?string {
		$stored = Val::str( $settings[ NinjaForms::S . 'consent_field' ] ?? '' );
		$id     = Val::int( $settings['id'] ?? 0 );
		if ( $id > 0 ) {
			$found = false;
			foreach ( \Ninja_Forms()->form( $form_id )->get_actions() as $action ) {
				if ( (int) $action->get_id() === $id ) {
					$stored = Val::str( $action->get_setting( NinjaForms::S . 'consent_field', '' ) );
					$found  = true;
					break;
				}
			}
			if ( ! $found ) {
				return SubscriberStatus::Unconfirmed;
			}
		}
		$field = NinjaForms::field_key( $stored );

		return StatusResolver::resolve_value(
			StatusPreference::from_setting( $settings[ NinjaForms::S . 'status_preference' ] ?? '' ),
			$field,
			$answers[ $field ] ?? '',
			StatusResolver::kind( ( new NinjaForms() )->fields( $form_id ), $field )
		);
	}

	/**
	 * @param mixed $data
	 */
	private static function resolve( string $stored, $data ): string {
		if ( '' === $stored || '0' === $stored ) {
			return '';
		}
		$key = NinjaForms::field_key( $stored );
		foreach ( Val::arr( Val::arr( $data )['fields'] ?? null ) as $field ) {
			$field = Val::arr( $field );
			if ( Val::str( $field['key'] ?? '' ) === $key ) {
				return Val::flat( $field['value'] ?? '' );
			}
		}

		return $stored === $key ? $stored : '';
	}
}
