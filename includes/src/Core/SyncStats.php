<?php
/**
 * @package   clicksyncr-for-mailerlite
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\MailerLite\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Per-form sync outcomes, so a form that has been failing silently is visible
 * without WP_DEBUG_LOG. Everything lives in one non-autoloaded option, keyed
 * "builder:form_id", so the admin bar reads every form's counts in a single
 * query rather than one per form.
 *
 * @phpstan-type SyncEntry array{ok:int,failed:int,degraded:int,since:int,last_ok_at:int,last_error_at:int,last_error:string,last_outcome:string,dropped:list<string>}
 */
final class SyncStats {

	private const OPTION      = 'syncr_ml_sync_stats';
	private const MAX_MESSAGE = 160;

	/**
	 * @param array<array-key,mixed> $result
	 */
	public static function record( array $result, string $builder, int $form_id ): void {
		if ( $form_id <= 0 || ! empty( $result['skipped'] ) ) {
			return;
		}

		$all   = self::all();
		$key   = self::key( $builder, $form_id );
		$entry = self::entry( $all[ $key ] ?? null );
		$now   = time();

		if ( 0 === $entry['since'] ) {
			$entry['since'] = $now;
		}

		if ( empty( $result['success'] ) ) {
			++$entry['failed'];
			$entry['last_error']    = self::redact( Val::str( $result['message'] ?? '' ) );
			$entry['last_error_at'] = $now;
			$entry['last_outcome']  = 'fail';
		} else {
			++$entry['ok'];
			$entry['last_ok_at']   = $now;
			$entry['last_outcome'] = 'ok';

			if ( ! empty( $result['degraded'] ) ) {
				++$entry['degraded'];
				$entry['dropped'] = array_slice( Val::str_list( $result['dropped_fields'] ?? null ), 0, 5 );
			}
		}

		$all[ $key ] = $entry;

		update_option( self::OPTION, $all, false );
	}

	/**
	 * @return array<string,SyncEntry>
	 */
	public static function all(): array {
		$out = array();
		foreach ( Val::arr( get_option( self::OPTION, array() ) ) as $key => $entry ) {
			$out[ (string) $key ] = self::entry( $entry );
		}

		return $out;
	}

	/**
	 * @return SyncEntry
	 */
	public static function get( string $builder, int $form_id ): array {
		return self::all()[ self::key( $builder, $form_id ) ] ?? self::entry( null );
	}

	public static function forget( string $builder, int $form_id ): void {
		$all = self::all();
		unset( $all[ self::key( $builder, $form_id ) ] );

		update_option( self::OPTION, $all, false );
	}

	/**
	 * @param SyncEntry $entry
	 */
	public static function is_failing( array $entry ): bool {
		return 'fail' === Val::str( $entry['last_outcome'] ?? '' );
	}

	public static function key( string $builder, int $form_id ): string {
		return $builder . ':' . $form_id;
	}

	private static function redact( string $message ): string {
		$clean = (string) preg_replace( '/[^\s@]+@[^\s@]+\.[^\s@]+/', '[email]', $message );

		return trim( mb_substr( $clean, 0, self::MAX_MESSAGE ) );
	}

	/**
	 * @return SyncEntry
	 * @param mixed $raw
	 */
	private static function entry( $raw ): array {
		$raw = Val::arr( $raw );

		return array(
			'ok'            => Val::int( $raw['ok'] ?? 0 ),
			'failed'        => Val::int( $raw['failed'] ?? 0 ),
			'degraded'      => Val::int( $raw['degraded'] ?? 0 ),
			'since'         => Val::int( $raw['since'] ?? 0 ),
			'last_ok_at'    => Val::int( $raw['last_ok_at'] ?? 0 ),
			'last_error_at' => Val::int( $raw['last_error_at'] ?? 0 ),
			'last_error'    => Val::str( $raw['last_error'] ?? '' ),
			'last_outcome'  => Val::str( $raw['last_outcome'] ?? '' ),
			'dropped'       => Val::str_list( $raw['dropped'] ?? null ),
		);
	}
}
