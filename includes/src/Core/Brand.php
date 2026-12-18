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


final class Brand {

	public static function provider(): string {
		return 'MailerLite';
	}

	public static function name(): string {
		return 'ClickSyncr for MailerLite';
	}

	public static function destination(): string {
		return 'group';
	}

	public static function record(): string {
		return 'subscriber';
	}

	public static function version(): string {
		return function_exists( 'syncr_ml_get_version' ) ? (string) syncr_ml_get_version() : '';
	}

	public static function docs_url(): string {
		return 'https://clicksyncr.com/help';
	}

	public static function support_url(): string {
		return 'https://clicksyncr.com/contact';
	}

	public static function review_url(): string {
		return 'https://wordpress.org/support/plugin/clicksyncr-for-mailerlite/reviews';
	}

	public static function upgrade_url(): string {
		return 'https://clicksyncr.com';
	}

	public static function campaign( string $url, string $placement, string $content = '' ): string {
		$args = array(
			'utm_source'   => 'clicksyncr-for-mailerlite',
			'utm_medium'   => 'plugin',
			'utm_campaign' => $placement,
			'utm_content'  => $content,
			'utm_term'     => self::version(),
		);

		$query = http_build_query( array_filter( $args, static fn ( string $v ): bool => '' !== $v ), '', '&', PHP_QUERY_RFC3986 );

		return '' === $query ? $url : $url . ( strpos( $url, '?' ) !== false ? '&' : '?' ) . $query;
	}

	public static function pro_link( string $placement, string $content = '' ): string {
		return '<a href="' . esc_url( self::campaign( self::upgrade_url(), $placement, $content ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'ClickSyncr Pro', 'clicksyncr-for-mailerlite' ) . '</a>';
	}
}
