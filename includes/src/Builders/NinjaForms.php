<?php
/**
 * @package   clicksyncr-for-mailerlite
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\MailerLite\Builders;

use ClickSyncr\MailerLite\Core\Assets;
use ClickSyncr\MailerLite\Core\Builder;
use ClickSyncr\MailerLite\Core\Context;
use ClickSyncr\MailerLite\Core\Credentials;
use ClickSyncr\MailerLite\Core\Panel;
use ClickSyncr\MailerLite\Core\Provider;
use ClickSyncr\MailerLite\Core\StatusPreference;
use ClickSyncr\MailerLite\Core\Val;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


final class NinjaForms implements Adapter {

	public const ACTION     = 'clicksyncr_mailerlite';
	public const SETTING    = 'clicksyncr_ml_api_key';
	public const S          = 'csml_';

	public function builder(): string {
		return Builder::NinjaForms;
	}

	public function register(): void {

		add_action( 'init', array( $this, 'register_action' ), 0 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'ninja_forms_save_form', array( $this, 'hand_pro' ) );
		add_action( 'wp_ajax_nf_save_form', array( $this, 'guard_save' ), 1 );
		add_action( 'ninja_forms_builder_templates', array( $this, 'panel_template' ) );
	}

	public function guard_save(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Decode the native JSON envelope without altering it; only its narrowed ID and action type are inspected before nonce verification.
		$form = Val::arr( json_decode( Val::str( wp_unslash( $_POST['form'] ?? '' ) ), true ) );
		$form_id = Val::int( $form['id'] ?? 0 );
		$owns = $form_id > 0 && null !== self::action_model( $form_id );
		foreach ( Val::arr( $form['actions'] ?? null ) as $action ) {
			$settings = Val::arr( Val::arr( $action )['settings'] ?? null );
			$owns = $owns || self::ACTION === Val::str( $settings['type'] ?? '' );
		}
		if ( ! $owns ) {
			return;
		}
		$allowed = $form_id > 0
			? \ClickSyncr\MailerLite\Core\Access::form( 'ninjaforms', $form_id )
			: \ClickSyncr\MailerLite\Core\Access::builder( 'ninjaforms' );
		if ( ! $allowed || ! wp_verify_nonce( Val::post( 'security' ), 'ninja_forms_builder_nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to save this form.', 'clicksyncr-for-mailerlite' ) ), 403 );
		}
		foreach ( Val::arr( $form['actions'] ?? null ) as $action ) {
			$settings = Val::arr( Val::arr( $action )['settings'] ?? null );
			if ( self::ACTION === Val::str( $settings['type'] ?? '' ) && null !== \ClickSyncr\MailerLite\Core\ConsentField::keep( 'ninjaforms', $form_id, Val::str( $settings[ self::S . 'consent_field' ] ?? '' ) ) ) {
				wp_send_json_error( array( 'message' => \ClickSyncr\MailerLite\Core\ConsentField::refused() ), 423 );
			}
		}
	}

	public function panel_template(): void {
		echo '<script type="text/template" id="tmpl-nf-edit-setting-clicksyncr_mailerlite_panel"><# print( data.html ); #></script>';
	}

	public function register_action(): void {
		if ( function_exists( 'Ninja_Forms' ) && class_exists( NinjaAction::class ) ) {
			Ninja_Forms()->actions[ self::ACTION ] = new NinjaAction();
		}
	}

	public function hook(): string {
		return 'toplevel_page_ninja-forms';
	}

	/**
	 * @return list<string>
	 */
	public function consent_kinds(): array {
		return array( 'checkbox', 'listcheckbox', 'listradio', 'listselect' );
	}



	public static function migrate_legacy_setting(): void {
		if ( ! function_exists( 'Ninja_Forms' ) ) {
			return;
		}
		$legacy = Val::str( Ninja_Forms()->get_setting( self::SETTING ) );
		if ( '' === $legacy ) {
			return;
		}
		if ( '' === Credentials::shared() ) {
			Credentials::store_shared( $legacy, true, 'ninjaforms' );
		}
		Ninja_Forms()->update_setting( self::SETTING, '' );
	}

	public function key( int $form_id ): string {
		return Credentials::resolve( $this->own_key( $form_id ) );
	}

	public function own_key( int $form_id ): string {
		return Credentials::stored( Builder::NinjaForms, $form_id );
	}

	/**
	 * @return list<int>
	 */
	public function configured_forms(): array {
		global $wpdb;
		if ( ! $wpdb instanceof \wpdb ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one read of the Ninja Forms actions table during the key upgrade.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT parent_id FROM %i WHERE type = %s', $wpdb->prefix . 'nf3_actions', self::ACTION ) );

		return array_values( array_filter( array_map( array( Val::class, 'int' ), is_array( $ids ) ? $ids : array() ) ) );
	}

	public function store_key( int $form_id, string $key ): bool {
		if ( ! \ClickSyncr\MailerLite\Core\Access::credentials() ) {
			return false;
		}

		return Credentials::store_form( Builder::NinjaForms, $form_id, $key );
	}



	/**
	 * @return array<array-key,mixed>
	 */
	public function values( int $form_id ): array {
		$action = self::action_model( $form_id );

		return self::values_from( null !== $action ? Val::arr( $action->get_settings() ) : array() );
	}

	/**
	 * @param array<array-key,mixed> $settings
	 * @return array<array-key,mixed>
	 */
	public static function values_from( array $settings ): array {
		$map = array();
		foreach ( $settings as $setting => $value ) {
			$setting = (string) $setting;
			if ( strncmp( $setting, self::S . 'map_', strlen( self::S . 'map_' ) ) === 0 ) {
				$field = self::field_key( Val::str( $value ) );
				if ( '' !== $field || self::S . 'map_email' === $setting ) {
					$map[] = array(
						'provider' => (string) substr( $setting, strlen( self::S . 'map_' ) ),
						'form'     => $field,
					);
				}
			}
		}

		return array(
			'api_key'           => '',
			'group_id'          => Val::str( $settings[ self::S . 'group_id' ] ?? '' ),
			'field_map'         => $map,
			'consent_field'     => self::field_key( Val::str( $settings[ self::S . 'consent_field' ] ?? '' ) ),
			'status_preference' => StatusPreference::from_setting( $settings[ self::S . 'status_preference' ] ?? '' ),
		);
	}

	public static function field_key( string $stored ): string {
		if ( '' === $stored || '0' === $stored ) {
			return '';
		}

		return 1 === preg_match( '/^\{field:(.+)\}$/', $stored, $m ) ? $m[1] : $stored;
	}

	public static function merge_tag( string $key ): string {
		$key = self::field_key( $key );

		return '' === $key ? '' : '{field:' . $key . '}';
	}

	/**
	 * @param array<array-key,mixed> $settings
	 * @param array<array-key,mixed> $own
	 * @return array<array-key,mixed>
	 */
	public static function apply( array $settings, array $own ): array {
		if ( array_key_exists( 'group_id', $own ) ) {
			$settings[ self::S . 'group_id' ] = Val::str( $own['group_id'] );
		}
		if ( array_key_exists( 'consent_field', $own ) ) {
			$settings[ self::S . 'consent_field' ] = self::merge_tag( Val::str( $own['consent_field'] ) );
		}
		if ( array_key_exists( 'status_preference', $own ) ) {
			$settings[ self::S . 'status_preference' ] = StatusPreference::from_setting( $own['status_preference'] );
		}
		if ( array_key_exists( 'field_map', $own ) ) {
			foreach ( array_keys( $settings ) as $setting ) {
				if ( strncmp( (string) $setting, self::S . 'map_', strlen( self::S . 'map_' ) ) === 0 ) {
					$settings[ $setting ] = '';

				}
			}
			foreach ( Val::arr( $own['field_map'] ) as $row ) {
				$row      = Val::arr( $row );
				$provider = preg_replace( '/[^A-Za-z0-9_-]/', '', Val::str( $row['provider'] ?? '' ) );
				$form     = Val::str( $row['form'] ?? '' );
				if ( '' !== $provider && ( '' !== $form || 'email' === $provider ) ) {
					$settings[ self::S . 'map_' . $provider ] = 'email' === $provider ? self::field_key( $form ) : self::merge_tag( $form );
				}
			}
		}

		return $settings;
	}

	/**
	 * @param array<array-key,mixed> $own
	 */
	public function save( int $form_id, array $own ): void {
		$action = self::action_model( $form_id );
		if ( null === $action ) {
			return;
		}
		$action->update_settings( self::apply( Val::arr( $action->get_settings() ), $own ) );
		$action->save();
	}

	/**
	 * @return array<string,array{label:string,kind:string}>
	 */
	public function fields( int $form_id ): array {
		$out = array();
		if ( $form_id <= 0 || ! function_exists( 'Ninja_Forms' ) ) {
			return $out;
		}
		foreach ( Val::arr( Ninja_Forms()->form( $form_id )->get_fields() ) as $field ) {
			if ( ! is_object( $field ) || ! method_exists( $field, 'get_setting' ) ) {
				continue;
			}
			$key  = Val::str( $field->get_setting( 'key' ) );
			$type = Val::str( $field->get_setting( 'type' ) );
			if ( '' === $key || in_array( $type, array( 'submit', 'html', 'hr', 'recaptcha', 'spam', 'hidden' ), true ) ) {
				continue;
			}
			$label       = Val::str_or( Val::str( $field->get_setting( 'label' ) ), $key );
			$out[ $key ] = array(
				'label' => $label . ( '' !== $type ? ' - ' . $type : '' ),
				'kind'  => $type,
			);
			$options = \ClickSyncr\MailerLite\Core\BuilderPanel::choices( $field->get_setting( 'options' ) );
			if ( array() !== $options ) {
				$out[ $key ]['options'] = $options;
			}
		}

		return $out + Context::fields();
	}

	/**
	 * @param mixed $form_id
	 */
	public function hand_pro( $form_id ): void {
		$form_id = Val::int( $form_id );
		$action  = self::action_model( $form_id );
		if ( null === $action || ! class_exists( NinjaAction::class ) ) {
			return;
		}
		$action = Ninja_Forms()->form( $form_id )->get_action( $action->get_id() );
		if ( self::ACTION !== $action->get_setting( 'type' ) ) {
			return;
		}
		$settings = Val::arr( $action->get_settings() );
		$own      = self::values_from( $settings );
		$sections = NinjaAction::describe( $form_id, $own );
		$incoming = $own;
		foreach ( $sections as $section ) {
			foreach ( Val::arr( $section['rows'] ?? null ) as $row ) {
				$row = Val::arr( $row );
				$key = Val::str( $row['key'] ?? '' );
				if ( strncmp( $key, 'pro:', strlen( 'pro:' ) ) !== 0 ) {
					continue;
				}

				$incoming[ $key ] = $row['value'] ?? ( $row['default'] ?? '' );
				$native_name = NinjaAction::nf_name( $key );
				$control = Val::str( $row['control'] ?? '' );
				if ( 'checklist' === $control ) {
					$present = false;
					foreach ( array_keys( Val::arr( $row['options'] ?? null ) ) as $option_value ) {
						$present = $present || array_key_exists( $native_name . '__' . (string) $option_value, $settings );
					}
					if ( ! $present ) {
						continue;
					}
				} elseif ( 'pair' === $control && ! array_key_exists( $native_name . '__mode', $settings ) && ! array_key_exists( $native_name . '__value', $settings ) ) {
					continue;
				} elseif ( 'rules' === $control && ! is_array( $settings[ $native_name ] ?? null ) ) {
					continue;
				}
				$name = NinjaAction::nf_name( $key );
				if ( 'checklist' === Val::str( $row['control'] ?? '' ) ) {
					$chosen = array();
					foreach ( array_keys( Val::arr( $row['options'] ?? null ) ) as $option_value ) {
						if ( ! empty( $settings[ $name . '__' . (string) $option_value ] ) ) {
							$chosen[] = (string) $option_value;
						}
					}
					$incoming[ $key ] = $chosen;
					continue;
				}
				if ( 'pair' === Val::str( $row['control'] ?? '' ) ) {
					$incoming[ $key ] = array(
						'mode'  => Val::str( $settings[ $name . '__mode' ] ?? '' ),
						'value' => Val::str( $settings[ $name . '__value' ] ?? '' ),
					);
					continue;
				}
				if ( 'html' === Val::str( $row['control'] ?? '' ) ) {
					if ( is_array( $settings[ $name ] ?? null ) ) {
						$incoming[ $key ] = $settings[ $name ];
					} else {
						unset( $incoming[ $key ] );
					}
					continue;
				}
				if ( array_key_exists( $name, $settings ) ) {
					$value = $settings[ $name ];
					if ( 'field' === Val::str( $row['control'] ?? '' ) ) {
						$value = self::field_key( Val::str( $value ) );
					}
					$incoming[ $key ] = $value;
				}
			}
		}
		$split = Panel::split( $sections, $incoming );

		do_action( 'clicksyncr_ml_pro_panel_save', $form_id, 'ninjaforms', $split['pro'], $split['own'] );
	}

	/** @return \NF_Database_Models_Action|null */
	public static function action_model( int $form_id ): ?object {
		if ( $form_id <= 0 || ! function_exists( 'Ninja_Forms' ) ) {
			return null;
		}
		foreach ( Val::arr( Ninja_Forms()->form( $form_id )->get_actions() ) as $action ) {
			if ( is_object( $action ) && method_exists( $action, 'get_setting' ) && self::ACTION === Val::str( $action->get_setting( 'type' ) ) ) {
				/** @var \NF_Database_Models_Action $action */
				return $action;
			}
		}

		return null;
	}

	public function enqueue( string $hook_suffix ): void {
		unset( $hook_suffix );
		if ( 'ninja-forms' !== Val::get( 'page' ) || Val::get_int( 'form_id' ) <= 0 ) {
			return;
		}
		$path = SYNCR_ML_DIR . 'assets/js/ninja-builder.js';
		$ver  = Assets::version( $path );

		wp_enqueue_style( 'clicksyncr-ml-admin', SYNCR_ML_ASSETS . 'css/admin.css', array(), Assets::version( SYNCR_ML_DIR . 'assets/css/admin.css' ) );
		wp_enqueue_script( 'clicksyncr-ml-ninja', SYNCR_ML_ASSETS . 'js/ninja-builder.js', array(), $ver, true );
		wp_localize_script(
			'clicksyncr-ml-ninja',
			'syncrNinja_ml',
			array(
				'placeholder' => __( 'Select a form field', 'clicksyncr-for-mailerlite' ),
				'notMapped'   => __( 'Not mapped', 'clicksyncr-for-mailerlite' ),
				'notUsed'     => __( 'Not used', 'clicksyncr-for-mailerlite' ),
			)
		);
		Assets::panel( 'ninjaforms' );
	}
}
