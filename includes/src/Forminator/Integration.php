<?php
/**
 * @package   clicksyncr-for-mailerlite
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

use ClickSyncr\MailerLite\Core\Assets;
use ClickSyncr\MailerLite\Core\Provider;
use ClickSyncr\MailerLite\Core\Val;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Forminator_Integration' ) ) {
	return;
}


final class Forminator_Clicksyncrml extends Forminator_Integration {

	/**
	 * @var self|null
	 */
	protected static $instance = null;

	protected $_slug                   = 'clicksyncrml'; // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore -- Forminator integration API.
	protected $_version                = SYNCR_ML_VER; // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore -- Forminator integration API.
	protected $_min_forminator_version = '1.30'; // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore -- Forminator integration API.
	protected $_short_title            = 'ClickSyncr for MailerLite'; // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore -- Forminator integration API.
	protected $_title                  = 'ClickSyncr for MailerLite'; // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore -- Forminator integration API.
	protected $_position               = 30; // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore -- Forminator integration API.

	/**
	 * @return string
	 */
	public function get_icon() {
		return add_query_arg( 'ver', Assets::version( SYNCR_ML_DIR . 'assets/img/icon.svg' ), SYNCR_ML_URL . 'assets/img/icon.svg' );
	}

	/**
	 * @return string
	 */
	public function get_icon_x2() {
		return $this->get_icon();
	}

	/** @return string */
	public function get_image() {
		return $this->get_icon();
	}

	/** @return string */
	public function get_image_x2() {
		return $this->get_icon();
	}

	/** @return string */
	public function get_banner() {
		return $this->get_icon();
	}

	/** @return string */
	public function get_banner_x2() {
		return $this->get_icon();
	}

	public function __construct() {

		$this->_description = esc_html__( 'Sync Forminator submissions to MailerLite with ClickSyncr.', 'clicksyncr-for-mailerlite' );
	}

	/**
	 * @return bool
	 */
	public function is_authorized() {
		return array() !== Val::arr( $this->get_settings_values() );
	}

	/**
	 * @return array<int,array<string,callable>>
	 */
	public function settings_wizards() {
		return array(
			array(
				'callback'     => array( $this, 'configure_api_key' ),
				'is_completed' => array( $this, 'is_authorized' ),
			),
		);
	}

	/**
	 * @param array<array-key,mixed> $submitted_data
	 * @return array<array-key,mixed>
	 */
	public function configure_api_key( $submitted_data ) {
		if ( ! \ClickSyncr\MailerLite\Core\Access::credentials() ) {
			return array(
				'html'       => '',
				'has_errors' => true,
				'buttons'    => array(),
			);
		}

		$submitted_data = Val::arr( $submitted_data );
		if ( isset( $submitted_data['activate'] ) ) {
			$this->activate_for_forms();

			return array(
				'html'         => $this->success_authorize(),
				'redirect'     => false,
				'has_errors'   => false,
				'notification' => array(
					'type' => 'success',
					'text' => '<strong>' . $this->get_title() . '</strong> ' . esc_html__( 'is ready. Add your API key on each form.', 'clicksyncr-for-mailerlite' ),
				),
			);
		}

		$html  = '<div class="forminator-integration-popup__header">';
		$html .= '<h3 class="sui-box-title sui-lg">' . esc_html__( 'Configure ClickSyncr for MailerLite', 'clicksyncr-for-mailerlite' ) . '</h3>';
		$html .= '<p>' . esc_html( Provider::per_form_line() ) . '</p>';
		$html .= '</div>';
		$html .= '<form><input type="hidden" name="activate" value="1" /></form>';

		return array(
			'html'       => $html,
			'redirect'   => false,
			'buttons'    => array(
				'submit' => array(
					'markup' => self::get_button_markup( esc_html__( 'Activate', 'clicksyncr-for-mailerlite' ), 'forminator-addon-connect' ),
				),
			),
			'has_errors' => false,
			'size'       => 'small',
		);
	}

	public function activate_for_forms(): void {
		$this->save_settings_values( array( 'per_form_keys' => true ) );

		if ( ! forminator_addon_is_active( $this->get_slug() ) ) {
			Forminator_Integration_Loader::get_instance()->activate_addon( $this->get_slug() );
		}

		$this->adopt_orphaned_form_settings();
	}

	private function adopt_orphaned_form_settings(): void {
		$global_ids = array_keys( (array) $this->get_multi_global_ids() );
		$global_id  = Val::str( $global_ids[0] ?? '' );
		if ( '' === $global_id ) {
			return;
		}

		$plain = 'forminator_addon_' . $this->get_slug() . '_form_settings';

		$forms = get_posts(
			array(
				'post_type'      => 'forminator_forms',
				'post_status'    => 'any',
				'posts_per_page' => 100,
				'fields'         => 'ids',
				'meta_key'       => $plain, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-time adoption on connect.
			)
		);

		foreach ( $forms as $form_id ) {
			$form_id  = (int) $form_id;
			$orphaned = get_post_meta( $form_id, $plain, true );
			$suffixed = $plain . '_' . $global_id;
			$existing = get_post_meta( $form_id, $suffixed, true );

			if ( ! is_array( $orphaned ) || array() === $orphaned ) {
				continue;
			}
			if ( is_array( $existing ) && array() !== $existing ) {

				continue;
			}

			update_post_meta( $form_id, $suffixed, $orphaned );
			delete_post_meta( $form_id, $plain );
		}
	}
}
