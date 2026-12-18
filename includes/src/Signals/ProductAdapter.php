<?php
/**
 * @package clicksyncr-for-mailerlite
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\MailerLite\Signals;

use ClickSyncr\MailerLite\Core\Advanced;
use ClickSyncr\MailerLite\Core\Builder;
use ClickSyncr\MailerLite\Core\Edition;
use ClickSyncr\MailerLite\Core\SyncStats;
use Signls\Sdk\V1\ProductAdapterInterface;

defined( 'ABSPATH' ) || exit;

final class ProductAdapter implements ProductAdapterInterface {

	public function product_slug(): string {
		return 'clicksyncr-for-mailerlite';
	}

	public function product_version(): string {
		return syncr_ml_get_version();
	}

	public function signal_sharing_enabled(): bool {
		return 'enabled' === Sharing::status();
	}

	public function install_id(): string {
		if ( ! $this->signal_sharing_enabled() ) {
			return '';
		}
		$option = 'syncr_ml_signal_install_id';
		$value  = get_option( $option, '' );
		if ( is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{32}$/D', $value ) ) {
			return $value;
		}
		$value = bin2hex( random_bytes( 16 ) );
		if ( ! add_option( $option, $value, '', false ) ) {
			$winner = get_option( $option, '' );
			return is_string( $winner ) && 1 === preg_match( '/^[a-f0-9]{32}$/D', $winner ) ? $winner : '';
		}
		return $value;
	}

	/** @return array<string,mixed> */
	public function contract(): array {
		return array(
			'snapshot_schema_version'   => 2,
			'snapshot_payload_revision' => 3,
			'observation_profile'       => 'clicksyncr_connector_v1',
			'observation_schema'        => ObservationContract::schema(),
			'integrations'              => array( 'mailerlite' ),
			'features'                  => array_merge( array( 'debug_logging', 'auto_updates' ), ObservationContract::features() ),
			'operations'                => array( 'connect', 'disconnect', 'refresh_schema', 'subscribe' ),
			'companions'                => array( 'clicksyncr-pro' ),
		);
	}

	/** @return array<string,mixed> */
	public function snapshot(): array {
		if ( ! $this->signal_sharing_enabled() ) {
			return array();
		}
		$stats_all  = SyncStats::all();
		$builders   = BuilderSnapshot::collect( $stats_all );
		$configured = 0;
		$active     = 0;
		$mapping    = 0;
		foreach ( Builder::adapters() as $adapter ) {
			foreach ( array_keys( Builder::forms( $adapter->builder(), 10000 ) ) as $id ) {
				$values = $adapter->values( (int) $id );
				if ( empty( $values['group_id'] ) ) {
					continue;
				}
				++$configured;
				$stats    = SyncStats::get( $adapter->builder(), (int) $id );
				$active  += $stats['last_ok_at'] >= time() - DAY_IN_SECONDS ? 1 : 0;
				$mapping += isset( $values['field_map'] ) && is_array( $values['field_map'] ) ? count( $values['field_map'] ) : 0;
			}
		}
		$success = 0;
		$failure = 0;
		foreach ( $stats_all as $entry ) {
			$success += $entry['ok'];
			$failure += $entry['failed'];
		}
		$observations                = SiteSnapshot::collect( $this->product_slug(), $this->product_version() );
		$observations['forms']       = $builders['forms'];
		$observations['api']         = array(
			'total_attempts'  => $success + $failure,
			'total_successes' => $success,
			'total_failures'  => $failure,
			'success_rate'    => $success + $failure > 0 ? 100 * $success / ( $success + $failure ) : null,
		);
		$observations['submissions'] = array(
			'total_sent'   => $success,
			'total_failed' => $failure,
		);
		$observations['features']    = array(
			'signal_sharing_enabled' => true,
			'debug_logger'           => Advanced::logging(),
			'auto_update'            => in_array( SYNCR_ML_BASENAME, (array) get_site_option( 'auto_update_plugins', array() ), true ),
		);
		if ( ! $builders['complete'] ) {
			$observations['missing_sections'][] = 'forms';
			$observations['collection_status']  = 'partial'; }
		$result             = array(
			'observations'     => $observations,
			'versions'         => array( 'cf7' => defined( 'WPCF7_VERSION' ) ? WPCF7_VERSION : 'unknown' ),
			'is_multisite'     => is_multisite(),
			'configured_units' => $configured,
			'active_units'     => $active,
			'integrations'     => array(
				array(
					'slug'              => 'mailerlite',
					'configured_units'  => $configured,
					'destination_units' => $configured,
					'mapping_count'     => $mapping,
					'credential_units'  => $builders['credential'],
					'attempts'          => $success + $failure,
					'successes'         => $success,
					'failures'          => $failure,
				),
			),
			'features'         => array(
				array(
					'slug'             => 'debug_logging',
					'configured_units' => Advanced::logging() ? 1 : 0,
					'source'           => 'lite_config',
				),
				array(
					'slug'             => 'auto_updates',
					'configured_units' => in_array( SYNCR_ML_BASENAME, (array) get_site_option( 'auto_update_plugins', array() ), true ) ? 1 : 0,
					'source'           => 'lite_config',
				),
			),
			'operation_health' => array(),
			'companions'       => array(
				array(
					'slug'          => 'clicksyncr-pro',
					'installed'     => is_file( WP_PLUGIN_DIR . '/clicksyncr-pro/clicksyncr-pro.php' ),
					'active'        => Edition::pro_active(),
					'version'       => Edition::pro_version(),
					'license_state' => Edition::pro_active() ? 'active' : 'unknown',
					'source'        => 'plugin_state',
				),
			),
		);
		$result['features'] = array_merge( $result['features'], $builders['features'] );
		return $result;
	}
}
