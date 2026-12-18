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


final class Edition {

	public static function pro_installed(): bool {
		return defined( 'SYNCR_PRO_VER' );
	}

	public static function pro_version(): string {
		return defined( 'SYNCR_PRO_VER' ) ? (string) SYNCR_PRO_VER : '';
	}

	public static function pro_active(): bool {
		return (bool) apply_filters( 'clicksyncr_ml_pro_active', false );
	}

	/**
	 * @return array{summary:string,url:string}|array{}
	 */
	public static function pro_form_summary( int $form_id ): array {
		$answer = apply_filters( 'clicksyncr_ml_pro_form_summary', array(), $form_id, 'cf7' );
		if ( ! is_array( $answer ) ) {
			return array();
		}
		$summary = isset( $answer['summary'] ) && is_string( $answer['summary'] ) ? $answer['summary'] : '';
		$url     = isset( $answer['url'] ) && is_string( $answer['url'] ) ? $answer['url'] : '';

		return '' === $summary ? array() : array(
			'summary' => $summary,
			'url'     => $url,
		);
	}
}
