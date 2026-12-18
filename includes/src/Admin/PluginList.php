<?php
/**
 * @package   clicksyncr-for-mailerlite
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\MailerLite\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PluginList {

	public static function boot(): void {
		if ( is_admin() ) {
			add_filter( 'all_plugins', array( self::class, 'filter_list_name' ) );
		}
	}

	/**
	 * @param array<string,array<string,mixed>> $plugins
	 * @return array<string,array<string,mixed>>
	 */
	public static function filter_list_name( array $plugins ): array {
		if ( isset( $plugins[ SYNCR_ML_BASENAME ] ) ) {
			$plugins[ SYNCR_ML_BASENAME ]['Name'] = __( 'ClickSyncr for MailerLite', 'clicksyncr-for-mailerlite' );
		}

		return $plugins;
	}
}
