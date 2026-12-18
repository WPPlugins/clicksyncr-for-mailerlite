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
use ClickSyncr\MailerLite\Core\Advanced;
use ClickSyncr\MailerLite\Core\Assets;
use ClickSyncr\MailerLite\Core\Builder;
use ClickSyncr\MailerLite\Core\Context;
use ClickSyncr\MailerLite\Core\Catalog;
use ClickSyncr\MailerLite\Core\Credentials;
use ClickSyncr\MailerLite\Core\Edition;
use ClickSyncr\MailerLite\Core\Panel;
use ClickSyncr\MailerLite\Core\Provider;
use ClickSyncr\MailerLite\Core\Settings;
use ClickSyncr\MailerLite\Core\StatusPreference;
use ClickSyncr\MailerLite\Core\Val;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


final class CF7 implements Adapter {

	private const NONCE_ACTION = 'syncr_ml_save_panel';
	private const NONCE_FIELD  = 'syncr_ml_nonce';
	private const POST_KEY     = 'syncr_ml';

	public function builder(): string {
		return Builder::CF7;
	}

	public function register(): void {
		add_filter( 'wpcf7_editor_panels', array( $this, 'add_panel' ) );
		add_action( 'wpcf7_save_contact_form', array( $this, 'save_panel' ) );
		add_action( 'wpcf7_admin_load', array( $this, 'guard_save' ), 1, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wpcf7_admin_misc_pub_section', array( $this, 'status_box' ) );
	}

	public function hook(): string {
		foreach ( array( '', 'wpcf7-dashboard' ) as $parent ) {
			$hook = (string) get_plugin_page_hook( 'wpcf7', $parent );
			if ( '' !== $hook ) {
				return $hook;
			}
		}

		return '';
	}

	/**
	 * @return list<string>
	 */
	public function consent_kinds(): array {
		return array( 'acceptance', 'checkbox', 'radio' );
	}

	public function store_key( int $form_id, string $key ): bool {
		if ( ! \ClickSyncr\MailerLite\Core\Access::credentials() ) {
			return false;
		}
		return Settings::store_api_key( $form_id, $key );
	}

	/**
	 * @param array<mixed> $panels
	 * @return array<mixed>
	 */
	public function add_panel( array $panels ): array {
		$panels[ Provider::PANEL_ID ] = array(
			'title'    => __( 'ClickSyncr for MailerLite', 'clicksyncr-for-mailerlite' ),
			'callback' => array( $this, 'render' ),
		);

		return $panels;
	}

	/**
	 * @param \WPCF7_ContactForm $contact_form
	 */
	public function render( $contact_form ): void {
		$form_id = (int) $contact_form->id();
		if ( $form_id > 0 && ! \ClickSyncr\MailerLite\Core\Access::form( 'cf7', $form_id ) ) {
			return;
		}
		$values       = $this->values( $form_id );
		$key          = $this->key( $form_id );
		$destinations = '' !== $key ? Catalog::group_options( $key ) : array();
		$fields       = $this->fields( $form_id );
		$render_values = array_replace( $values, array( 'api_key' => $key ) );
		$sections     = Panel::describe( $destinations, $fields, $render_values, $form_id, 'cf7', $this->consent_kinds(), Panel::rule_targets_for( $key ) );

		printf(
			'<div id="%s-panel" class="syncr-panel" data-syncr-form="%d" data-syncr-builder="cf7" data-syncr-kinds="%s">',
			esc_attr( Provider::PANEL_ID ),
			(int) $form_id,
			esc_attr(
				(string) wp_json_encode(
					array(
						'email'    => array( 'email' ),
						'number'   => array( 'number', 'range' ),
						'date'     => array( 'date' ),
						'not_text' => array( 'checkbox', 'acceptance', 'file' ),
					)
				)
			)
		);
		PanelHeader::output( $key, Val::str( $values['group_id'] ?? '' ) );
		if ( \ClickSyncr\MailerLite\Core\Access::credentials() && '' === Val::str( $values['api_key'] ?? '' ) && '' !== $key ) {
			echo '<p class="syncr-shared-connection">' . esc_html__( 'Using the saved site connection. Enter a different API key only to connect this form to another account.', 'clicksyncr-for-mailerlite' ) . '</p>';
		}
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );

		echo '<select id="' . esc_attr( Provider::PANEL_ID ) . '-field-options" hidden style="display:none" aria-hidden="true" tabindex="-1">';
		$first = true;
		foreach ( $fields as $field_id => $field ) {

			printf( '<option value="%s" data-kind="%s"%s%s>%s</option>', esc_attr( (string) $field_id ), esc_attr( $field['kind'] ), $first ? ' selected' : '', isset( $field['options'] ) && is_array( $field['options'] ) ? ' data-options="' . esc_attr( (string) wp_json_encode( array_values( $field['options'] ) ) ) . '"' : '', esc_html( $field['label'] ) );
			$first = false;
		}
		echo '</select>';

		PanelRows::render( $sections, Edition::pro_active() );
		echo '</div>';
	}

