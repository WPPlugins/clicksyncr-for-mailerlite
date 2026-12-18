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
use ClickSyncr\MailerLite\Core\Builder;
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

if ( ! class_exists( 'FrmFormAction' ) ) {
	return;
}


final class FormidableAction extends \FrmFormAction {

	public function __construct() {
		parent::__construct(
			Formidable::SLUG,
			__( 'ClickSyncr for MailerLite', 'clicksyncr-for-mailerlite' ),
			array(
				'classes'  => 'frmfont frm_email_solid_icon',
				'active'   => true,
				'event'    => array( 'create' ),
				'limit'    => 99,
				'priority' => 40,
				'color'    => '#2563eb',
			)
		);

		add_filter( 'frm_before_save_' . Formidable::SLUG . '_action', array( $this, 'save' ), 10, 4 );
	}

	/**
	 * @return array<array-key,mixed>
	 */
	public function get_defaults(): array {
		return array(
			'api_key'           => '',
			'group_id'          => '',
			'email_field'       => '',
			'consent_field'     => '',
			'status_preference' => StatusPreference::FALLBACK,
			'event'             => array( 'create' ),
		);
	}

	private function name_prefix(): string {
		return Val::str( preg_replace( '/\[__syncr__\]$/', '', Val::str( $this->get_field_name( '__syncr__' ) ) ) );
	}

	/**
	 * @param array<array-key,mixed> $values
	 * @return list<array<array-key,mixed>>
	 */
	public static function describe( int $form_id, array $values ): array {
		$adapter = new Formidable();
		$key     = Credentials::resolve( Val::str( $values['api_key'] ?? '' ) );

		return Panel::describe(
			'' !== $key ? Catalog::group_options( $key ) : array(),
			$adapter->fields( $form_id ),
			$values,
			$form_id,
			'formidable',
			$adapter->consent_kinds(),
			Panel::rule_targets_for( $key )
		);
	}

	/**
	 * @param mixed $form_action
	 * @param mixed $args
	 */
	public function form( $form_action, $args = array() ): string {
		unset( $args );
		$vars     = is_object( $form_action ) ? get_object_vars( $form_action ) : Val::arr( $form_action );
		$settings = Val::arr( $vars['post_content'] ?? null );
		$form_id  = Val::int( get_object_vars( $this )['form_id'] ?? 0 );
		$form_id  = 0 !== $form_id ? $form_id : Val::int( $vars['menu_order'] ?? 0 );
		$values   = Formidable::values_from( $settings );
		$key      = Credentials::resolve( Val::str( $values['api_key'] ?? '' ) );
		$values['api_key'] = $key;
		$fields   = ( new Formidable() )->fields( $form_id );

		PanelRows::$name_prefix = $this->name_prefix();
		$sections               = self::describe( $form_id, $values );

		printf(
			'<div id="%1$s" class="syncr-panel syncr-panel--formidable"><div id="%1$s-panel" data-syncr-form="%2$d" data-syncr-builder="formidable" data-syncr-kinds="%3$s">',
			esc_attr( Provider::PANEL_ID ),
			(int) $form_id,
			esc_attr(
				(string) wp_json_encode(
					array(
						'email'    => array( 'email' ),
						'number'   => array( 'number' ),
						'date'     => array( 'date' ),
						'not_text' => array( 'checkbox', 'file', 'divider', 'html', 'break', 'captcha' ),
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
		echo '</div></div>';

		return '';
	}

	/**
	 * @param array<array-key,mixed> $content
	 * @return array<array-key,mixed>
	 */
	private static function adopt_parked_key( array $content, string $old_key, int $form_id ): array {
		if ( $form_id <= 0 || ! \ClickSyncr\MailerLite\Core\Access::credentials() ) {
			return $content;
		}
		$parked = Credentials::stored( Builder::Formidable, $form_id );
		if ( '' === $parked ) {
			return $content;
		}
		if ( '' === $old_key && '' === Val::str( $content['api_key'] ?? '' ) ) {
			$content['api_key'] = $parked;
		}
		Credentials::store_form( Builder::Formidable, $form_id, '' );

		return $content;
	}

	/**
	 * @param mixed $post_content
	 * @param mixed $instance
	 * @param mixed $new_instance
	 * @param mixed $old_instance
	 * @return array<array-key,mixed>
	 */
	public function save( $post_content, $instance = null, $new_instance = null, $old_instance = null ): array {
		unset( $new_instance );
		$inst_vars = is_object( $instance ) ? get_object_vars( $instance ) : Val::arr( $instance );
		$form_id = Val::int( $inst_vars['menu_order'] ?? Val::int( get_object_vars( $this )['form_id'] ?? 0 ) );
		\ClickSyncr\MailerLite\Core\Access::require_form( 'formidable', $form_id );
		$content  = Val::arr( $post_content );
		$old_vars = is_object( $old_instance ) ? get_object_vars( $old_instance ) : Val::arr( $old_instance );
		$old_key  = Val::str( Val::arr( $old_vars['post_content'] ?? null )['api_key'] ?? '' );
		$typed    = Val::str( $content['api_key'] ?? '' );
		$client   = Provider::CLIENT;

		if ( ! \ClickSyncr\MailerLite\Core\Access::credentials() ) {
			$content['api_key'] = $old_key;
		} elseif ( '' === $typed ) {
			$content['api_key'] = '';
		} elseif ( strpos( $typed, '•' ) !== false || strpos( $typed, '*' ) !== false ) {
			$content['api_key'] = $old_key;
		} elseif ( ! class_exists( $client ) || empty( ( new $client( $typed ) )->test()['success'] ) ) {
			$content['api_key'] = $old_key;
		}

		$content   = self::adopt_parked_key( $content, $old_key, $form_id );
		$sections  = self::describe( $form_id, Formidable::values_from( $content ) );
		$split     = Panel::split( $sections, $content );
		$content   = Formidable::apply( $content, $split['own'] );
		foreach ( array_keys( $content ) as $setting ) {
			if ( strncmp( (string) $setting, 'pro:', strlen( 'pro:' ) ) === 0 ) {
				unset( $content[ $setting ] );
			}
		}

		do_action( 'clicksyncr_ml_pro_panel_save', $form_id, 'formidable', $split['pro'], $split['own'] );

		return $content;
	}
}
