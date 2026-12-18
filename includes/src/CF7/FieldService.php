<?php
/**
 * @package   clicksyncr-for-mailerlite
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\MailerLite\CF7;

use ClickSyncr\MailerLite\Core\Val;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class FieldService {

	/**
	 * @return list<array{id:string,label:string,type:string}>
	 */
	public static function get_form_fields( int $form_id ): array {
		if ( ! function_exists( 'wpcf7_contact_form' ) ) {
			return array();
		}

		$contact_form = \wpcf7_contact_form( $form_id );
		if ( ! $contact_form ) {
			return array();
		}

		$fields = array();
		foreach ( $contact_form->scan_form_tags() as $tag ) {
			if ( ! $tag instanceof \WPCF7_FormTag ) {
				continue;
			}
			$name     = Val::str( $tag->name );
			$basetype = Val::str( $tag->basetype );
			if ( '' === $name || in_array( Val::str( $tag->type ), array( 'submit', 'hidden', 'recaptcha' ), true ) ) {
				continue;
			}
			$fields[] = array(
				'id'    => $name,
				'label' => self::format_field_label( $name, $basetype ),
				'type'  => $basetype,
			);
		}

		return $fields;
	}

	private static function format_field_label( string $name, string $type ): string {
		$label = ucwords( str_replace( array( '_', '-' ), ' ', $name ) );

		return sprintf( '%s (%s)', $label, self::get_type_label( $type ) );
	}

	private static function get_type_label( string $type ): string {
		$type_labels = array(
			'text'       => __( 'Text', 'clicksyncr-for-mailerlite' ),
			'email'      => __( 'Email', 'clicksyncr-for-mailerlite' ),
			'tel'        => __( 'Phone', 'clicksyncr-for-mailerlite' ),
			'url'        => __( 'URL', 'clicksyncr-for-mailerlite' ),
			'number'     => __( 'Number', 'clicksyncr-for-mailerlite' ),
			'date'       => __( 'Date', 'clicksyncr-for-mailerlite' ),
			'textarea'   => __( 'Textarea', 'clicksyncr-for-mailerlite' ),
			'select'     => __( 'Select', 'clicksyncr-for-mailerlite' ),
			'checkbox'   => __( 'Checkbox', 'clicksyncr-for-mailerlite' ),
			'radio'      => __( 'Radio', 'clicksyncr-for-mailerlite' ),
			'acceptance' => __( 'Acceptance', 'clicksyncr-for-mailerlite' ),
			'quiz'       => __( 'Quiz', 'clicksyncr-for-mailerlite' ),
			'file'       => __( 'File', 'clicksyncr-for-mailerlite' ),
		);

		$type = str_replace( '*', '', $type );

		return $type_labels[ $type ] ?? ucfirst( $type );
	}

	/**
	 * @return list<array{id:string,label:string,type:string}>
	 */
	public static function get_email_fields( int $form_id ): array {
		return array_values(
			array_filter(
				self::get_form_fields( $form_id ),
				static fn ( array $field ): bool => 'email' === $field['type']
			)
		);
	}
}
