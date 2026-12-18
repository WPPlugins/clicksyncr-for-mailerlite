<?php
/** @package clicksyncr-for-mailerlite */
declare(strict_types=1);
namespace ClickSyncr\MailerLite\Core;

use ClickSyncr\MailerLite\Admin\PanelHeader;
use ClickSyncr\MailerLite\Admin\PanelRows;
use ClickSyncr\MailerLite\Builders\Adapter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BuilderPanel {

	/**
	 * @param mixed $raw
	 * @return list<array{value:string,label:string}>
	 */
	public static function choices( $raw ): array {
		$options = array();
		foreach ( Val::arr( $raw ) as $choice ) {
			$choice = Val::arr( $choice );
			$label = Val::flat( $choice['label'] ?? $choice['text'] ?? '' );
			$value = Val::flat( $choice['value'] ?? $label );
			if ( '' !== $value ) {
				$options[] = array(
					'value' => $value,
					'label' => '' !== $label ? $label : $value,
				);
			}
		}
		return $options;
	}
	/**
	 * @param mixed $raw
	 * @return array<array-key,mixed>
	 */
	public static function clean( $raw ): array {
		$out = array();
		foreach ( Val::arr( $raw ) as $key => $value ) {
			if ( 1 !== preg_match( '/^[A-Za-z0-9_:\-]{1,64}$/', (string) $key ) ) {
				continue;
			}
			if ( is_array( $value ) ) {
				$out[ $key ] = self::clean( $value );
			} elseif ( is_scalar( $value ) ) {
				$out[ $key ] = sanitize_text_field( (string) $value );
			}
		}
		return $out;
	}

	/**
	 * @param array<array-key,mixed> $values
	 */
	public static function render( Adapter $adapter, int $form_id, array $values, string $name_prefix = 'syncr_ml' ): string {
		$key = $adapter->key( $form_id );
		$fields = $adapter->fields( $form_id );
		$kinds = 'fluentforms' === $adapter->builder()
			? array(
				'email'    => array( 'input_email' ),
				'number'   => array( 'input_number' ),
				'date'     => array( 'input_date', 'input_date_time' ),
				'not_text' => array( 'input_checkbox', 'terms_and_condition', 'gdpr_agreement', 'input_file' ),
			)
			: array(
				'email'    => array( 'email' ),
				'number'   => array( 'number', 'range' ),
				'date'     => array( 'date' ),
				'not_text' => array( 'checkbox', 'consent', 'listcheckbox', 'fileupload' ),
			);
		$values['api_key'] = $key;
		$values['designed_panel'] = true;
		$sections = Panel::describe( '' !== $key ? Catalog::group_options( $key ) : array(), $fields, $values, $form_id, $adapter->builder(), $adapter->consent_kinds(), Panel::rule_targets_for( $key ) );
		$pro_controls = array();
		if ( Edition::pro_active() ) {
			foreach ( $sections as $section ) {
				foreach ( Val::arr( $section['rows'] ?? null ) as $row ) {
					$row = Val::arr( $row );
					$name = Val::str( $row['key'] ?? '' );
					if ( 0 === strpos( $name, 'pro:' ) && empty( $row['locked'] ) ) {
						$pro_controls[ $name ] = Val::str( $row['control'] ?? '' );
					}
				}
			}
		}
		$previous_prefix = PanelRows::$name_prefix;
		PanelRows::$name_prefix = $name_prefix;
		ob_start();
		printf( '<div id="%1$s" class="syncr-panel syncr-panel--designed" data-syncr-panel="%1$s" data-syncr-builder="%2$s" data-syncr-form="%3$d" data-syncr-bridge="%2$s" data-syncr-name-prefix="%4$s" data-syncr-kinds="%5$s" data-syncr-pro-controls="%6$s">', esc_attr( Provider::PANEL_ID ), esc_attr( $adapter->builder() ), (int) $form_id, esc_attr( $name_prefix ), esc_attr( (string) wp_json_encode( $kinds ) ), esc_attr( (string) wp_json_encode( $pro_controls ) ) );
		PanelHeader::output( $key, Val::str( $values['group_id'] ?? '' ) );
		echo '<select id="' . esc_attr( Provider::PANEL_ID ) . '-field-options" hidden aria-hidden="true" tabindex="-1">';
		foreach ( $fields as $id => $field ) {
			printf( '<option value="%s" data-kind="%s"%s>%s</option>', esc_attr( (string) $id ), esc_attr( Val::str( $field['kind'] ?? '' ) ), isset( $field['options'] ) ? ' data-options="' . esc_attr( (string) wp_json_encode( $field['options'] ) ) . '"' : '', esc_html( Val::str( $field['label'] ?? '' ) ) );
		}
		echo '</select>';
		PanelRows::render( $sections, Edition::pro_active() );
		echo '</div>';
		PanelRows::$name_prefix = $previous_prefix;
		return (string) ob_get_clean();
	}

	/**
	 * @param array<array-key,mixed> $before
	 * @param array<array-key,mixed> $after
	 * @return array<array-key,mixed>
	 */
	public static function changed( array $before, array $after ): array {
		$changed = array();
		foreach ( $after as $key => $value ) {
			if ( 'api_key' === $key ) {
				continue;
			}
			$old = $before[ $key ] ?? null;
			if ( 'field_map' === $key ) {
				$normalize = static function ( $rows ): array {
					$out = array();
					foreach ( Val::arr( $rows ) as $row ) {
						$row = Val::arr( $row );
						if ( '' !== Val::str( $row['form'] ?? '' ) ) {
							$out[ Val::str( $row['provider'] ?? '' ) ] = Val::str( $row['form'] );
						}
					}
					ksort( $out );
					return $out;
				};
				if ( $normalize( $old ) === $normalize( $value ) ) {
					continue;
				}
			} elseif ( $old === $value ) {
				continue;
			}
			$changed[ $key ] = $value;
		}
		return $changed;
	}
}
