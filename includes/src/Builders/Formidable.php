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


final class Formidable implements Adapter {

	public const SLUG = 'clicksyncr_ml';

	public function builder(): string {
		return Builder::Formidable;
	}

	public function register(): void {
		add_filter( 'frm_lite_form_actions', array( $this, 'allow' ) );
		add_filter( 'frm_registered_form_actions', array( $this, 'register_action' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_init', array( $this, 'guard_export' ) );
	}

	public function guard_export(): void {
		$legacy = 'formidable-import' === Val::get( 'page' )
			&& 'export_xml' === Val::str_or( Val::get( 'frm_action' ), Val::get( 'action' ) );
		if ( current_user_can( 'manage_options' ) || ( 'frm_export_xml' !== Val::post( 'action' ) && ! $legacy ) ) {
			return;
		}
		$nonce = Val::post( 'export-xml' );
		if ( ! wp_verify_nonce( $nonce, 'export-xml-nonce' ) || 'xml' !== Val::str_or( Val::post( 'format' ), 'xml' ) ) {
			return;
		}
		$ids     = Val::post_ids( 'frm_export_forms' );
		$actions = get_posts(
			array(
				'post_type'   => 'frm_form_actions',
				'post_status' => 'any',
				'numberposts' => -1,
			)
		);
		foreach ( $actions as $post ) {
			if ( self::SLUG !== $post->post_excerpt || ( $ids && ! in_array( (int) $post->menu_order, $ids, true ) ) ) {
				continue;
			}
			$content = Val::arr( maybe_unserialize( $post->post_content ) );
			if ( '' !== Val::str( $content['api_key'] ?? '' ) ) {
				wp_die( esc_html__( 'Only site administrators can export a form with a saved connection key.', 'clicksyncr-for-mailerlite' ), '', array( 'response' => 403 ) );
			}
		}
	}

	public function hook(): string {
		return 'toplevel_page_formidable';
	}

	/**
	 * @return list<string>
	 */
	public function consent_kinds(): array {
		return array( 'checkbox', 'radio', 'select' );
	}

	/**
	 * @return array<mixed>
	 * @param mixed $slugs
	 */
	public function allow( $slugs ): array {
		$slugs   = Val::arr( $slugs );
		$slugs[] = self::SLUG;

		return $slugs;
	}

	/**
	 * @return array<mixed>
	 * @param mixed $actions
	 */
	public function register_action( $actions ): array {
		$actions               = Val::arr( $actions );
		$actions[ self::SLUG ] = FormidableAction::class;

		return $actions;
	}

	/**
	 * @return array<array-key,mixed>
	 */
	public function values( int $form_id ): array {
		$action = self::first_action( $form_id );

		return self::values_from( null !== $action ? Val::arr( get_object_vars( $action )['post_content'] ?? null ) : array() );
	}

	/**
	 * @param array<array-key,mixed> $content
	 * @return array<array-key,mixed>
	 */
	public static function values_from( array $content ): array {
		$map   = array();
		$email = Val::str( $content['email_field'] ?? '' );
		if ( '' !== $email || ( array_key_exists( 'email_field', $content ) && '' !== Val::str( $content['group_id'] ?? '' ) ) ) {
			$map[] = array(
				'provider' => 'email',
				'form'     => $email,
			);
		}
		foreach ( $content as $setting => $value ) {
			$setting = (string) $setting;
			if ( strncmp( $setting, 'map_', strlen( 'map_' ) ) === 0 && '' !== Val::str( $value ) ) {
				$map[] = array(
					'provider' => (string) substr( $setting, 4 ),
					'form'     => Val::str( $value ),
				);
			}
		}

		return array(
			'api_key'           => Val::str( $content['api_key'] ?? '' ),
			'group_id'          => Val::str( $content['group_id'] ?? '' ),
			'field_map'         => $map,
			'consent_field'     => Val::str( $content['consent_field'] ?? '' ),
			'status_preference' => StatusPreference::from_setting( $content['status_preference'] ?? '' ),
		);
	}

	/**
	 * @param array<array-key,mixed> $content
	 * @param array<array-key,mixed> $own
	 * @return array<array-key,mixed>
	 */
	public static function apply( array $content, array $own ): array {
		if ( \ClickSyncr\MailerLite\Core\Access::credentials() && array_key_exists( 'api_key', $own ) && '' === Val::str( $own['api_key'] ) ) {
			$content['api_key'] = '';
		}
		if ( array_key_exists( 'group_id', $own ) ) {
			$content['group_id'] = Val::str( $own['group_id'] );
		}
		if ( array_key_exists( 'consent_field', $own ) ) {
			$content['consent_field'] = Val::str( $own['consent_field'] );
		}
		if ( array_key_exists( 'status_preference', $own ) ) {
			$content['status_preference'] = StatusPreference::from_setting( $own['status_preference'] );
		}
		if ( array_key_exists( 'field_map', $own ) ) {
			foreach ( array_keys( $content ) as $setting ) {
				if ( strncmp( (string) $setting, 'map_', strlen( 'map_' ) ) === 0 ) {
					unset( $content[ $setting ] );
				}
			}
			unset( $content['email_field'] );
			foreach ( Val::arr( $own['field_map'] ) as $row ) {
				$row      = Val::arr( $row );
				$provider = preg_replace( '/[^A-Za-z0-9_-]/', '', Val::str( $row['provider'] ?? '' ) );
				$form     = Val::str( $row['form'] ?? '' );
				if ( '' === $provider || ( '' === $form && 'email' !== $provider ) ) {
					continue;
				}
				if ( 'email' === $provider ) {
					$content['email_field'] = $form;
				} else {
					$content[ 'map_' . $provider ] = $form;
				}
			}
		}
		unset( $content['field_map'] );

		return $content;
	}

	/**
	 * @param array<array-key,mixed> $own
	 */
	public function save( int $form_id, array $own ): void {
		$action = self::first_action( $form_id );
		if ( null === $action ) {
			return;
		}
		$vars = get_object_vars( $action );
		self::write( Val::int( $vars['ID'] ?? 0 ), self::apply( Val::arr( $vars['post_content'] ?? null ), $own ) );
	}

	/**
	 * @param array<array-key,mixed> $content
	 * @return array<array-key,mixed>|null
	 */
	private static function write( int $action_id, array $content ): ?array {
		if ( $action_id <= 0 ) {
			return null;
		}
		$result = wp_update_post(
			wp_slash(
				array(
					'ID'           => $action_id,
					'post_content' => (string) wp_json_encode( $content ),
				)
			),
			true
		);
		if ( $result !== $action_id ) {
			return null;
		}
		clean_post_cache( $action_id );
		if ( class_exists( '\\FrmFormAction' ) ) {
			\FrmFormAction::clear_cache();
		}
		$post   = get_post( $action_id );
		$stored = is_object( $post ) ? json_decode( Val::str( get_object_vars( $post )['post_content'] ?? '' ), true ) : null;

		return is_array( $stored ) ? $stored : null;
	}

	/**
	 * @return array<string,array{label:string,kind:string}>
	 */
	public function fields( int $form_id ): array {
		$out = array();
		if ( $form_id <= 0 || ! class_exists( '\\FrmField' ) ) {
			return $out;
		}
		foreach ( Val::arr( \FrmField::get_all_for_form( $form_id ) ) as $field ) {
			$row  = is_object( $field ) ? get_object_vars( $field ) : Val::arr( $field );
			$id   = Val::str( $row['id'] ?? '' );
			$type = Val::str( $row['type'] ?? '' );
			if ( '' === $id || in_array( $type, array( 'submit', 'html', 'divider', 'break', 'captcha', 'end_divider', 'summary' ), true ) ) {
				continue;
			}
			$label      = Val::str_or( Val::str( $row['name'] ?? '' ), $id );
			$out[ $id ] = array(
				'label' => $label . ( '' !== $type ? ' - ' . $type : '' ),
				'kind'  => $type,
			);
			if ( in_array( $type, array( 'select', 'checkbox', 'radio' ), true ) ) {

				$options = array();
				foreach ( Val::arr( $row['options'] ?? null ) as $choice ) {
					if ( is_array( $choice ) ) {
						$text      = Val::str( $choice['label'] ?? '' );
						$options[] = array(
							'value' => Val::str_or( Val::str( $choice['value'] ?? '' ), $text ),
							'label' => $text,
						);
					} else {
						$text      = Val::str( $choice );
						$options[] = array(
							'value' => $text,
							'label' => $text,
						);
					}
				}
				$out[ $id ]['options'] = array_values( array_filter( $options, static fn ( array $o ): bool => '' !== $o['label'] ) );
			}
		}

		return $out + Context::fields();
	}

	public function key( int $form_id ): string {
		return Credentials::resolve( $this->own_key( $form_id ) );
	}

	public function own_key( int $form_id ): string {
		$action = self::first_action( $form_id );
		$own    = null === $action ? '' : trim( Val::str( Val::arr( get_object_vars( $action )['post_content'] ?? null )['api_key'] ?? '' ) );

		return '' !== $own ? $own : Credentials::stored( Builder::Formidable, $form_id );
	}

	/**
	 * @return list<int>
	 */
	public function configured_forms(): array {
		$out   = array();
		$posts = get_posts(
			array(
				'post_type'        => 'frm_form_actions',
				'post_status'      => 'any',
				'numberposts'      => -1,
				'post_excerpt'     => self::SLUG,
				'suppress_filters' => false,
			)
		);
		foreach ( $posts as $post ) {
			if ( $post instanceof \WP_Post && self::SLUG === $post->post_excerpt && $post->menu_order > 0 ) {
				$out[] = (int) $post->menu_order;
			}
		}

		return array_values( array_unique( $out ) );
	}

	public function store_key( int $form_id, string $key ): bool {
		if ( ! \ClickSyncr\MailerLite\Core\Access::credentials() ) {
			return false;
		}
		$action = self::first_action( $form_id );
		if ( null === $action ) {
			return Credentials::store_form( Builder::Formidable, $form_id, $key );
		}
		$vars               = get_object_vars( $action );
		$content            = Val::arr( $vars['post_content'] ?? null );
		$content['api_key'] = sanitize_text_field( $key );
		$stored             = self::write( Val::int( $vars['ID'] ?? 0 ), $content );

		return null !== $stored && Val::str( $stored['api_key'] ?? '' ) === $content['api_key'];
	}

	public static function first_action( int $form_id ): ?object {
		if ( $form_id <= 0 || ! class_exists( '\\FrmFormAction' ) ) {
			return null;
		}
		foreach ( Val::arr( \FrmFormAction::get_action_for_form( $form_id, self::SLUG ) ) as $action ) {
			if ( is_object( $action ) ) {
				return $action;
			}
		}

		return null;
	}

	public function enqueue( string $hook_suffix ): void {
		unset( $hook_suffix );
		if ( 'formidable' !== Val::get( 'page' ) || 'settings' !== Val::get( 'frm_action' ) ) {
			return;
		}
		if ( ! \ClickSyncr\MailerLite\Core\Access::form( 'formidable', Val::get_int( 'id' ) ) ) {
			return;
		}
		if ( function_exists( 'wp_enqueue_media' ) && ! function_exists( 'wp_print_media_templates' ) ) {
			require_once ABSPATH . WPINC . '/media-template.php';
		}
		Assets::panel( 'formidable' );
	}
}
