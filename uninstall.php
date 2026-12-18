<?php
/**
 * @package   clicksyncr-for-mailerlite
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

function syncr_ml_uninstall(): void {

	$syncr_uploads = wp_upload_dir( null, false );
	$syncr_mlg_dir = is_array( $syncr_uploads ) && empty( $syncr_uploads['error'] ) && '' !== (string) ( $syncr_uploads['basedir'] ?? '' )
		? rtrim( (string) $syncr_uploads['basedir'], '/' ) . '/clicksyncr'
		: '';
	if ( '' !== $syncr_mlg_dir ) {
		foreach ( (array) glob( $syncr_mlg_dir . '/clicksyncr-for-mailerlite-*.log*' ) as $syncr_mlg ) {
			if ( is_string( $syncr_mlg ) && is_file( $syncr_mlg ) ) {
				wp_delete_file( $syncr_mlg );
			}
		}
	}
	delete_option( 'syncr_ml_log_token' );
	delete_option( 'syncr_ml_current' );
	delete_site_option( 'syncr_ml_current_default' );
}

syncr_ml_uninstall();
