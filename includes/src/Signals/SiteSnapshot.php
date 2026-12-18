<?php
/** @package clicksyncr-for-mailerlite */
declare(strict_types=1);
namespace ClickSyncr\MailerLite\Signals;

use Signls\Sdk\V1\StateStore;
use Signls\Sdk\V1\Transport;
defined( 'ABSPATH' ) || exit;

final class SiteSnapshot {
	/** @return array<string,mixed>&array{missing_sections:list<string>} */
	public static function collect( string $product, string $version ): array {
		$out = array(
			'install'           => array( 'plugin_slug' => $product ),
			'collection_status' => 'complete',
			'missing_sections'  => array(),
		);
		foreach ( array( 'metadata', 'environment', 'plugins', 'performance' ) as $section ) {
			try {
				$out[ $section ] = call_user_func( array( self::class, $section ), $product, $version ); } catch ( \Throwable $error ) {
				$out['missing_sections'][] = $section; }
		}
		if ( $out['missing_sections'] ) {
			$out['collection_status'] = 'partial'; }
		return $out;
	}

	/** @return array<string,mixed> */
	private static function metadata( string $product, string $version ): array {
		$state = ( new StateStore( $product ) )->all();
		$out   = array( 'signal_version' => Transport::version() );
		if ( isset( $state['consent_first_enabled_at'] ) && is_int( $state['consent_first_enabled_at'] ) && $state['consent_first_enabled_at'] > 0 ) {
			$out['opt_in_date'] = $state['consent_first_enabled_at']; }
		return $out;
	}

	/** @return array<string,mixed> */
	private static function environment( string $product, string $version ): array {
		global $wpdb;
		$out = array(
			'php_version'          => PHP_VERSION,
			'wp_version'           => get_bloginfo( 'version' ),
			'plugin_version'       => $version,
			'php_sapi'             => PHP_SAPI,
			'php_os'               => PHP_OS,
			'php_architecture'     => 8 === PHP_INT_SIZE ? '64-bit' : '32-bit',
			'php_extensions_count' => count( get_loaded_extensions() ),
			'locale'               => get_locale(),
			'timezone'             => wp_timezone_string(),
			'is_multisite'         => is_multisite(),
			'cf7_installed'        => class_exists( 'WPCF7_ContactForm' ),
		);
		foreach ( array( 'memory_limit', 'post_max_size', 'upload_max_filesize' ) as $key ) {
			$out[ 'php_' . $key ] = (string) ini_get( $key ); }
		foreach ( array( 'max_execution_time', 'max_input_vars' ) as $key ) {
			$value = ini_get( $key );
			if ( false !== $value && is_numeric( $value ) && (int) $value >= 0 ) {
				$out[ 'php_' . $key ] = (int) $value; }
		}
		foreach ( array(
			'wp_debug'         => 'WP_DEBUG',
			'wp_debug_log'     => 'WP_DEBUG_LOG',
			'wp_debug_display' => 'WP_DEBUG_DISPLAY',
			'script_debug'     => 'SCRIPT_DEBUG',
			'wp_cache'         => 'WP_CACHE',
			'wp_cron_disabled' => 'DISABLE_WP_CRON',
		) as $key => $constant ) {
			$out[ $key ] = defined( $constant ) && (bool) constant( $constant ); }
		if ( defined( 'WPCF7_VERSION' ) ) {
			$out['cf7_version'] = WPCF7_VERSION; }
		$db_version = get_option( 'db_version', null );
		if ( is_numeric( $db_version ) && (int) $db_version >= 0 ) {
			$out['wp_db_version'] = (int) $db_version; }
		if ( is_object( $wpdb ) ) {
			if ( is_callable( array( $wpdb, 'db_version' ) ) ) {
				$out['mysql_version'] = (string) $wpdb->db_version(); }
			foreach ( array( 'charset', 'collate' ) as $key ) {
				if ( isset( $wpdb->$key ) && is_string( $wpdb->$key ) ) {
					$out[ 'db_' . $key ] = $wpdb->$key; }
			}
			if ( isset( $wpdb->prefix ) && is_string( $wpdb->prefix ) ) {
				$out['db_prefix_length'] = strlen( $wpdb->prefix ); }
		}
		return $out;
	}

	/** @return array<string,mixed> */
	private static function plugins( string $product, string $version ): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php'; }
		$plugins = get_plugins();
		$mu      = get_mu_plugins();
		$active  = get_option( 'active_plugins', array() );
		$network = is_multisite() ? get_site_option( 'active_sitewide_plugins', array() ) : array();
		if ( ! is_array( $plugins ) || ! is_array( $mu ) || ! is_array( $active ) || ! is_array( $network ) ) {
			throw new \RuntimeException( 'Inventory unavailable.' );
		}
		ksort( $plugins, SORT_STRING );
		ksort( $mu, SORT_STRING );
		$rows    = array();
		$enabled = 0;
		foreach ( array( $plugins, $mu ) as $index => $group ) {
			foreach ( $group as $file => $data ) {
				if ( ! is_string( $file ) || ! is_array( $data ) ) {
					throw new \RuntimeException( 'Inventory unavailable.' ); }
				$status   = 1 === $index ? 'mu-plugin' : ( isset( $network[ $file ] ) ? 'network-active' : ( in_array( $file, $active, true ) ? 'active' : 'inactive' ) );
				$enabled += in_array( $status, array( 'active', 'network-active' ), true ) ? 1 : 0;
				$slug     = '.' === dirname( $file ) ? basename( $file, '.php' ) : dirname( $file );
				if ( 1 !== preg_match( '/^[a-z0-9][a-z0-9_-]{0,99}$/D', $slug ) ) {
					throw new \RuntimeException( 'Inventory slug unavailable.' ); }
				$rows[] = array(
					'slug'    => $slug,
					'version' => is_string( $data['Version'] ?? null ) ? $data['Version'] : 'unknown',
					'status'  => $status,
				);
			}
		}
		return array(
			'total_plugins'    => count( $plugins ),
			'active_plugins'   => $enabled,
			'inactive_plugins' => count( $plugins ) - $enabled,
			'mu_plugins'       => count( $mu ),
			'plugin_list'      => array(
				'items'          => array_slice( $rows, 0, 500 ),
				'reported_total' => count( $rows ),
				'truncated'      => count( $rows ) > 500,
			),
		);
	}

	/** @return array<string,mixed> */
	private static function performance( string $product, string $version ): array {
		global $wpdb;
		$out = array(
			'memory_current' => memory_get_usage( true ),
			'memory_peak'    => memory_get_peak_usage( true ),
		);
		if ( isset( $wpdb->num_queries ) && is_int( $wpdb->num_queries ) ) {
			$out['db_queries_count'] = $wpdb->num_queries; }
		if ( function_exists( 'wp_using_ext_object_cache' ) ) {
			$out['object_cache_enabled'] = wp_using_ext_object_cache(); }
		return $out;
	}
}
