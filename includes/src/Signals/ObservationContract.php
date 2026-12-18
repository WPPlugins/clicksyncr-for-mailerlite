<?php
/** @package clicksyncr-for-mailerlite */
declare(strict_types=1);
namespace ClickSyncr\MailerLite\Signals;

defined( 'ABSPATH' ) || exit;

final class ObservationContract {
	public const BUILDERS = array( 'cf7', 'wpforms', 'fluentforms', 'ninjaforms', 'formidable', 'gravity', 'forminator' );

	/** @return list<string> */
	public static function features(): array {
		return array_map(
			static function ( string $builder ): string {
				return 'builder_' . $builder;
			},
			self::BUILDERS
		);
	}

	/** @return array<string,mixed> */
	public static function schema( bool $pro = false ): array {
		$uint        = array(
			'type' => 'uint',
			'max'  => 4294967295,
		);
		$bool        = array( 'type' => 'bool' );
		$version     = array(
			'type'       => 'version',
			'max_length' => 64,
		);
		$builder     = array(
			'type'    => 'enum',
			'allowed' => self::BUILDERS,
		);
		$environment = array();
		foreach ( array( 'php_version', 'wp_version', 'mysql_version', 'plugin_version', 'cf7_version' ) as $key ) {
			$environment[ $key ] = $version; }
		foreach ( array( 'php_sapi', 'php_os', 'php_architecture', 'php_memory_limit', 'php_post_max_size', 'php_upload_max_filesize', 'locale', 'timezone', 'db_charset', 'db_collate' ) as $key ) {
			$environment[ $key ] = array(
				'type'       => 'text',
				'max_length' => 64,
			); }
		foreach ( array( 'php_max_execution_time', 'php_max_input_vars', 'php_extensions_count', 'wp_db_version', 'db_prefix_length' ) as $key ) {
			$environment[ $key ] = $uint; }
		foreach ( array( 'wp_debug', 'wp_debug_log', 'wp_debug_display', 'script_debug', 'wp_cache', 'wp_cron_disabled', 'is_multisite', 'cf7_installed' ) as $key ) {
			$environment[ $key ] = $bool; }
		$plugin     = self::object(
			array(
				'slug'    => array(
					'type'       => 'slug',
					'max_length' => 100,
				),
				'version' => $version,
				'status'  => array(
					'type'    => 'enum',
					'allowed' => array( 'active', 'inactive', 'network-active', 'mu-plugin' ),
				),
			)
		);
		$fields     = self::object(
			array(
				'type' => array(
					'type'    => 'enum',
					'allowed' => self::field_types(),
				),
			)
		);
		$detail     = self::object(
			array(
				'builder'          => $builder,
				'form_id_sha256'   => array( 'type' => 'sha256' ),
				'field_count'      => $uint,
				'mapping_count'    => $uint,
				'has_destination'  => $bool,
				'has_credential'   => $bool,
				'required_consent' => $bool,
				'fields'           => self::listing( $fields, 30, true ),
			)
		);
		$state      = self::object(
			array(
				'builder'          => $builder,
				'status'           => array(
					'type'    => 'enum',
					'allowed' => array( 'complete', 'unavailable', 'truncated' ),
				),
				'observed_forms'   => $uint,
				'configured_forms' => $uint,
			)
		);
		$properties = array(
			'install'           => self::object(
				array(
					'plugin_slug' => array(
						'type'       => 'slug',
						'max_length' => 100,
					),
				)
			),
			'metadata'          => self::object(
				array(
					'opt_in_date'    => $uint,
					'signal_version' => $version,
				)
			),
			'environment'       => self::object( $environment ),
			'plugins'           => self::object(
				array(
					'total_plugins'    => $uint,
					'active_plugins'   => $uint,
					'inactive_plugins' => $uint,
					'mu_plugins'       => $uint,
					'plugin_list'      => self::listing( $plugin, 500, true ),
				)
			),
			'forms'             => self::object(
				array(
					'builders'           => self::listing( $state, 7 ),
					'total_forms'        => $uint,
					'processed_forms'    => $uint,
					'forms_with_lists'   => $uint,
					'forms_with_api'     => $uint,
					'forms_with_consent' => $uint,
					'forms_detail'       => self::listing( $detail, 50, true ),
					'forms_truncated'    => $bool,
				)
			),
			'api'               => self::object(
				array(
					'total_attempts'  => $uint,
					'total_successes' => $uint,
					'total_failures'  => $uint,
					'success_rate'    => array(
						'type'     => 'decimal',
						'min'      => 0,
						'max'      => 100,
						'nullable' => true,
					),
				)
			),
			'submissions'       => self::object(
				array(
					'total_sent'   => $uint,
					'total_failed' => $uint,
					'last_success' => $uint,
					'last_failure' => $uint,
				)
			),
			'features'          => self::object(
				array(
					'signal_sharing_enabled' => $bool,
					'debug_logger'           => $bool,
					'auto_update'            => $bool,
				)
			),
			'performance'       => self::object(
				array(
					'memory_current'       => $uint,
					'memory_peak'          => $uint,
					'db_queries_count'     => $uint,
					'object_cache_enabled' => $bool,
				)
			),
			'collection_status' => array(
				'type'    => 'enum',
				'allowed' => array( 'complete', 'partial', 'failed' ),
			),
			'missing_sections'  => self::listing(
				array(
					'type'    => 'enum',
					'allowed' => array( 'metadata', 'environment', 'plugins', 'forms', 'api', 'submissions', 'features', 'performance' ),
				),
				8
			),
		);
		if ( $pro ) {
			$properties['site_contact'] = self::object(
				array(
					'site_url'    => array(
						'type'       => 'text',
						'max_length' => 500,
					),
					'admin_email' => array(
						'type'       => 'text',
						'max_length' => 254,
					),
				)
			);
		}
		return self::object( $properties );
	}

	/** @return list<string> */
	public static function field_types(): array {
		return array( 'text', 'textarea', 'email', 'name', 'number', 'select', 'checkbox', 'radio', 'phone', 'url', 'address', 'date', 'time', 'consent', 'file', 'hidden', 'other' );
	}

	/**
	 * @param array<string,mixed> $properties
	 * @return array<string,mixed>
	 */
	private static function object( array $properties ): array {
		return array(
			'type'       => 'object',
			'properties' => $properties,
		); }
	/**
	 * @param array<string,mixed> $item
	 * @return array<string,mixed>
	 */
	private static function listing( array $item, int $limit, bool $accounted = false ): array {
		return array(
			'type'            => 'list',
			'items'           => $item,
			'max_items'       => $limit,
			'with_accounting' => $accounted,
		); }
}
