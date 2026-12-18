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
use ClickSyncr\MailerLite\Core\Context;
use ClickSyncr\MailerLite\Core\Credentials;
use ClickSyncr\MailerLite\Core\Provider;
use ClickSyncr\MailerLite\Core\StatusPreference;
use ClickSyncr\MailerLite\Core\Val;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


final class Gravity implements Adapter {

	public function builder(): string {
		return Builder::Gravity;
	}

	public function register(): void {
	}

	public function hook(): string {
		return 'toplevel_page_gf_edit_forms';
	}

	/**
	 * @return list<string>
	 */
	public function consent_kinds(): array {
		return array( 'checkbox', 'consent', 'radio', 'select' );
	}

	/**
	 * @return array<array-key,mixed>
	 */
	public function values( int $form_id ): array {
		$feed = self::first_feed( $form_id );

		return self::values_from( Val::arr( $feed['meta'] ?? null ) );
	}

	/**
	 * @param array<array-key,mixed> $meta
	 * @return array<array-key,mixed>
	 */
	public static function values_from( array $meta ): array {
		$map = array();
		foreach ( $meta as $setting => $value ) {
			$setting = (string) $setting;
			if ( strncmp( $setting, 'clicksyncr_map_', strlen( 'clicksyncr_map_' ) ) === 0 && ( '' !== Val::str( $value ) || 'clicksyncr_map_email' === $setting ) ) {
				$map[] = array(
					'provider' => (string) substr( $setting, strlen( 'clicksyncr_map_' ) ),
					'form'     => Val::str( $value ),
				);
			}
		}

		return array(
			'api_key'           => '',
			'group_id'          => Val::str( $meta['ml_group'] ?? '' ),
			'field_map'         => $map,
			'consent_field'     => Val::str( $meta['consent_field'] ?? '' ),
			'status_preference' => StatusPreference::from_setting( $meta['status_preference'] ?? '' ),
		);
	}

	/**
	 * @param array<array-key,mixed> $meta
	 * @param array<array-key,mixed> $own
	 * @return array<array-key,mixed>
	 */
	public static function apply( array $meta, array $own ): array {
		if ( array_key_exists( 'group_id', $own ) ) {
			$meta['ml_group'] = Val::str( $own['group_id'] );
		}
		if ( array_key_exists( 'consent_field', $own ) ) {
			$meta['consent_field'] = Val::str( $own['consent_field'] );
		}
		if ( array_key_exists( 'status_preference', $own ) ) {
			$meta['status_preference'] = StatusPreference::from_setting( $own['status_preference'] );
		}
		if ( array_key_exists( 'field_map', $own ) ) {
			foreach ( array_keys( $meta ) as $setting ) {
				if ( strncmp( (string) $setting, 'clicksyncr_map_', strlen( 'clicksyncr_map_' ) ) === 0 ) {
					unset( $meta[ $setting ] );
				}
			}
			foreach ( Val::arr( $own['field_map'] ) as $row ) {
				$row      = Val::arr( $row );
				$provider = preg_replace( '/[^A-Za-z0-9_-]/', '', Val::str( $row['provider'] ?? '' ) );
				$form     = Val::str( $row['form'] ?? '' );
				if ( '' !== $provider && ( '' !== $form || 'email' === $provider ) ) {
					$meta[ 'clicksyncr_map_' . $provider ] = $form;
				}
			}
		}

		return $meta;
	}

	/**
	 * @param array<array-key,mixed> $own
	 */
	public function save( int $form_id, array $own ): void {
		$feed = self::first_feed( $form_id );
		if ( array() === $feed || ! class_exists( GravityFeed::class ) ) {
			return;
		}
		GravityFeed::get_instance()->update_feed_meta( Val::int( $feed['id'] ?? 0 ), self::apply( Val::arr( $feed['meta'] ?? null ), $own ) );
	}

	/**
	 * @return array<string,array{label:string,kind:string}>
	 */
	public function fields( int $form_id ): array {
		$out = array();
		if ( $form_id <= 0 || ! class_exists( '\\GFAPI' ) ) {
			return $out;
		}
		$form = \GFAPI::get_form( $form_id );
		foreach ( Val::arr( is_array( $form ) ? ( $form['fields'] ?? null ) : null ) as $field ) {
			if ( ! is_object( $field ) ) {
				continue;
			}
			$type  = Val::str( $field->type ?? '' );
			$id    = Val::str( $field->id ?? '' );
			$label = Val::str_or( Val::str( $field->label ?? '' ), $id );
			if ( '' === $id ) {
				continue;
			}
			if ( in_array( $type, array( 'checkbox', 'consent' ), true ) ) {
				foreach ( Val::arr( $field->inputs ?? null ) as $index => $input ) {
					$input    = Val::arr( $input );
					$input_id = Val::str( $input['id'] ?? '' );
					if ( '' === $input_id || ( 'consent' === $type && substr_compare( $input_id, '.1', -strlen( '.1' ) ) !== 0 ) ) {
						continue;
					}
					$out[ $input_id ] = array(
						'label' => $label . ' - ' . Val::str_or( Val::str( $input['label'] ?? '' ), $input_id ),
						'kind'  => $type,
					);
					$choices = 'consent' === $type
						? array(
							array(
								'value' => '1',
								'label' => Val::str_or( Val::str( $input['label'] ?? '' ), $label ),
							),
						)
						: array( Val::arr( $field->choices ?? null )[ $index ] ?? array() );
					$options = \ClickSyncr\MailerLite\Core\BuilderPanel::choices( $choices );
					if ( array() !== $options ) {
						$out[ $input_id ]['options'] = $options;
					}
				}
				continue;
			}
			$out[ $id ] = array(
				'label' => $label . ( '' !== $type ? ' - ' . $type : '' ),
				'kind'  => $type,
			);
			$options = \ClickSyncr\MailerLite\Core\BuilderPanel::choices( $field->choices ?? null );
			if ( array() !== $options ) {
				$out[ $id ]['options'] = $options;
			}
		}

		return $out + Context::fields();
	}

	public function key( int $form_id ): string {
		return Credentials::resolve( $this->own_key( $form_id ) );
	}

	public function own_key( int $form_id ): string {
		return Credentials::stored( Builder::Gravity, $form_id );
	}

	/**
	 * @return list<int>
	 */
	public function configured_forms(): array {
		$out   = array();
		$feeds = class_exists( '\\GFAPI' ) ? \GFAPI::get_feeds( null, null, GravityFeed::SLUG, null ) : array();
		foreach ( is_array( $feeds ) ? $feeds : array() as $feed ) {
			$form_id = Val::int( Val::arr( $feed )['form_id'] ?? 0 );
			if ( $form_id > 0 ) {
				$out[] = $form_id;
			}
		}

		return array_values( array_unique( $out ) );
	}

	public function store_key( int $form_id, string $key ): bool {
		if ( ! \ClickSyncr\MailerLite\Core\Access::credentials() ) {
			return false;
		}

		return Credentials::store_form( Builder::Gravity, $form_id, $key );
	}

	/**
	 * @return array<array-key,mixed>
	 */
	private static function first_feed( int $form_id ): array {
		if ( $form_id <= 0 || ! class_exists( '\\GFAPI' ) ) {
			return array();
		}
		$feeds = \GFAPI::get_feeds( null, $form_id, GravityFeed::SLUG );
		if ( ! is_array( $feeds ) ) {
			return array();
		}
		foreach ( $feeds as $feed ) {
			if ( is_array( $feed ) ) {
				return $feed;
			}
		}

		return array();
	}
}
