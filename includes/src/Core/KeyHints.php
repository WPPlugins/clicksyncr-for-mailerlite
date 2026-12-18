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


final class KeyHints {

	/**
	 * @return list<array{option:string,path:string,source:string,prefix:string}>
	 */
	public static function hints(): array {
		$out = array();
		foreach ( array_filter( array_map( 'trim', explode( ';', Provider::KEY_HINTS ) ) ) as $hint ) {
			$parts = array_map( 'trim', explode( '|', $hint ) );
			$where = explode( '.', $parts[0], 2 );
			if ( '' === $where[0] ) {
				continue;
			}
			$out[] = array(
				'option' => $where[0],
				'path'   => $where[1] ?? '',
				'source' => Val::str_or( $parts[1] ?? '', $where[0] ),
				'prefix' => $parts[2] ?? '',
			);
		}

		return $out;
	}

	/**
	 * @return array{source:string,key:string}|null
	 */
	public static function found(): ?array {
		if ( ! current_user_can( 'manage_options' ) ) {
			return null;
		}
		foreach ( self::hints() as $hint ) {
			$value = get_option( $hint['option'] );
			if ( '' !== $hint['path'] ) {
				$value = Val::arr( $value )[ $hint['path'] ] ?? '';
			}
			$key = is_string( $value ) ? trim( $value ) : '';
			if ( '' === $key || strlen( $key ) < 8 || ( '' !== $hint['prefix'] && strncmp( $key, $hint['prefix'], strlen( $hint['prefix'] ) ) !== 0 ) ) {
				continue;
			}

			return array(
				'source' => $hint['source'],
				'key'    => $key,
			);
		}

		return null;
	}

	public static function line( bool $has_key ): string {
		if ( $has_key ) {
			return '';
		}
		$found = self::found();
		if ( null === $found ) {
			return '';
		}

		return '<p class="description syncr-found-key" id="' . esc_attr( Provider::PANEL_ID ) . '-found-key">'
			/* translators: 1: provider name, 2: the plugin that saved the key */
			. esc_html( sprintf( __( 'A %1$s key saved by %2$s is already on this site.', 'clicksyncr-for-mailerlite' ), Provider::label(), $found['source'] ) )
			. ' <button type="button" class="button-link" data-syncr-found-key="1">' . esc_html__( 'Use it', 'clicksyncr-for-mailerlite' ) . '</button></p>';
	}
}