	/**
	 * @param mixed $post_id
	 */
	public function status_box( $post_id ): void {
		$form_id = Val::int( $post_id );
		if ( $form_id <= 0 || ! \ClickSyncr\MailerLite\Core\Access::form( 'cf7', $form_id ) || '' === Val::str( $this->values( $form_id )['group_id'] ?? '' ) ) {
			return;
		}
		echo Advanced::status_box( $form_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
	}

	public function values( int $form_id ): array {
		$stored = Settings::get_all( $form_id );
		$map    = array();
		foreach ( Val::arr( $stored['field_map'] ?? null ) as $row ) {
			$row      = Val::arr( $row );
			$provider = Val::str( $row['ml_field'] ?? '' );
			$form     = Val::str( $row['cf7_field'] ?? '' );
			if ( '' !== $provider ) {
				$map[] = array(
					'provider' => $provider,
					'form'     => $form,
				);
			}
		}

		return array(
			'api_key'           => Val::str( $stored['api_key'] ?? '' ),
			'group_id'          => Val::str( $stored['group_id'] ?? '' ),
			'field_map'         => $map,
			'consent_field'     => Val::str( $stored['consent_field'] ?? '' ),
			'status_preference' => StatusPreference::from_setting( $stored['status_preference'] ?? '' ),
		);
	}

	/**
	 * @param array<array-key,mixed> $own
	 */
	public function save( int $form_id, array $own ): void {
		if ( \ClickSyncr\MailerLite\Core\Access::credentials() && array_key_exists( 'api_key', $own ) ) {
			$key = Val::str( $own['api_key'] );

			if ( false === strpos( $key, '•' ) && false === strpos( $key, '*' ) ) {
				$client = Provider::CLIENT;
				if ( '' === $key || Settings::get( $form_id, 'api_key', '' ) === $key || ( class_exists( $client ) && ! empty( ( new $client( $key ) )->test()['success'] ) ) ) {
					Settings::update( $form_id, 'api_key', $key );
				}
			}
		}
		if ( array_key_exists( 'group_id', $own ) ) {
			Settings::update( $form_id, 'group_id', Val::str( $own['group_id'] ) );
		}
		if ( array_key_exists( 'consent_field', $own ) ) {
			Settings::update( $form_id, 'consent_field', Val::str( $own['consent_field'] ) );
		}
		if ( array_key_exists( 'status_preference', $own ) ) {
			Settings::update( $form_id, 'status_preference', StatusPreference::from_setting( $own['status_preference'] ) );
		}
		if ( array_key_exists( 'field_map', $own ) ) {
			$stored = array();
			foreach ( Val::arr( $own['field_map'] ) as $row ) {
				$row      = Val::arr( $row );
				$provider = Val::str( $row['provider'] ?? '' );
				$form     = Val::str( $row['form'] ?? '' );
				if ( '' !== $provider && ( '' !== $form || 'email' === $provider ) ) {
					$stored[] = array(
						'ml_field' => $provider,
						'cf7_field' => $form,
					);
				}
			}
			Settings::update( $form_id, 'field_map', $stored );
		}
	}

	/**
	 * @return array<string,array{label:string,kind:string}>
	 */
	public function fields( int $form_id ): array {
		if ( ! class_exists( '\\WPCF7_ContactForm' ) ) {
			return array();
		}
		$form = \WPCF7_ContactForm::get_instance( $form_id );
		if ( ! $form ) {
			return array();
		}
		$fields = array();
		foreach ( $form->scan_form_tags() as $tag ) {
			if ( ! $tag instanceof \WPCF7_FormTag ) {
				continue;
			}
			$name     = Val::str( $tag->name );
			$basetype = Val::str( $tag->basetype );
			if ( '' === $name || in_array( $basetype, array( 'submit', 'hidden', 'recaptcha' ), true ) ) {
				continue;
			}
			$fields[ $name ] = array(
				'label' => '[' . $name . ']' . ( '' !== $basetype ? ' - ' . $basetype : '' ),
				'kind'  => $basetype,
			);
			if ( in_array( $basetype, array( 'select', 'checkbox', 'radio' ), true ) ) {

				$options = array();
				foreach ( Val::str_list( $tag->values ?? null ) as $raw ) {
					$parts     = explode( '|', $raw, 2 );
					$options[] = array(
						'value' => trim( $parts[1] ?? $parts[0] ),
						'label' => trim( $parts[0] ),
					);
				}
				$fields[ $name ]['options'] = $options;
			}
		}

		return $fields + Context::fields();
	}

	public function key( int $form_id ): string {
		return Credentials::resolve( $this->own_key( $form_id ) );
	}

	public function own_key( int $form_id ): string {
		return trim( Val::str( Settings::get( $form_id, 'api_key', '' ) ) );
	}

	/**
	 * @return list<int>
	 */
	public function configured_forms(): array {
		$out   = array();
		$posts = get_posts(
			array(
				'post_type'   => 'wpcf7_contact_form',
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

	public function guard_save( string $page, string $action ): void {
		if ( 'wpcf7' !== $page || 'save' !== $action || ! isset( $_POST[ self::POST_KEY ] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( Val::post( self::NONCE_FIELD ), self::NONCE_ACTION ) ) {
			wp_die( esc_html__( 'The security check failed. Reload the form and try again.', 'clicksyncr-for-mailerlite' ), '', array( 'response' => 403 ) );
		}
		$form_id = (int) Val::post( 'post_ID' );
		if ( $form_id > 0 ) {
			\ClickSyncr\MailerLite\Core\Access::require_form( 'cf7', $form_id );
		} elseif ( ! current_user_can( 'wpcf7_edit_contact_form', $form_id ) ) {
			wp_die( esc_html__( 'You are not allowed to edit this form.', 'clicksyncr-for-mailerlite' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * @param \WPCF7_ContactForm $contact_form
	 */
	public function save_panel( $contact_form ): void {
		if ( ! wp_verify_nonce( Val::post( self::NONCE_FIELD ), self::NONCE_ACTION ) ) {
			return;
		}
		$form_id = (int) $contact_form->id();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by clean() below.
		$posted = isset( $_POST[ self::POST_KEY ] ) ? self::clean( wp_unslash( $_POST[ self::POST_KEY ] ) ) : array();
		if ( array() === $posted ) {
			return;
		}
		if ( $form_id <= 0 ) {
			add_action( 'wpcf7_after_save', array( $this, 'save_panel' ) );
			return;
		}
		\ClickSyncr\MailerLite\Core\Access::require_form( 'cf7', $form_id );
		$split = Panel::split( Panel::describe( array(), array(), $this->values( $form_id ), $form_id, 'cf7', $this->consent_kinds() ), $posted );
		$this->save( $form_id, $split['own'] );

		do_action( 'clicksyncr_ml_pro_panel_save', $form_id, 'cf7', $split['pro'], $split['own'] );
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

	public function enqueue( string $hook_suffix ): void {
		if ( $this->hook() !== $hook_suffix ) {
			return;
		}
		$form_id = Val::get_int( 'post' );
		if ( $form_id > 0 && ! \ClickSyncr\MailerLite\Core\Access::form( 'cf7', $form_id ) ) {
			return;
		}
		Assets::panel( 'cf7' );
	}

	/**
	 * @return array<string,string>
	 */
	public static function i18n(): array {
		return array(
			'advLogOn'          => __( 'On for 14 days, then off by itself. Keys and addresses are redacted as they are written.', 'clicksyncr-for-mailerlite' ),
			'advLogOff'         => __( 'Off. When on, every request to the provider and every sync outcome is written to a private file for 14 days.', 'clicksyncr-for-mailerlite' ),
			'advRefreshedNative' => __( 'Refreshed. Reload this form to see updated lists and fields.', 'clicksyncr-for-mailerlite' ),
			'advClearConfirm'   => __( 'Clear the plugin log?', 'clicksyncr-for-mailerlite' ),
			'advClearFailed'    => __( 'Could not clear the log.', 'clicksyncr-for-mailerlite' ),
			'advLogFailed'      => __( 'Could not read the log.', 'clicksyncr-for-mailerlite' ),
			'advNoSiteLog'      => __( 'This site keeps no PHP error log. Set WP_DEBUG_LOG in wp-config.php while you test, then look here again.', 'clicksyncr-for-mailerlite' ),
			'advNoLog'          => __( 'No log yet. Switch the debug log on and sync a form.', 'clicksyncr-for-mailerlite' ),
			'advLogEmpty'       => __( 'The log is empty.', 'clicksyncr-for-mailerlite' ),
			'advLines'          => __( 'lines shown', 'clicksyncr-for-mailerlite' ),
			'advBuilding'       => __( 'Building…', 'clicksyncr-for-mailerlite' ),
			'advReportFailed'   => __( 'Could not build the report.', 'clicksyncr-for-mailerlite' ),
			'advCopied'         => __( 'Copied.', 'clicksyncr-for-mailerlite' ),
			'advSelectCopy'     => __( 'Selected. Press Ctrl+C or Cmd+C.', 'clicksyncr-for-mailerlite' ),
			'advRefreshed'      => __( 'Refreshed. Reopen a dropdown to see the new list.', 'clicksyncr-for-mailerlite' ),
			'advReset'          => __( 'Counters reset. Reload to see zeros.', 'clicksyncr-for-mailerlite' ),
			'advSaved'          => __( 'Saved.', 'clicksyncr-for-mailerlite' ),
			'advFailed'         => __( 'Failed.', 'clicksyncr-for-mailerlite' ),
			'advTestEmail'      => __( 'Enter an email address first.', 'clicksyncr-for-mailerlite' ),
			'advSending'        => __( 'Sending…', 'clicksyncr-for-mailerlite' ),
			'advTestSkipped'    => __( 'Skipped. Nothing was sent.', 'clicksyncr-for-mailerlite' ),
			'advTestOk'         => __( 'Added. Check the provider for this address.', 'clicksyncr-for-mailerlite' ),
			'advTestFailed'     => __( 'Not added.', 'clicksyncr-for-mailerlite' ),
			'advDropped'        => __( 'Dropped fields:', 'clicksyncr-for-mailerlite' ),
			'advSent'           => __( 'Sent', 'clicksyncr-for-mailerlite' ),
			'advStored'         => __( 'The provider answered', 'clicksyncr-for-mailerlite' ),
			'advResetConfirm'   => __( 'Forget everything saved here for this form? The form itself stays.', 'clicksyncr-for-mailerlite' ),
			'advResetDone'      => __( 'Form settings reset.', 'clicksyncr-for-mailerlite' ),
			'context_group'     => __( 'Signup context', 'clicksyncr-for-mailerlite' ),
			'connect'           => __( 'Connect', 'clicksyncr-for-mailerlite' ),
			'synced'            => __( 'Synced', 'clicksyncr-for-mailerlite' ),
			'show_key'          => __( 'Show the key', 'clicksyncr-for-mailerlite' ),
			'hide_key'          => __( 'Hide the key', 'clicksyncr-for-mailerlite' ),
			'no_matching_log'   => __( 'No matching ClickSyncr entries.', 'clicksyncr-for-mailerlite' ),
			'filtered_log'      => __( 'ClickSyncr entries only', 'clicksyncr-for-mailerlite' ),
			'enter_key'         => __( 'Enter an API key.', 'clicksyncr-for-mailerlite' ),
			'connecting'        => __( 'Connecting…', 'clicksyncr-for-mailerlite' ),
			'connected'         => __( 'Connected. Choose where people go.', 'clicksyncr-for-mailerlite' ),
			'header_pending'    => \ClickSyncr\MailerLite\Admin\PanelHeader::connected_texts()['pending'],
			'header_connected'  => \ClickSyncr\MailerLite\Admin\PanelHeader::connected_texts()['connected'],
			'failed'            => __( 'That key was not accepted.', 'clicksyncr-for-mailerlite' ),
			'loading'           => __( 'Loading…', 'clicksyncr-for-mailerlite' ),
			'choose'            => __( 'Choose…', 'clicksyncr-for-mailerlite' ),
			/* translators: %s: plural destination noun */
			'refresh'           => sprintf( __( 'Refresh %s', 'clicksyncr-for-mailerlite' ), Provider::destination( true ) ),
			'destinations'      => Panel::destination_hint( 2 ),
			'destination'       => Panel::destination_hint( 1 ),
			'destinations_0'    => Panel::destination_hint( 0 ),
			'provider_field'    => sprintf( /* translators: %s: provider name */ __( '%s field', 'clicksyncr-for-mailerlite' ), Provider::label() ),
			'form_field'        => __( 'Your form field', 'clicksyncr-for-mailerlite' ),
			'not_mapped'        => __( 'Not mapped', 'clicksyncr-for-mailerlite' ),
			'required'          => __( 'Required', 'clicksyncr-for-mailerlite' ),
			'rule_when'         => __( 'When this field', 'clicksyncr-for-mailerlite' ),
			'rule_is'           => __( 'is this value', 'clicksyncr-for-mailerlite' ),
			/* translators: %s: record noun */
			'rule_add_to'       => sprintf( __( 'add %s to', 'clicksyncr-for-mailerlite' ), Provider::record() ),
			'rule_add'          => __( 'Add rule', 'clicksyncr-for-mailerlite' ),
			'rule_remove'       => __( 'Remove rule', 'clicksyncr-for-mailerlite' ),
			'rule_choose_field' => __( 'Choose a field', 'clicksyncr-for-mailerlite' ),
			'rule_choose_value' => __( 'Choose a value', 'clicksyncr-for-mailerlite' ),
			/* translators: %s: destination noun */
			'rule_choose_group' => sprintf( __( 'Choose a %s', 'clicksyncr-for-mailerlite' ), Provider::destination() ),
			'use_when_inactive' => __( 'Use when Pro is inactive', 'clicksyncr-for-mailerlite' ),
			/* translators: %s: record noun */
			'send_here'         => sprintf( __( 'Send each %s here', 'clicksyncr-for-mailerlite' ), Provider::record() ),
			'destination_tip'   => \ClickSyncr\MailerLite\Admin\PanelRows::destination_tip(),
			'see_pro'           => \ClickSyncr\MailerLite\Core\Edition::pro_installed() ? __( 'Open the license screen', 'clicksyncr-for-mailerlite' ) : __( 'See Pro', 'clicksyncr-for-mailerlite' ),
			'pro_url'           => \ClickSyncr\MailerLite\Core\Edition::pro_installed() ? admin_url( 'options-general.php?page=clicksyncr-pro' ) : \ClickSyncr\MailerLite\Core\Brand::upgrade_url(),
			'also_here'         => __( 'Also add here', 'clicksyncr-for-mailerlite' ),
			'main_list'         => __( 'Main list', 'clicksyncr-for-mailerlite' ),
			'make_main'         => __( 'Make main', 'clicksyncr-for-mailerlite' ),
			/* translators: %s: record noun */
			'dest_status'       => sprintf( __( 'Each %s goes to:', 'clicksyncr-for-mailerlite' ), Provider::record() ),
			/* translators: 1: list noun, 2: record noun */
			'main_caption' => sprintf( __( 'Main %1$s: every %2$s goes here', 'clicksyncr-for-mailerlite' ), Provider::destination(), Provider::record() ),
			/* translators: %s: plural list noun */
			'saved_paused' => sprintf( __( 'Saved extra %s and rules are paused until you renew.', 'clicksyncr-for-mailerlite' ), Provider::destination( true ) ),
			'saved_extra' => __( 'Saved. Renew your license to send here too.', 'clicksyncr-for-mailerlite' ),
			'rule_missing'      => __( '(not on this form)', 'clicksyncr-for-mailerlite' ),
			'rule_limit'        => __( 'You have reached the limit of 50 rules.', 'clicksyncr-for-mailerlite' ),
			/* translators: %s: destination noun */
			'rule_incomplete'   => sprintf( __( 'A rule needs a field, a value and a %s. Incomplete rules are not saved.', 'clicksyncr-for-mailerlite' ), Provider::destination() ),
			'rule_targets'      => __( 'Other', 'clicksyncr-for-mailerlite' ),
			/* translators: %s: plural destination noun */
			'rule_none'         => sprintf( __( 'No rules yet. Everyone joins the %s above.', 'clicksyncr-for-mailerlite' ), Provider::destination( true ) ),
			'rule_no_fields'    => __( 'This form has no choice fields (a drop-down, checkboxes or radio buttons), so nothing here can decide where they go.', 'clicksyncr-for-mailerlite' ),
			'select_field'      => __( 'Select a form field', 'clicksyncr-for-mailerlite' ),
			'need_email'        => __( 'Add an email field to the form', 'clicksyncr-for-mailerlite' ),
			'need_number'       => __( 'Add a number field to the form', 'clicksyncr-for-mailerlite' ),
			'need_date'         => __( 'Add a date field to the form', 'clicksyncr-for-mailerlite' ),
			/* translators: 1: fields mapped, 2: fields in total */
			'mapped'            => __( '%1$d of %2$d fields mapped.', 'clicksyncr-for-mailerlite' ),
			/* translators: %s: the form field's name */
			'missing'           => __( '%s is not on this form', 'clicksyncr-for-mailerlite' ),
			/* translators: %d: how many mappings point at fields the form no longer has */
			'missing_count'     => __( '%d mapped to fields that are no longer on this form; save to clear them.', 'clicksyncr-for-mailerlite' ),
			'required_unmapped' => __( 'Nothing is sent from this form until the required field is matched to a form field.', 'clicksyncr-for-mailerlite' ),
		);
	}
}
