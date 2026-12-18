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
use ClickSyncr\MailerLite\Core\Provider;
use ClickSyncr\MailerLite\Core\StatusPreference;
use ClickSyncr\MailerLite\Core\Val;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


final class FluentForms implements Adapter {

	public const INTEGRATION = 'clicksyncr_mailerlite';
	public const OPTION      = '_clicksyncr_ml_settings';
	public const FEEDS       = 'clicksyncr_ml_feeds';

	public function builder(): string {
		return Builder::FluentForms;
	}

	public function register(): void {

		add_action( 'init', array( $this, 'boot' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );

		add_filter( 'fluentform/exclude_js_slugs_from_dequeue', array( $this, 'keep_scripts' ) );
		add_filter( 'fluentform/notifying_async_' . self::INTEGRATION, '__return_false' );
	}

	/**
	 * @return array<mixed>
	 * @param mixed $slugs
	 */
	public function keep_scripts( $slugs ): array {
		$slugs   = Val::str_list( $slugs );
		$slugs[] = 'clicksyncr';

		return array_values( array_unique( $slugs ) );
	}

	public function boot(): void {
		if ( class_exists( 'FluentForm\\App\\Http\\Controllers\\IntegrationManagerController' ) && class_exists( FluentIntegration::class ) ) {
			new FluentIntegration();
		}
	}

	public function hook(): string {
		return 'fluent-forms_page_fluent_forms';
	}

	/**
	 * @return list<string>
	 */
	public function consent_kinds(): array {
		return array( 'input_checkbox', 'input_radio', 'select', 'terms_and_condition', 'gdpr_agreement' );
	}

	/**
	 * @return array<array-key,mixed>
	 */
	public function values( int $form_id ): array {
		return self::values_from( self::first_feed( $form_id )['value'] ?? array() );
	}

	/**
	 * @param array<array-key,mixed> $feed
	 * @return array<array-key,mixed>
	 */
	public static function values_from( array $feed ): array {
		$map   = array();
		$email = self::field_name( Val::str( $feed['fieldEmailAddress'] ?? '' ) );
		if ( '' !== $email ) {
			$map[] = array(
				'provider' => 'email',
				'form'     => $email,
			);
		}
		foreach ( Val::arr( $feed['merge_fields'] ?? null ) as $provider => $code ) {
			$name = self::field_name( Val::str( $code ) );
			if ( '' !== $name ) {
				$map[] = array(
					'provider' => (string) $provider,
					'form'     => $name,
				);
			}
		}

		return array(
			'api_key'           => '',
			'group_id'          => Val::str( $feed['list_id'] ?? '' ),
			'field_map'         => $map,
			'consent_field'     => Val::str( $feed['consent_field'] ?? '' ),
			'status_preference' => StatusPreference::from_setting( $feed['status_preference'] ?? '' ),
		);
	}

	public static function field_name( string $stored ): string {
		return 1 === preg_match( '/^\{inputs\.([^}]+)\}$/', $stored, $m ) ? $m[1] : $stored;
	}

	public static function smartcode( string $name ): string {
		$name = self::field_name( $name );

		return '' === $name ? '' : '{inputs.' . $name . '}';
	}

	/**
	 * @param array<array-key,mixed> $feed
	 * @param array<array-key,mixed> $own
	 * @return array<array-key,mixed>
	 */
	public static function apply( array $feed, array $own ): array {
		if ( array_key_exists( 'group_id', $own ) ) {
			$feed['list_id'] = Val::str( $own['group_id'] );
		}
		if ( array_key_exists( 'consent_field', $own ) ) {
			$feed['consent_field'] = self::field_name( Val::str( $own['consent_field'] ) );
		}
		if ( array_key_exists( 'status_preference', $own ) ) {
			$feed['status_preference'] = StatusPreference::from_setting( $own['status_preference'] );
		}
		if ( array_key_exists( 'field_map', $own ) ) {
			$feed['fieldEmailAddress'] = '';
			$merge = array();
			foreach ( Val::arr( $own['field_map'] ) as $row ) {
				$row      = Val::arr( $row );
				$provider = (string) preg_replace( '/[^A-Za-z0-9_-]/', '', Val::str( $row['provider'] ?? '' ) );
				$form     = Val::str( $row['form'] ?? '' );
				if ( '' === $provider || '' === $form ) {
					continue;
				}
				if ( 'email' === $provider ) {
					$feed['fieldEmailAddress'] = self::smartcode( $form );
				} else {
					$merge[ $provider ] = self::smartcode( $form );
				}
			}
			$feed['merge_fields'] = $merge;
		}

		return $feed;
	}

	/**
	 * @param array<array-key,mixed> $own
	 */
	public function save( int $form_id, array $own ): void {
		global $wpdb;
		$first = self::first_feed( $form_id );
		if ( array() === $first || ! $wpdb instanceof \wpdb ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one write to a Fluent Forms table.
		$wpdb->update(
			$wpdb->prefix . 'fluentform_form_meta',
			array( 'value' => (string) wp_json_encode( self::apply( Val::arr( $first['value'] ?? null ), $own ) ) ),
			array( 'id' => Val::int( $first['id'] ?? 0 ) ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * @return array<string,array{label:string,kind:string}>
	 */
	public function fields( int $form_id ): array {
		$out = array();
		self::walk( self::form_fields( $form_id ), $out );

		return $out + Context::fields();
	}

	/**
	 * @param array<mixed>                                 $fields
	 * @param array<string,array{label:string,kind:string}> $out
	 */
	private static function walk( array $fields, array &$out ): void {
		foreach ( $fields as $field ) {
			$field   = Val::arr( $field );
			$element = Val::str( $field['element'] ?? '' );
			if ( 'container' === $element ) {
				foreach ( Val::arr( $field['columns'] ?? null ) as $column ) {
					self::walk( Val::arr( Val::arr( $column )['fields'] ?? null ), $out );
				}
				continue;
			}
			$name = Val::str( Val::arr( $field['attributes'] ?? null )['name'] ?? '' );
			if ( '' === $name || in_array( $element, array( 'custom_submit_button', 'custom_html', 'section_break', 'shortcode', 'recaptcha', 'hcaptcha', 'turnstile', 'form_step' ), true ) ) {
				continue;
			}
			$label        = Val::str_or( Val::str( Val::arr( $field['settings'] ?? null )['label'] ?? '' ), $name );
			$kind         = strncmp( $element, 'input_', strlen( 'input_' ) ) === 0 ? (string) substr( $element, 6 ) : $element;
			$out[ $name ] = array(
				'label' => $label . ( '' !== $kind ? ' - ' . $kind : '' ),
				'kind'  => $element,
			);
			$raw_options  = Val::arr( Val::arr( $field['settings'] ?? null )['advanced_options'] ?? null );
			if ( array() === $raw_options ) {
				foreach ( Val::arr( $field['options'] ?? null ) as $value => $label ) {
					if ( is_scalar( $label ) ) {
						$raw_options[] = array(
							'value' => (string) $value,
							'label' => Val::flat( $label ),
						);
					}
				}
			}
			$options = \ClickSyncr\MailerLite\Core\BuilderPanel::choices( $raw_options );
			if ( array() !== $options ) {
				$out[ $name ]['options'] = $options;
			}
			foreach ( Val::arr( $field['fields'] ?? null ) as $child ) {
				$child      = Val::arr( $child );
				$attributes = Val::arr( $child['attributes'] ?? null );
				$child_name = Val::str( $attributes['name'] ?? '' );
				if ( '' === $child_name || false === ( Val::arr( $child['settings'] ?? null )['visible'] ?? true ) ) {
					continue;
				}
				$child['attributes']         = $attributes;
				$child['attributes']['name'] = $name . '.' . $child_name;
				self::walk( array( $child ), $out );
			}
		}
	}

	/**
	 * @return array<mixed>
	 */
	public static function form_fields( int $form_id ): array {
		global $wpdb;
		if ( $form_id <= 0 || ! $wpdb instanceof \wpdb ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one read of a Fluent Forms table.
		$json = $wpdb->get_var( $wpdb->prepare( 'SELECT form_fields FROM %i WHERE id = %d', $wpdb->prefix . 'fluentform_forms', $form_id ) );

		return Val::arr( Val::arr( json_decode( Val::str( $json ), true ) )['fields'] ?? null );
	}

	public function key( int $form_id ): string {
		return Credentials::resolve( $this->own_key( $form_id ) );
	}

	public function own_key( int $form_id ): string {
		return Credentials::stored( Builder::FluentForms, $form_id );
	}

	/**
	 * @return list<int>
	 */
	public function configured_forms(): array {
		global $wpdb;
		if ( ! $wpdb instanceof \wpdb ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one read of a Fluent Forms table during the key upgrade.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT form_id FROM %i WHERE meta_key = %s', $wpdb->prefix . 'fluentform_form_meta', self::FEEDS ) );

		return array_values( array_filter( array_map( array( Val::class, 'int' ), is_array( $ids ) ? $ids : array() ) ) );
	}

	public function store_key( int $form_id, string $key ): bool {
		if ( ! \ClickSyncr\MailerLite\Core\Access::credentials() ) {
			return false;
		}

		return Credentials::store_form( Builder::FluentForms, $form_id, $key );
	}

	/**
	 * @return array{id?:int,value?:array<array-key,mixed>}
	 */
	public static function first_feed( int $form_id ): array {
		global $wpdb;
		if ( $form_id <= 0 || ! $wpdb instanceof \wpdb ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one read of a Fluent Forms table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, value FROM %i WHERE form_id = %d AND meta_key = %s ORDER BY id ASC LIMIT 1', $wpdb->prefix . 'fluentform_form_meta', $form_id, self::FEEDS ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			return array();
		}

		return array(
			'id'    => Val::int( $row['id'] ?? 0 ),
			'value' => Val::arr( json_decode( Val::str( $row['value'] ?? '' ), true ) ),
		);
	}

	public function enqueue( string $hook_suffix ): void {
		unset( $hook_suffix );
		if ( 'fluent_forms' !== Val::get( 'page' ) || 'settings' !== Val::get( 'route' ) ) {
			return;
		}
		wp_enqueue_style( 'clicksyncr-ml-admin', SYNCR_ML_ASSETS . 'css/admin.css', array(), Assets::version( SYNCR_ML_DIR . 'assets/css/admin.css' ) );
		Assets::panel( 'fluentforms' );
	}
}
