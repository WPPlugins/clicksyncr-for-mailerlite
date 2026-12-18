<?php
/**
 * @package   clicksyncr-for-mailerlite
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

use ClickSyncr\MailerLite\Core\Builder;
use ClickSyncr\MailerLite\Core\Val;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

spl_autoload_register(
	static function ( string $fqcn ): void {
		$prefix = 'ClickSyncr\\MailerLite\\';
		if ( strncmp( $fqcn, $prefix, strlen( $prefix ) ) !== 0 ) {
			return;
		}

		$path = SYNCR_ML_DIR . 'includes/src/' . str_replace( '\\', '/', (string) substr( $fqcn, strlen( $prefix ) ) ) . '.php';
		if ( is_file( $path ) ) {
			require $path;
		}
	}
);

\ClickSyncr\MailerLite\Signals\Sharing::boot();
\ClickSyncr\MailerLite\Admin\PluginList::boot();
\ClickSyncr\MailerLite\Admin\BuilderNotice::boot();

function syncr_ml_get_version(): string {
	/**
	 * @var string $version
	 */
	static $version = '';

	if ( '' === $version ) {
		if ( ! function_exists( 'get_plugin_data' ) && file_exists( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$data    = function_exists( 'get_plugin_data' ) ? get_plugin_data( SYNCR_ML_FILE, false, false ) : array();
		$found   = Val::str( $data['Version'] ?? '' );
		$version = '' !== $found ? $found : '0';
	}

	return $version;
}

defined( 'SYNCR_ML_VER' ) || define( 'SYNCR_ML_VER', syncr_ml_get_version() );
defined( 'SYNCR_ML_ASSETS' ) || define( 'SYNCR_ML_ASSETS', SYNCR_ML_URL . 'assets/' );

function syncr_ml_has_builder(): bool {
	return class_exists( 'WPCF7' )
		|| function_exists( 'wpforms' )
		|| defined( 'FLUENTFORM' )
		|| class_exists( 'Ninja_Forms' )
		|| class_exists( 'FrmFormAction' )
		|| class_exists( 'GFForms' )
		|| class_exists( 'Forminator' );
}

function syncr_ml_init(): void {
	if ( ! syncr_ml_has_builder() ) {
		return;
	}

	add_action( 'gform_loaded', 'syncr_ml_register_gf_addon', 5 );
	add_action( 'forminator_addons_loaded', 'syncr_ml_register_forminator' );
	syncr_ml_bootstrap();
}

add_action( 'plugins_loaded', 'syncr_ml_init', 5 );




function syncr_ml_register_gf_addon(): void {
	if ( ! class_exists( 'GFForms' ) ) {
		return;
	}

	GFForms::include_feed_addon_framework();
	GFAddOn::register( \ClickSyncr\MailerLite\Builders\GravityFeed::class );
}


function syncr_ml_register_forminator(): void {
	if ( ! class_exists( 'Forminator_Integration_Loader' ) ) {
		return;
	}

	require_once SYNCR_ML_DIR . 'includes/src/Forminator/Integration.php';
	require_once SYNCR_ML_DIR . 'includes/src/Builders/ForminatorFormSettings.php';
	require_once SYNCR_ML_DIR . 'includes/src/Forminator/FormHooks.php';

	Forminator_Integration_Loader::get_instance()->register( 'Forminator_Clicksyncrml' );
}

function syncr_ml_bootstrap(): void {

	\ClickSyncr\MailerLite\Core\Provider::register();
	\ClickSyncr\MailerLite\Core\Credentials::boot();
	\ClickSyncr\MailerLite\Core\Advanced::boot();
	\ClickSyncr\MailerLite\Core\Context::boot();

	\ClickSyncr\MailerLite\Admin\Notices::boot();
	foreach ( Builder::adapters() as $syncr_ml_adapter ) {
		$syncr_ml_adapter->register();
	}

	if ( class_exists( 'WPCF7' ) ) {
		new \ClickSyncr\MailerLite\CF7\SubmissionHandler();
	}
	new \ClickSyncr\MailerLite\REST\Controller();

	new \ClickSyncr\MailerLite\Admin\AdminBar();

	if ( function_exists( 'wpforms' ) ) {
		new \ClickSyncr\MailerLite\WPForms\SubmissionHandler();
	}

	if ( class_exists( 'FrmFormAction' ) ) {
		new \ClickSyncr\MailerLite\Formidable\Handler();
	}
}

function syncr_ml_activate(): void {
	flush_rewrite_rules();
}

register_activation_hook( SYNCR_ML_FILE, 'syncr_ml_activate' );

function syncr_ml_deactivate(): void {
	flush_rewrite_rules();
}

register_deactivation_hook( SYNCR_ML_FILE, 'syncr_ml_deactivate' );

function syncr_ml_get_latest_form_id(): int {
	$forms = get_posts(
		array(
			'post_type'      => 'wpcf7_contact_form',
			'posts_per_page' => 1,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'post_status'    => 'publish',
		)
	);

	$first = $forms[0] ?? null;

	return $first instanceof WP_Post ? (int) $first->ID : 0;
}

function syncr_ml_forms_list_url( string $builder ): string {
	return admin_url(
		( function () use ( $builder ) {
			switch ( $builder ) {
				case Builder::CF7:
					return 'admin.php?page=wpcf7';
				case Builder::WPForms:
					return 'admin.php?page=wpforms-overview';
				case Builder::FluentForms:
					return 'admin.php?page=fluent_forms';
				case Builder::NinjaForms:
					return 'admin.php?page=ninja-forms';
				case Builder::Formidable:
					return 'admin.php?page=formidable';
				case Builder::Gravity:
					return 'admin.php?page=gf_edit_forms';
				case Builder::Forminator:
					return 'admin.php?page=forminator-cform';
			}
		} )()
	);
}

/**
 * @return array<mixed>
 * @param mixed $links
 */
function syncr_ml_settings_link( $links ): array {
	$links = Val::arr( $links );

	foreach ( Builder::cases() as $builder ) {
		if ( ! Builder::is_active( $builder ) ) {
			continue;
		}

		$url = syncr_ml_forms_list_url( $builder );
		if ( Builder::CF7 === $builder ) {
			$form_id = syncr_ml_get_latest_form_id();
			if ( $form_id > 0 ) {
				$url = admin_url( 'admin.php?page=wpcf7&post=' . $form_id . '&active-tab=clicksyncr-for-mailerlite' );
			}
		}

		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'clicksyncr-for-mailerlite' ) . '</a>' );
		break;
	}

	return $links;
}

add_action(
	'after_setup_theme',
	static function (): void {
		add_filter( 'plugin_action_links_' . SYNCR_ML_BASENAME, 'syncr_ml_settings_link' );
	}
);
