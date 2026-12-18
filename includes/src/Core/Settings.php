<?php

declare(strict_types=1);

namespace ClickSyncr\MailerLite\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


final class Settings {

	private const PREFIX = 'syncr_ml_';

	/**
	 * @param mixed $default_value
	 * @return mixed
	 */
	public static function get( int $form_id, string $key, $default_value = null ) {
		return get_option( self::PREFIX . 'form_' . $form_id . '_' . $key, $default_value );
	}

	/**
	 * @param mixed $value
	 */
	public static function update( int $form_id, string $key, $value ): bool {
		if ( 'api_key' === $key && ! Access::credentials() ) {
			return false;
		}
		return update_option( self::PREFIX . 'form_' . $form_id . '_' . $key, $value );
	}

	public static function delete( int $form_id, string $key ): bool {
		if ( 'api_key' === $key && ! Access::credentials() ) {
			return false;
		}
		return delete_option( self::PREFIX . 'form_' . $form_id . '_' . $key );
	}

	/**
	 * @return array<array-key,mixed>
	 */
	public static function get_all( int $form_id ): array {
		return array(
			'enabled'           => self::get( $form_id, 'enabled', false ),
			'api_key'           => self::get( $form_id, 'api_key', '' ),
			'group_id'          => self::get( $form_id, 'group_id', '' ),
			'field_map'         => self::get( $form_id, 'field_map', array() ),
			'consent_field'     => self::get( $form_id, 'consent_field', '' ),
			'status_preference' => self::get( $form_id, 'status_preference', '' ),
		);
	}

	public static function delete_all( int $form_id ): void {
		foreach ( array( 'enabled', 'api_key', 'group_id', 'field_map', 'consent_field', 'status_preference', 'cached_groups', 'cached_fields' ) as $key ) {
			self::delete( $form_id, $key );
		}
	}

	public static function is_configured( int $form_id ): bool {
		return '' !== Credentials::resolve( Val::str( self::get( $form_id, 'api_key', '' ) ) )
			&& '' !== Val::str( self::get( $form_id, 'group_id', '' ) );
	}

	public static function get_api_key( int $form_id ): string {
		return Val::str( self::get( $form_id, 'api_key', '' ) );
	}

	public static function key_for_form( string $builder, int $form_id ): string {
		if ( $form_id <= 0 ) {
			return '';
		}
		if ( null === Builder::tryFrom( $builder ) ) {
			return '';
		}
		$adapter = Builder::adapter( $builder );

		return class_exists( $adapter ) ? ( new $adapter() )->key( $form_id ) : '';
	}

	public static function group_for_form( string $builder, int $form_id ): string {
		if ( 'cf7' === $builder ) {
			return Val::str( self::get( $form_id, 'group_id', '' ) );
		}

		return '';
	}


	public static function store_api_key( int $form_id, string $api_key ): bool {
		if ( ! Access::credentials() ) {
			return false;
		}
		$name = self::PREFIX . 'form_' . $form_id . '_api_key';
		update_option( $name, $api_key, false );
		if ( function_exists( 'wp_set_option_autoload' ) ) {
			wp_set_option_autoload( $name, false );
		}
		return Val::str( get_option( $name, '' ) ) === $api_key && ! array_key_exists( $name, wp_load_alloptions( true ) );
	}
}
