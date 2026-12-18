<?php
/**
 * @package   clicksyncr-for-mailerlite
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

use ClickSyncr\MailerLite\Admin\PanelHeader;
use ClickSyncr\MailerLite\Admin\PanelRows;
use ClickSyncr\MailerLite\Builders\Forminator;
use ClickSyncr\MailerLite\Core\Catalog;
use ClickSyncr\MailerLite\Core\Credentials;
use ClickSyncr\MailerLite\Core\Edition;
use ClickSyncr\MailerLite\Core\Panel;
use ClickSyncr\MailerLite\Core\Provider;
use ClickSyncr\MailerLite\Core\Val;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Forminator_Integration_Form_Settings' ) ) {
	return;
}


final class Forminator_Clicksyncrml_Form_Settings extends Forminator_Integration_Form_Settings {

	/** @return array<array-key,mixed> */
	public function module_settings_wizards() {
		$this->addon_settings = $this->get_settings_values();

		return array(
			array(
				'callback'     => array( $this, 'setup' ),
				'is_completed' => array( $this, 'is_setup' ),
			),
		);
	}

	/** @return bool */
	public function is_setup() {
		$this->addon_settings = $this->get_settings_values();

		return '' !== Val::str( Forminator::values_from( Val::arr( $this->addon_settings ) )['group_id'] ) && '' !== Val::str( $this->addon_settings['email_field'] ?? '' );
	}

	/**
	 * @param array<array-key,mixed> $values
	 * @return list<array<array-key,mixed>>
	 */
	public static function describe( int $form_id, array $values ): array {
		$adapter = new Forminator();
		$key     = $adapter->key( $form_id );

		$values['api_key'] = $key;
		$sections = Panel::describe(
			'' !== $key ? Catalog::group_options( $key ) : array(),
			$adapter->fields( $form_id ),
			$values,
			$form_id,
			'forminator',
			$adapter->consent_kinds(),
			Panel::rule_targets_for( $key )
		);

		return $sections;
	}

	/**
	 * @param list<array<array-key,mixed>> $sections
	 * @return array<string,string>
	 */
	private static function destinations( array $sections ): array {
		foreach ( $sections as $section ) {
			foreach ( Val::arr( $section['rows'] ?? null ) as $row ) {
				if ( 'destination' === Val::str( Val::arr( $row )['id'] ?? '' ) ) {
					return Val::str_map( Val::arr( $row )['options'] ?? null );
				}
			}
		}

		return array();
	}

	/**
	 * @param mixed $submitted_data
	 * @return array<array-key,mixed>
	 */
	public function setup( $submitted_data ) {
		$submitted = Val::arr( $submitted_data );
		$form_id   = Val::int( $this->module_id );
		$posted    = Val::arr( $submitted['syncr'] ?? null );
		$key       = ( new Forminator() )->key( $form_id );
		$error     = '';

		if ( array() !== $posted ) {
			\ClickSyncr\MailerLite\Core\Access::require_form( 'forminator', $form_id );
			$this->addon_settings = $this->get_settings_values();
			$sections             = self::describe( $form_id, Forminator::values_from( $this->addon_settings ) );
			$groups               = self::destinations( $sections );
			$split                = Panel::split( $sections, $posted );
			$own                  = $split['own'];
			$group                = Val::str( $own['group_id'] ?? '' );
			$email                = '';
			foreach ( Val::arr( $own['field_map'] ?? null ) as $row ) {
				$row = Val::arr( $row );
				if ( 'email' === Val::str( $row['provider'] ?? '' ) ) {
					$email = Val::str( $row['form'] ?? '' );
				}
			}
			if ( '' === $group || ! isset( $groups[ $group ] ) ) {
				/* translators: %s: destination noun */
				$error = esc_html( sprintf( __( 'Please choose a %s.', 'clicksyncr-for-mailerlite' ), Provider::destination() ) );
			} elseif ( '' === $email ) {
				$error = esc_html__( 'Map the email address to a form field.', 'clicksyncr-for-mailerlite' );
			} else {
				$this->addon_settings = Forminator::apply( $this->addon_settings, $own, $groups );
				$this->save_module_settings_values();

				do_action( 'clicksyncr_ml_pro_panel_save', $form_id, 'forminator', $split['pro'], $own );

				return array(
					'html'         => '',
					'redirect'     => false,
					'is_close'     => true,
					'notification' => array(
						'type' => 'success',
						'text' => '<strong>' . esc_html( __( 'ClickSyncr for MailerLite', 'clicksyncr-for-mailerlite' ) ) . '</strong> ' . esc_html__( 'is connected to this form.', 'clicksyncr-for-mailerlite' ),
					),
					'size'         => 'large',
				);
			}
		}

		$values                 = Forminator::values_from( $this->get_settings_values() );
		$fields                 = ( new Forminator() )->fields( $form_id );
		PanelRows::$name_prefix = 'syncr';
		$sections               = self::describe( $form_id, $values );

		ob_start();
		echo '<div class="forminator-integration-popup__header"><h3 class="sui-box-title sui-lg">'
			/* translators: %s: provider name */
			. esc_html( sprintf( __( 'Send this form to %s', 'clicksyncr-for-mailerlite' ), Provider::label() ) ) . '</h3></div>';
		echo '<form enctype="multipart/form-data">';
		if ( '' !== $error ) {
			echo '<div class="sui-notice sui-notice-error"><div class="sui-notice-content"><div class="sui-notice-message"><p>' . esc_html( $error ) . '</p></div></div></div>';
		}
		PanelRows::$name_prefix = 'syncr';
		printf(
			'<div id="%1$s" class="syncr-panel syncr-panel--forminator"><div id="%1$s-panel" data-syncr-form="%2$d" data-syncr-builder="forminator" data-syncr-kinds="%3$s">',
			esc_attr( Provider::PANEL_ID ),
			(int) $form_id,
			esc_attr(
				(string) wp_json_encode(
					array(
						'email'    => array( 'email' ),
						'number'   => array( 'number', 'currency', 'calculation', 'slider' ),
						'date'     => array( 'date' ),
						'not_text' => array( 'checkbox', 'gdprcheckbox', 'consent', 'upload', 'signature', 'html', 'section' ),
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
		echo '</div></div></form>';
		$html = (string) ob_get_clean();

		return array(
			'html'       => $html,
			'redirect'   => false,
			'buttons'    => array(
				'save' => array(
					'markup' => '<div class="sui-actions-right">'
						. Forminator_Integration::get_button_markup( esc_html__( 'Save', 'clicksyncr-for-mailerlite' ), 'forminator-addon-connect' )
						. '</div>',
				),
			),
			'has_errors' => '' !== $error,
			'size'       => 'large',
		);
	}
}
