<?php

declare(strict_types=1);

namespace ClickSyncr\MailerLite\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Dispatch {

	/**
	 * @var list<array{0:callable,1:array<int,mixed>}>
	 */
	private static $jobs = array();

	/**
	 * @param array<int,mixed> $args
	 */
	public static function later( callable $job, array $args ): void {
		if ( array() === self::$jobs ) {
			add_action( 'shutdown', array( self::class, 'run' ), 1000 );
		}
		self::$jobs[] = array( $job, $args );
	}

	public static function pending(): int {
		return count( self::$jobs );
	}

	public static function run(): void {
		$jobs       = self::$jobs;
		self::$jobs = array();
		if ( array() === $jobs ) {
			return;
		}
		if ( ! self::hand_off() ) {
			Advanced::log( 'warning', 'The server could not hand off the response; the submission was sent before the visitor got the answer.' );
		}
		foreach ( $jobs as $job ) {
			try {
				call_user_func_array( $job[0], $job[1] );
			} catch ( \Throwable $error ) {
				Advanced::log( 'error', 'A deferred send failed: ' . $error->getMessage() );
			}
		}
	}

	private static function hand_off(): bool {
		if ( ! empty( $GLOBALS['clicksyncr_response_handed_off'] ) ) {
			return true;
		}
		$done = false;
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			self::flush();
			$done = fastcgi_finish_request();
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			self::flush();
			$done = litespeed_finish_request();
		}
		if ( $done ) {
			$GLOBALS['clicksyncr_response_handed_off'] = true;
		}

		return $done;
	}

	private static function flush(): void {
		while ( ob_get_level() > 0 && ob_end_flush() ) {
			continue;
		}
	}
}
