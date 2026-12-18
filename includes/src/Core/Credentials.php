<?php

declare(strict_types=1);

namespace ClickSyncr\MailerLite\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Credentials {

	private const OPTION = '_clicksyncr_ml_settings';

	public const SCHEMA = 'syncr_ml_key_schema';

	private const LOCK = 'syncr_ml_key_upgrade';

	private const FORM = 'syncr_ml_key_';

	public static function boot(): void {
		add_action( 'admin_init', array( self::class, 'upgrade' ) );
	}

	public static function shared(): string {
		$settings = Val::arr( get_option( self::OPTION ) );
		return Val::str( $settings['apiKey'] ?? '' );
	}

	public static function per_form(): bool {
		return 2 <= Val::int( get_option( self::SCHEMA, 0 ) );
	}

	public static function resolve( string ...$candidates ): string {
		foreach ( $candidates as $candidate ) {
			$candidate = trim( $candidate );
			if ( '' !== $candidate ) {
				return $candidate;
			}
		}
		return self::per_form() ? '' : self::shared();
	}

	public static function stored( string $builder, int $form_id ): string {
		return $form_id > 0 ? trim( Val::str( get_option( self::name( $builder, $form_id ), '' ) ) ) : '';
	}

	public static function store_form( string $builder, int $form_id, string $key ): bool {
		if ( $form_id <= 0 || ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		$name = self::name( $builder, $form_id );
		$key  = sanitize_text_field( $key );
		if ( '' === $key ) {
			delete_option( $name );
		} else {
			update_option( $name, $key, false );
		}

		return self::stored( $builder, $form_id ) === $key;
	}

	public static function upgrade(): void {
		if ( self::per_form() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! add_option( self::LOCK, (string) time(), '', false ) ) {
			if ( time() - Val::int( get_option( self::LOCK, 0 ) ) < 300 ) {
				return;
			}
			update_option( self::LOCK, (string) time(), false );
		}
		if ( class_exists( \ClickSyncr\MailerLite\Builders\NinjaForms::class ) ) {
			\ClickSyncr\MailerLite\Builders\NinjaForms::migrate_legacy_setting();
		}
		if ( class_exists( '\\GFForms' ) && class_exists( \ClickSyncr\MailerLite\Builders\GravityFeed::class ) ) {
			\ClickSyncr\MailerLite\Builders\GravityFeed::get_instance()->get_plugin_settings();
		}
		$shared = self::shared();
		if ( '' !== $shared ) {
			foreach ( Builder::adapters() as $adapter ) {
				foreach ( $adapter->configured_forms() as $form_id ) {
					if ( '' === $adapter->own_key( $form_id ) ) {
						$adapter->store_key( $form_id, $shared );
					}
				}
			}
		}
		update_option( self::SCHEMA, 2, false );
		delete_option( self::LOCK );
	}

	public static function store_shared( string $api_key, bool $status, string $builder = '' ): void {
		if ( ! current_user_can( 'manage_options' ) || ( '' !== $builder && ! Access::account( $builder ) ) ) {
			return;
		}
		update_option(
			self::OPTION,
			array(
				'apiKey' => sanitize_text_field( $api_key ),
				'status' => $status,
			),
			false
		);
	}

	private static function name( string $builder, int $form_id ): string {
		return self::FORM . sanitize_key( $builder ) . '_' . $form_id;
	}
}
