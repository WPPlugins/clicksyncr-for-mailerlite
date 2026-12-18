<?php
/**
 * @package   clicksyncr-for-mailerlite
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\MailerLite\Builders;

use ClickSyncr\MailerLite\Admin\PanelHeader;
use ClickSyncr\MailerLite\Admin\PanelRows;
use ClickSyncr\MailerLite\Core\Assets;
use ClickSyncr\MailerLite\Core\Builder;
use ClickSyncr\MailerLite\Core\Context;
use ClickSyncr\MailerLite\Core\Catalog;
use ClickSyncr\MailerLite\Core\Credentials;
use ClickSyncr\MailerLite\Core\Edition;
use ClickSyncr\MailerLite\Core\Panel;
use ClickSyncr\MailerLite\Core\Provider;
use ClickSyncr\MailerLite\Core\StatusPreference;
use ClickSyncr\MailerLite\Core\Val;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


final class WPForms implements Adapter {

	private const SECTION = 'clicksyncr-for-mailerlite';
	private const FLAT    = 'syncr_ml_';
	private const GROUP   = 'syncr_ml';

	public function builder(): string {
		return Builder::WPForms;
	}

	public function register(): void {
		add_filter( 'wpforms_builder_settings_sections', array( $this, 'section' ), 20, 2 );
		add_action( 'wpforms_form_settings_panel_content', array( $this, 'render' ), 20 );
		add_action( 'wpforms_builder_enqueues', array( $this, 'enqueue' ) );
		add_filter( 'wpforms_save_form_args', array( $this, 'save_args' ), 10, 3 );
		add_action( 'admin_init', array( $this, 'guard_export' ) );
	}

	public function guard_export(): void {
		if ( current_user_can( 'manage_options' ) || ! isset( $_POST['wpforms-tools-export-forms-nonce'], $_POST['forms'] ) ) {
			return;
		}
		$nonce = Val::post( 'wpforms-tools-export-forms-nonce' );
		if ( ! wp_verify_nonce( $nonce, 'wpforms_export_forms_nonce' ) ) {
			return;
		}
		foreach ( Val::post_ids( 'forms' ) as $form ) {
			$post = get_post( Val::int( $form ) );
			if ( ! $post instanceof \WP_Post || 'wpforms' !== $post->post_type ) {
				continue;
			}
			$data     = Val::arr( json_decode( $post->post_content, true ) );
			$settings = Val::arr( $data['settings'] ?? null );
			$group    = Val::arr( $settings[ self::GROUP ] ?? null );
			if ( '' !== Val::str( $settings[ self::FLAT . 'api_key' ] ?? '' ) || '' !== Val::str( $group['api_key'] ?? '' ) ) {
				wp_die( esc_html__( 'Only site administrators can export a form with a saved connection key.', 'clicksyncr-for-mailerlite' ), '', array( 'response' => 403 ) );
			}
		}
	}

	public function hook(): string {
		return 'wpforms_builder_enqueues';
	}

	/**
	 * @return list<string>
	 */
	public function consent_kinds(): array {
		return array( 'gdpr-checkbox', 'checkbox', 'radio', 'select' );
	}

	/**
	 * @return array<mixed>
	 * @param mixed $sections
	 * @param mixed $form_data
	 */
	public function section( $sections, $form_data ): array {
		unset( $form_data );
		$sections = Val::arr( $sections );
		$sections[ self::SECTION ] = __( 'ClickSyncr for MailerLite', 'clicksyncr-for-mailerlite' );

		return $sections;
	}

	/**
	 * @param mixed $instance
	 */
	public function render( $instance ): void {
		$form_data = is_object( $instance ) ? Val::arr( $instance->form_data ?? null ) : array();
		$form_id   = Val::int( $form_data['id'] ?? 0 );

		printf(
			'<div class="wpforms-panel-content-section wpforms-panel-content-section-%1$s" data-panel="%1$s"><div class="wpforms-panel-content-section-title">%2$s</div>',
			esc_attr( self::SECTION ),
			esc_html( __( 'ClickSyncr for MailerLite', 'clicksyncr-for-mailerlite' ) )
		);
		if ( $form_id <= 0 ) {
			echo '<p>' . esc_html__( 'Save the form once, then come back to connect it.', 'clicksyncr-for-mailerlite' ) . '</p></div>';

			return;
		}

		$values       = self::values_from( $form_data );
		$key          = Credentials::resolve( Val::str( $values['api_key'] ?? '' ) );
		$values['api_key'] = $key;
		$destinations = '' !== $key ? Catalog::group_options( $key ) : array();
		$fields       = self::fields_from( $form_data ) + Context::fields();

		PanelRows::$name_prefix = 'settings[' . self::GROUP . ']';
		$sections               = Panel::describe( $destinations, $fields, $values, $form_id, 'wpforms', $this->consent_kinds(), Panel::rule_targets_for( $key ) );

		printf(
			'<div id="%1$s" class="syncr-panel"><div id="%1$s-panel" data-syncr-form="%2$d" data-syncr-builder="wpforms" data-syncr-kinds="%3$s">',
			esc_attr( Provider::PANEL_ID ),
			(int) $form_id,
			esc_attr(
				(string) wp_json_encode(
					array(
						'email'    => array( 'email' ),
						'number'   => array( 'number', 'number-slider' ),
						'date'     => array( 'date-time' ),
						'not_text' => array( 'checkbox', 'gdpr-checkbox', 'file-upload' ),
					)
				)
			)
		);
		PanelHeader::output( $key, Val::str( $values['group_id'] ?? '' ) );
		echo '<select id="' . esc_attr( Provider::PANEL_ID ) . '-field-options" hidden style="display:none" aria-hidden="true" tabindex="-1">';
		$first = true;
		foreach ( $fields as $field_id => $field ) {

			printf( '<option value="%s" data-kind="%s"%s%s>%s</option>', esc_attr( (string) $field_id ), esc_attr( $field['kind'] ), $first ? ' selected' : '', isset( $field['options'] ) && is_array( $field['options'] ) ? ' data-options="' . esc_attr( (string) wp_json_encode( array_values( $field['options'] ) ) ) . '"' : '', esc_html( $field['label'] ) );
			$first = false;
		}
		echo '</select>';
		PanelRows::render( $sections, Edition::pro_active() );
		PanelRows::$name_prefix = 'syncr_ml';
		echo '</div></div></div>';
	}

	/**
	 * @return array<array-key,mixed>
	 */
	public function values( int $form_id ): array {
		return self::values_from( self::load( $form_id ) );
	}

	/**
	 * @param array<mixed> $form_data
	 * @return array<array-key,mixed>
	 */
	public static function values_from( array $form_data ): array {
		$settings = Val::arr( $form_data['settings'] ?? null );
		$map      = array();
		foreach ( $settings as $setting => $value ) {
			$setting = (string) $setting;
			if ( strncmp( $setting, self::FLAT . 'map_', strlen( self::FLAT . 'map_' ) ) === 0 && ( '' !== Val::str( $value ) || self::FLAT . 'map_email' === $setting ) ) {
				$map[] = array(
					'provider' => (string) substr( $setting, strlen( self::FLAT . 'map_' ) ),
					'form'     => Val::str( $value ),
				);
			}
		}

		return array(
			'api_key'           => Val::str( $settings[ self::FLAT . 'api_key' ] ?? '' ),
			'group_id'          => Val::str( $settings[ self::FLAT . 'group_id' ] ?? '' ),
			'field_map'         => $map,
			'consent_field'     => Val::str( $settings[ self::FLAT . 'consent_field' ] ?? '' ),
			'status_preference' => StatusPreference::from_setting( $settings[ self::FLAT . 'status_preference' ] ?? '' ),
		);
	}

	/**
	 * @param array<array-key,mixed> $settings
	 * @param array<array-key,mixed> $own
	 * @return array<array-key,mixed>
	 */
	public static function apply( array $settings, array $own ): array {
		if ( \ClickSyncr\MailerLite\Core\Access::credentials() && array_key_exists( 'api_key', $own ) ) {
			$typed = Val::str( $own['api_key'] );
			if ( '' === $typed ) {
				$settings[ self::FLAT . 'api_key' ] = '';
			} elseif ( strpos( $typed, '•' ) === false && strpos( $typed, '*' ) === false ) {
				$client = Provider::CLIENT;
				if ( class_exists( $client ) && ! empty( ( new $client( $typed ) )->test()['success'] ) ) {
					$settings[ self::FLAT . 'api_key' ] = $typed;
				}
			}
		}
		if ( array_key_exists( 'group_id', $own ) ) {
			$settings[ self::FLAT . 'group_id' ] = Val::str( $own['group_id'] );
		}
		if ( array_key_exists( 'consent_field', $own ) ) {
			$settings[ self::FLAT . 'consent_field' ] = Val::str( $own['consent_field'] );
		}
		if ( array_key_exists( 'status_preference', $own ) ) {
			$settings[ self::FLAT . 'status_preference' ] = StatusPreference::from_setting( $own['status_preference'] );
		}
		if ( array_key_exists( 'field_map', $own ) ) {
			foreach ( array_keys( $settings ) as $setting ) {
				if ( strncmp( (string) $setting, self::FLAT . 'map_', strlen( self::FLAT . 'map_' ) ) === 0 ) {
					$settings[ $setting ] = '';

				}
			}
			foreach ( Val::arr( $own['field_map'] ) as $row ) {
				$row      = Val::arr( $row );
				$provider = preg_replace( '/[^A-Za-z0-9_-]/', '', Val::str( $row['provider'] ?? '' ) );
				$form     = Val::str( $row['form'] ?? '' );
				if ( '' !== $provider && ( '' !== $form || 'email' === $provider ) ) {
					$settings[ self::FLAT . 'map_' . $provider ] = $form;
				}
			}
		}

		return $settings;
	}

	/**
	 * @param array<array-key,mixed> $own
	 */
	public function save( int $form_id, array $own ): void {
		$form_data = self::load( $form_id );
		if ( array() === $form_data ) {
			return;
		}
		$form_data['settings'] = self::apply( Val::arr( $form_data['settings'] ?? null ), $own );
		self::store( $form_id, $form_data );
	}

	/**
	 * @param mixed $form Post data about to be saved.
	 * @param mixed $data Decoded form data.
	 * @param mixed $args Save arguments.
	 * @return mixed
	 */
	public function save_args( $form, $data = null, $args = null ) {
		unset( $args );
		if ( ! is_array( $form ) || ! function_exists( 'wpforms_encode' ) ) {
			return $form;
		}

		$decoded = Val::arr( json_decode( wp_unslash( Val::str( $form['post_content'] ?? '' ) ), true ) );
		if ( array() === $decoded && is_array( $data ) ) {
			$decoded = $data;
		}
		if ( array() === $decoded ) {
			return $form;
		}
		$form_id  = Val::int( $form['ID'] ?? ( Val::arr( $data )['id'] ?? 0 ) );
		if ( $form_id > 0 ) {
			\ClickSyncr\MailerLite\Core\Access::require_form( 'wpforms', $form_id );
		}
		$settings = Val::arr( $decoded['settings'] ?? null );
		$posted   = Val::arr( $settings[ self::GROUP ] ?? null );
		unset( $settings[ self::GROUP ] );

		$saved = Val::arr( self::load( $form_id )['settings'] ?? null );
		if ( ! \ClickSyncr\MailerLite\Core\Access::credentials() ) {
			$settings[ self::FLAT . 'api_key' ] = Val::str( $saved[ self::FLAT . 'api_key' ] ?? '' );
		}
		foreach ( $saved as $setting => $value ) {
			if ( strncmp( (string) $setting, self::FLAT, strlen( self::FLAT ) ) === 0 && ! array_key_exists( $setting, $settings ) ) {
				$settings[ $setting ] = $value;
			}
		}

		if ( array() !== $posted ) {
			$sections             = Panel::describe( array(), array(), self::values_from( array( 'settings' => $settings ) ), $form_id, 'wpforms', $this->consent_kinds() );
			$split                = Panel::split( $sections, self::clean( $posted ) );
			$settings             = self::apply( $settings, $split['own'] );
			$decoded['settings']  = $settings;
			$form['post_content'] = wpforms_encode( $decoded );

			do_action( 'clicksyncr_ml_pro_panel_save', $form_id, 'wpforms', $split['pro'], $split['own'] );

			return $form;
		}

		$decoded['settings']  = $settings;
		$form['post_content'] = wpforms_encode( $decoded );

		return $form;
	}

	/**
	 * @return array<string,array{label:string,kind:string}>
	 */
	public function fields( int $form_id ): array {
		return self::fields_from( self::load( $form_id ) ) + Context::fields();
	}

	/**
	 * @param array<mixed> $form_data
	 * @return array<string,array{label:string,kind:string}>
	 */
	private static function fields_from( array $form_data ): array {
		$out = array();
		if ( ! function_exists( 'wpforms_get_form_fields' ) ) {
			return $out;
		}
		foreach ( Val::arr( wpforms_get_form_fields( $form_data ) ) as $field_id => $field ) {
			$field                     = Val::arr( $field );
			$type                      = Val::str( $field['type'] ?? '' );
			$label                     = Val::str( $field['label'] ?? '' );
			$out[ (string) $field_id ] = array(
				'label' => ( '' !== $label ? $label : '#' . $field_id ) . ( '' !== $type ? ' - ' . $type : '' ),
				'kind'  => $type,
			);
			if ( in_array( $type, array( 'select', 'checkbox', 'radio' ), true ) ) {

				$options = array();
				foreach ( Val::arr( $field['choices'] ?? null ) as $choice ) {
					$choice    = Val::arr( $choice );
					$text      = Val::str( $choice['label'] ?? '' );
					$options[] = array(
						'value' => Val::str_or( Val::str( $choice['value'] ?? '' ), $text ),
						'label' => $text,
					);
				}
				$out[ (string) $field_id ]['options'] = $options;
			}
		}

		return $out;
	}

	public function key( int $form_id ): string {
		return Credentials::resolve( $this->own_key( $form_id ) );
	}

	public function own_key( int $form_id ): string {
		return trim( Val::str( $this->values( $form_id )['api_key'] ?? '' ) );
	}

	/**
	 * @return list<int>
	 */
	public function configured_forms(): array {
		$out   = array();
		$posts = get_posts(
			array(
				'post_type'   => 'wpforms',
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		foreach ( $posts as $form_id ) {
			if ( '' !== Val::str( $this->values( Val::int( $form_id ) )['group_id'] ?? '' ) ) {
				$out[] = Val::int( $form_id );
			}
		}

		return $out;
	}

	public function store_key( int $form_id, string $key ): bool {
		if ( ! \ClickSyncr\MailerLite\Core\Access::credentials() ) {
			return false;
		}
		$post = get_post( $form_id );
		if ( ! $post instanceof \WP_Post || 'wpforms' !== $post->post_type ) {
			return false;
		}
		$raw       = $post->post_content;
		$form_data = Val::arr( json_decode( $raw, true ) );
		if ( array() === $form_data ) {
			return false;
		}
		$settings = Val::arr( $form_data['settings'] ?? null );
		if ( Val::str( $settings[ self::FLAT . 'api_key' ] ?? '' ) === $key ) {
			return true;
		}
		$settings[ self::FLAT . 'api_key' ] = $key;
		$form_data['settings']              = $settings;
		$encoded                            = wp_json_encode( $form_data );
		if ( false === $encoded ) {
			return false;
		}
		$result = wp_update_post(
			wp_slash(
				array(
					'ID'           => $form_id,
					'post_content' => $encoded,
				)
			),
			true
		);
		if ( is_wp_error( $result ) || 0 === $result ) {
			return false;
		}
		$saved = get_post( $form_id );
		return $saved instanceof \WP_Post
			&& Val::str( Val::arr( Val::arr( json_decode( $saved->post_content, true ) )['settings'] ?? null )[ self::FLAT . 'api_key' ] ?? '' ) === $key;
	}

	/**
	 * @return array<mixed>
	 */
	private static function load( int $form_id ): array {
		if ( $form_id <= 0 || ! function_exists( 'wpforms' ) ) {
			return array();
		}
		$handler = wpforms()->obj( 'form' );
		if ( ! is_object( $handler ) || ! method_exists( $handler, 'get' ) ) {
			return array();
		}
		$args = array( 'content_only' => true );
		if ( \ClickSyncr\MailerLite\Core\Access::account( 'wpforms' ) ) {
			$args['cap'] = false;
		}
		$saved = $handler->get( $form_id, $args );

		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * @param array<mixed> $form_data
	 */
	private static function store( int $form_id, array $form_data ): bool {
		$handler = function_exists( 'wpforms' ) ? wpforms()->obj( 'form' ) : null;
		if ( ! is_object( $handler ) || ! method_exists( $handler, 'update' ) ) {
			return false;
		}
		$form_data['id'] = $form_id;

		return false !== $handler->update( $form_id, $form_data, array( 'skip_revision' => true ) );
	}

	/**
	 * @return array<array-key,mixed>
	 * @param mixed $raw
	 */
	private static function clean( $raw ): array {
		$out = array();
		foreach ( Val::arr( $raw ) as $key => $value ) {
			$key = (string) $key;
			if ( 1 !== preg_match( '/^[A-Za-z0-9_:\-]{1,64}$/', $key ) ) {
				continue;
			}
			if ( is_array( $value ) ) {
				$out[ $key ] = array_map(
					static fn ( $item ) => is_array( $item ) ? self::clean( $item ) : sanitize_text_field( Val::flat( $item ) ),
					$value
				);
			} elseif ( is_scalar( $value ) ) {
				$out[ $key ] = sanitize_text_field( (string) $value );
			}
		}

		return $out;
	}

	public function enqueue(): void {
		Assets::panel( 'wpforms' );
	}
}
