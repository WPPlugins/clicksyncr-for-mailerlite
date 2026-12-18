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


final class Forminator implements Adapter {

	public const SLUG = 'clicksyncrml';
	public const META = 'forminator_addon_clicksyncrml_form_settings';

	public function builder(): string {
		return Builder::Forminator;
	}

	public function register(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	public function hook(): string {
		return 'forminator_page_forminator-cform-wizard';
	}

	/**
	 * @return list<string>
	 */
	public function consent_kinds(): array {
		return array( 'checkbox', 'radio', 'select', 'gdprcheckbox', 'consent' );
	}

	/**
	 * @return array<array-key,mixed>
	 */
	public function values( int $form_id ): array {
		return self::values_from( self::settings( $form_id ) );
	}

	/**
	 * @param array<array-key,mixed> $settings
	 * @return array<array-key,mixed>
	 */
	public static function values_from( array $settings ): array {
		$map   = array();
		$email = Val::str( $settings['email_field'] ?? '' );
		if ( '' !== $email || ( array_key_exists( 'email_field', $settings ) && '' !== Val::str( $settings['ml_group'] ?? ( $settings['ml_group'] ?? ( $settings['group_id'] ?? '' ) ) ) ) ) {
			$map[] = array(
				'provider' => 'email',
				'form'     => $email,
			);
		}
		foreach ( Val::str_map( $settings['fields_map'] ?? null ) as $provider => $element ) {
			if ( '' !== $element ) {
				$map[] = array(
					'provider' => (string) $provider,
					'form'     => $element,
				);
			}
		}

		return array(
			'api_key'           => Val::str( $settings['api_key'] ?? '' ),
			'group_id'          => Val::str( $settings['ml_group'] ?? ( $settings['ml_group'] ?? ( $settings['group_id'] ?? '' ) ) ),
			'field_map'         => $map,
			'consent_field'     => Val::str( $settings['consent_field'] ?? '' ),
			'status_preference' => StatusPreference::from_setting( $settings['status_preference'] ?? '' ),
		);
	}

	/**
	 * @param array<array-key,mixed> $settings
	 * @param array<array-key,mixed> $own
	 * @param array<string,string> $destinations id => label, to keep the group's name beside its id
	 * @return array<array-key,mixed>
	 */
	public static function apply( array $settings, array $own, array $destinations = array() ): array {
		if ( \ClickSyncr\MailerLite\Core\Access::credentials() && array_key_exists( 'api_key', $own ) && '' === Val::str( $own['api_key'] ) ) {
			$settings['api_key'] = '';
		}
		if ( array_key_exists( 'group_id', $own ) ) {
			$group    = Val::str( $own['group_id'] );
			$previous = Val::str( self::values_from( $settings )['group_id'] );
			$name     = $group === $previous ? Val::str( $settings['ml_group_name'] ?? ( $settings['ml_group_name'] ?? '' ) ) : '';
			$settings['ml_group']      = $group;
			$settings['ml_group_name'] = Val::str( $destinations[ $group ] ?? $name );
		}
		if ( array_key_exists( 'consent_field', $own ) ) {
			$settings['consent_field'] = Val::str( $own['consent_field'] );
		}
		if ( array_key_exists( 'status_preference', $own ) ) {
			$settings['status_preference'] = StatusPreference::from_setting( $own['status_preference'] );
		}
		if ( array_key_exists( 'field_map', $own ) ) {
			unset( $settings['email_field'] );
			$map                     = array();
			foreach ( Val::arr( $own['field_map'] ) as $row ) {
				$row      = Val::arr( $row );
				$provider = (string) preg_replace( '/[^A-Za-z0-9_-]/', '', Val::str( $row['provider'] ?? '' ) );
				$form     = Val::str( $row['form'] ?? '' );
				if ( '' === $provider || ( '' === $form && 'email' !== $provider ) ) {
					continue;
				}
				if ( 'email' === $provider ) {
					$settings['email_field'] = $form;
				} else {
					$map[ $provider ] = $form;
				}
			}
			$settings['fields_map'] = $map;
		}

		return $settings;
	}

	/**
	 * @param array<array-key,mixed> $own
	 */
	public function save( int $form_id, array $own ): void {
		$key = self::meta_key( $form_id );
		if ( '' === $key ) {
			return;
		}
		update_post_meta( $form_id, $key, self::apply( self::settings( $form_id ), $own ) );
	}

	/**
	 * @return array<string,array{label:string,kind:string}>
	 */
	public function fields( int $form_id ): array {
		$out = array();
		if ( $form_id <= 0 || ! class_exists( '\\Forminator_API' ) ) {
			return $out;
		}
		$fields = \Forminator_API::get_form_fields( $form_id );
		foreach ( Val::arr( is_array( $fields ) ? $fields : array() ) as $field ) {
			if ( ! is_object( $field ) || ! method_exists( $field, '__get' ) ) {
				continue;
			}
			$slug = Val::str( $field->slug ?? '' );
			$type = Val::str( $field->__get( 'type' ) ?? '' );
			if ( '' === $slug || in_array( $type, array( 'html', 'section', 'page-break', 'captcha', 'hidden', 'submit' ), true ) ) {
				continue;
			}
			$label        = Val::str_or( Val::str( $field->__get( 'field_label' ) ?? '' ), $slug );
			$out[ $slug ] = array(
				'label' => $label . ( '' !== $type ? ' - ' . $type : '' ),
				'kind'  => $type,
			);
			if ( in_array( $type, array( 'select', 'checkbox', 'radio' ), true ) ) {

				$options = array();
				foreach ( Val::arr( $field->__get( 'options' ) ?? null ) as $choice ) {
					$choice    = Val::arr( $choice );
					$text      = Val::str( $choice['label'] ?? '' );
					$options[] = array(
						'value' => Val::str_or( Val::str( $choice['value'] ?? '' ), $text ),
						'label' => $text,
					);
				}
				$out[ $slug ]['options'] = $options;
			}
		}

		return $out + Context::fields();
	}

	public function key( int $form_id ): string {
		return Credentials::resolve( $this->own_key( $form_id ) );
	}

	public function own_key( int $form_id ): string {
		return trim( Val::str( self::settings( $form_id )['api_key'] ?? '' ) );
	}

	/**
	 * @return list<int>
	 */
	public function configured_forms(): array {
		$out   = array();
		$posts = get_posts(
			array(
				'post_type'   => 'forminator_forms',
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		foreach ( $posts as $form_id ) {
			if ( '' !== Val::str( self::values_from( self::settings( Val::int( $form_id ) ) )['group_id'] ?? '' ) ) {
				$out[] = Val::int( $form_id );
			}
		}

		return $out;
	}

	public function store_key( int $form_id, string $key ): bool {
		if ( ! \ClickSyncr\MailerLite\Core\Access::credentials() ) {
			return false;
		}
		$meta = self::meta_key( $form_id );
		if ( '' === $meta ) {
			$meta = self::META;
		}
		$settings = self::settings( $form_id );
		$settings['api_key'] = $key;
		update_post_meta( $form_id, $meta, $settings );
		return hash_equals( $key, Val::str( self::settings( $form_id )['api_key'] ?? '' ) );
	}

	/**
	 * @return array<array-key,mixed>
	 */
	public static function settings( int $form_id ): array {
		$key = self::meta_key( $form_id );
		if ( '' === $key ) {
			return array();
		}
		$settings = Val::arr( get_post_meta( $form_id, $key, true ) );
		if ( self::META === $key ) {
			return $settings;
		}
		$plain = Val::arr( get_post_meta( $form_id, self::META, true ) );
		foreach ( $plain as $name => $value ) {
			if ( ! array_key_exists( $name, $settings ) ) {
				$settings[ $name ] = $value;
			}
		}

		return $settings;
	}

	public static function meta_key( int $form_id ): string {
		if ( $form_id <= 0 ) {
			return '';
		}
		$plain = '';
		foreach ( array_keys( Val::arr( get_post_meta( $form_id ) ) ) as $meta_key ) {
			$meta_key = (string) $meta_key;
			if ( strncmp( $meta_key, self::META, strlen( self::META ) ) !== 0 ) {
				continue;
			}
			if ( self::META === $meta_key ) {
				$plain = $meta_key;
				continue;
			}

			return $meta_key;
		}

		return $plain;
	}

	public function enqueue( string $hook_suffix ): void {
		unset( $hook_suffix );
		if ( strncmp( Val::get( 'page' ), 'forminator-cform', strlen( 'forminator-cform' ) ) !== 0 ) {
			return;
		}
		Assets::panel( 'forminator' );
	}
}
