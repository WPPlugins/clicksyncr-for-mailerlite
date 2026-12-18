<?php
/**
 * @package clicksyncr-for-mailerlite
 * @author clicksyncr
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\MailerLite\Admin;

use ClickSyncr\MailerLite\Core\Builder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BuilderNotice {

	private const BUILDERS = array(
		'contact-form-7/wp-contact-form-7.php' => 'Contact Form 7',
		'wpforms-lite/wpforms.php'             => 'WPForms',
		'wpforms/wpforms.php'                  => 'WPForms',
		'gravityforms/gravityforms.php'        => 'Gravity Forms',
		'ninja-forms/ninja-forms.php'          => 'Ninja Forms',
		'fluentform/fluentform.php'            => 'Fluent Forms',
		'formidable/formidable.php'            => 'Formidable',
		'forminator/forminator.php'            => 'Forminator',
	);

	public static function boot(): void {
		if ( is_admin() ) {
			add_action( 'admin_notices', array( self::class, 'notice' ) );
			add_filter( 'plugin_row_meta', array( self::class, 'row_meta' ), 10, 2 );
		}
	}

	public static function notice(): void {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'dashboard' ), true ) || Builder::any_active() ) {
			return;
		}
		$actions = self::actions();
		if ( ! $actions ) {
			return;
		}
		echo '<div class="notice notice-warning syncr-builder-notice"><p>';
		printf(
			/* translators: %s: connector name in bold. */
			esc_html__( '%s needs a form builder. Install Contact Form 7, or activate WPForms, Gravity Forms, Ninja Forms, Fluent Forms, Formidable or Forminator.', 'clicksyncr-for-mailerlite' ),
			'<strong>' . esc_html__( 'ClickSyncr for MailerLite', 'clicksyncr-for-mailerlite' ) . '</strong>'
		);
		echo '</p><p>';
		foreach ( $actions as $action ) {
			printf( '<a class="button" href="%s">%s</a> ', esc_url( $action['url'] ), esc_html( $action['label'] ) );
		}
		echo '</p></div>';
	}

	/** @return list<array{url:string,label:string}> */
	private static function actions(): array {
		$installed = get_plugins();
		$actions   = array();
		if ( ! isset( $installed['contact-form-7/wp-contact-form-7.php'] ) && current_user_can( 'install_plugins' ) ) {
			$actions[] = array(
				'url'   => wp_nonce_url( self_admin_url( 'update.php?action=install-plugin&plugin=contact-form-7' ), 'install-plugin_contact-form-7' ),
				'label' => __( 'Install Contact Form 7', 'clicksyncr-for-mailerlite' ),
			);
		}
		if ( current_user_can( 'activate_plugins' ) ) {
			foreach ( self::BUILDERS as $file => $label ) {
				if ( ! isset( $installed[ $file ] ) || is_plugin_active( $file ) || ! current_user_can( 'activate_plugin', $file ) ) {
					continue;
				}
				$url       = add_query_arg(
					array(
						'action' => 'activate',
						'plugin' => $file,
					),
					self_admin_url( 'plugins.php' )
				);
				$actions[] = array(
					'url'   => wp_nonce_url( $url, 'activate-plugin_' . $file ),
					/* translators: %s: form builder name. */
					'label' => sprintf( __( 'Activate %s', 'clicksyncr-for-mailerlite' ), $label ),
				);
			}
		}
		return $actions;
	}

	/**
	 * @param array<string|int,string> $links
	 * @return array<string|int,string>
	 */
	public static function row_meta( array $links, string $file ): array {
		if ( SYNCR_ML_BASENAME !== $file ) {
			return $links;
		}
		$text = __( 'Works with: Contact Form 7, WPForms, Gravity Forms, Ninja Forms, Fluent Forms, Formidable, Forminator', 'clicksyncr-for-mailerlite' );
		if ( ! Builder::any_active() ) {
			$text .= ' (' . __( 'none active', 'clicksyncr-for-mailerlite' ) . ')';
		}
		return array( implode( ' | ', $links ) . '<div class="requires"><p>' . esc_html( $text ) . '</p></div>' );
	}
}
