<?php
/** @package clicksyncr-for-mailerlite */
declare(strict_types=1);
namespace ClickSyncr\MailerLite\Signals;

use ClickSyncr\MailerLite\Core\Builder;
use ClickSyncr\MailerLite\Core\Credentials;
use ClickSyncr\MailerLite\Builders\WPForms;
defined( 'ABSPATH' ) || exit;

final class BuilderSnapshot {
	public const LIMIT = 100;

	/**
	 * @param array<string,array{last_ok_at:int}> $stats
	 * @return array{features:list<array<string,mixed>>,forms:array<string,mixed>,complete:bool,configured:int,active:int,mapping:int,credential:int,consent:int}
	 */
	public static function collect( array $stats ): array {
		$out      = array(
			'features'   => array(),
			'configured' => 0,
			'active'     => 0,
			'mapping'    => 0,
			'credential' => 0,
			'consent'    => 0,
		);
		$states   = array();
		$samples  = array();
		$total    = 0;
		$complete = true;
		foreach ( ObservationContract::BUILDERS as $builder ) {
			$state = array(
				'builder' => $builder,
				'status'  => 'unavailable',
			);
			try {
				if ( ! Builder::is_active( $builder ) ) {
					throw new \RuntimeException( 'Builder unavailable.' ); }
				$ids = self::ids( $builder );
				if ( count( $ids ) > self::LIMIT ) {
					$state['status'] = 'truncated';
					throw new \RuntimeException( 'Builder truncated.' ); }
				$class      = Builder::adapter( $builder );
				$adapter    = new $class();
				$rows       = array();
				$configured = 0;
				$active     = 0;
				$mapping    = 0;
				$credential = 0;
				$consent    = 0;
				foreach ( $ids as $id ) {
					$row         = self::form( $adapter, $builder, $id );
					$configured += $row['has_destination'] ? 1 : 0;
					$active     += $row['has_destination'] && ( $stats[ $builder . ':' . $id ]['last_ok_at'] ?? 0 ) >= time() - DAY_IN_SECONDS ? 1 : 0;
					$mapping    += $row['has_destination'] ? $row['mapping_count'] : 0;
					$credential += $row['has_credential'] ? 1 : 0;
					$consent    += $row['required_consent'] ? 1 : 0;
					$rows[]      = $row;
				}
				$state             = array(
					'builder'          => $builder,
					'status'           => 'complete',
					'observed_forms'   => count( $ids ),
					'configured_forms' => $configured,
				);
				$out['features'][] = array(
					'slug'             => 'builder_' . $builder,
					'configured_units' => $configured,
					'source'           => 'lite_config',
				);
				foreach ( array( 'configured', 'active', 'mapping', 'credential', 'consent' ) as $key ) {
					$out[ $key ] += $$key; }
				$total              += count( $ids );
				$samples[ $builder ] = $rows;
			} catch ( \Throwable $error ) {
				$complete = false; }
			$states[] = $state;
		}
		$details  = array();
		$position = 0;
		do {
			$added = false;
			foreach ( ObservationContract::BUILDERS as $builder ) {
				if ( isset( $samples[ $builder ][ $position ] ) && count( $details ) < 50 ) {
					$details[] = $samples[ $builder ][ $position ];
					$added     = true; }
			}
			++$position;
			$detail_count = count( $details );
		} while ( $added && $detail_count < 50 );
		$out['forms'] = array(
			'builders'           => $states,
			'processed_forms'    => $total,
			'forms_with_lists'   => $out['configured'],
			'forms_with_api'     => $out['credential'],
			'forms_with_consent' => $out['consent'],
			'forms_detail'       => array(
				'items'          => $details,
				'reported_total' => $total,
				'truncated'      => $total > count( $details ),
			),
			'forms_truncated'    => ! $complete,
		);
		if ( $complete ) {
			$out['forms']['total_forms'] = $total; }
		$out['complete'] = $complete;
		return $out;
	}

	/** @return list<int> */
	private static function ids( string $builder ): array {
		global $wpdb;
		$posts  = array(
			'cf7'        => 'wpcf7_contact_form',
			'wpforms'    => 'wpforms',
			'forminator' => 'forminator_forms',
		);
		$tables = array(
			'fluentforms' => 'fluentform_forms',
			'ninjaforms'  => 'nf3_forms',
			'formidable'  => 'frm_forms',
		);
		if ( isset( $posts[ $builder ] ) ) {
			$query = new \WP_Query(
				array(
					'post_type'              => $posts[ $builder ],
					'post_status'            => array_values( get_post_stati() ),
					'posts_per_page'         => self::LIMIT + 1,
					'orderby'                => 'ID',
					'order'                  => 'ASC',
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- Inventory must include saved forms across languages, not only the visitor's filtered view.
					'suppress_filters'       => true,
					'cache_results'          => false,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);
			$rows  = $query->posts;
		} elseif ( isset( $tables[ $builder ] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded custom-table inventory must observe current IDs without a cross-builder cache invalidation contract.
			$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i ORDER BY id ASC LIMIT %d', $wpdb->prefix . $tables[ $builder ], self::LIMIT + 1 ) );
		} else {
			$native = \GFAPI::get_forms();
			if ( ! is_array( $native ) ) {
				throw new \RuntimeException( 'Forms unavailable.' ); }
			$rows = array();
			foreach ( $native as $form ) {
				if ( ! is_array( $form ) || ! isset( $form['id'] ) ) {
					throw new \RuntimeException( 'Forms unavailable.' );
				} $rows[] = $form['id']; }
		}
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			throw new \RuntimeException( 'Forms unavailable.' ); }
		$ids = array();
		foreach ( $rows as $id ) {
			if ( ! is_scalar( $id ) || ! ctype_digit( (string) $id ) || (int) $id < 1 || isset( $ids[ (int) $id ] ) ) {
				throw new \RuntimeException( 'Form identity unavailable.' ); }
			$ids[ (int) $id ] = (int) $id;
		}
		sort( $ids, SORT_NUMERIC );
		return $ids;
	}

	/**
	 * @param \ClickSyncr\MailerLite\Builders\Adapter $adapter
	 * @return array{builder:string,form_id_sha256:string,field_count:int,mapping_count:int,has_destination:bool,has_credential:bool,required_consent:bool,fields:array<string,mixed>}
	 */
	private static function form( $adapter, string $builder, int $id ): array {
		global $wpdb;
		if ( 'wpforms' === $builder ) {
			$post = get_post( $id );
			if ( ! $post instanceof \WP_Post || 'wpforms' !== $post->post_type ) {
				throw new \RuntimeException( 'Form unavailable.' );
			}
			$saved = $post->post_content;
			if ( ! is_string( $saved ) || ! empty( $wpdb->last_error ) ) {
				throw new \RuntimeException( 'Form unavailable.' ); }
			$data = json_decode( $saved, true );
			if ( ! is_array( $data ) || ! isset( $data['settings'], $data['fields'] ) || ! is_array( $data['settings'] ) || ! is_array( $data['fields'] ) ) {
				throw new \RuntimeException( 'Form unavailable.' ); }
			self::strings( $data['settings'], array( 'syncr_ml_group_id', 'syncr_ml_api_key', 'syncr_ml_consent_field' ), 'syncr_ml_map_' );
			$values = WPForms::values_from( $data );
			$fields = array();
			foreach ( $data['fields'] as $key => $field ) {
				if ( ! is_array( $field ) ) {
					throw new \RuntimeException( 'Fields unavailable.' );
				} $fields[ $key ] = array( 'kind' => $field['type'] ?? '' ); }
			$key = Credentials::resolve( is_string( $values['api_key'] ?? null ) ? $values['api_key'] : '' );
		} elseif ( 'fluentforms' === $builder ) {
			$native = self::fluent( $id );
			$values = $native['values'];
			$fields = $native['fields'];
			$key    = $adapter->key( $id );
		} else {
			$native = self::native( $builder, $id );
			$values = $native['values'];
			$fields = $native['fields'];
			$own    = $values['api_key'] ?? '';
			if ( ! is_string( $own ) ) {
				throw new \RuntimeException( 'Credential unavailable.' );
			}
			if ( '' === $own && in_array( $builder, array( 'gravity', 'ninjaforms', 'formidable' ), true ) ) {
				$own = Credentials::stored( $builder, $id ); }
			$key = Credentials::resolve( $own );
		}
		if ( ! is_array( $values ) || ! is_array( $fields ) || ! is_string( $key ) || ! empty( $wpdb->last_error ) ) {
			throw new \RuntimeException( 'Form unavailable.' ); }
		$types = array();
		foreach ( $fields as $field_id => $field ) {
			if ( ! is_array( $field ) ) {
				throw new \RuntimeException( 'Field unavailable.' ); }
			if ( 0 === strpos( (string) $field_id, '_syncr:' ) || 'context' === ( $field['kind'] ?? null ) ) {
				continue; }
			if ( ! is_string( $field['kind'] ?? null ) ) {
				throw new \RuntimeException( 'Field unavailable.' ); }
			$types[] = array( 'type' => self::field_type( $builder, $field['kind'] ) );
		}
		$map = $values['field_map'] ?? array();
		if ( ! is_array( $map ) ) {
			throw new \RuntimeException( 'Mappings unavailable.' ); }
		$mapping = 0;
		foreach ( $map as $row ) {
			if ( is_array( $row ) && isset( $row['form'] ) && is_string( $row['form'] ) && '' !== $row['form'] ) {
				++$mapping; }
		}
		return array(
			'builder'          => $builder,
			'form_id_sha256'   => hash_hmac( 'sha256', 'clicksyncr-for-mailerlite|' . $builder . '|' . $id, wp_salt( 'auth' ) ),
			'field_count'      => count( $types ),
			'mapping_count'    => $mapping,
			'has_destination'  => is_string( $values['group_id'] ?? null ) && '' !== $values['group_id'],
			'has_credential'   => '' !== trim( $key ),
			'required_consent' => is_string( $values['consent_field'] ?? null ) && '' !== $values['consent_field'],
			'fields'           => array(
				'items'          => array_slice( $types, 0, 30 ),
				'reported_total' => count( $types ),
				'truncated'      => count( $types ) > 30,
			),
		);
	}
	private static function field_type( string $builder, string $kind ): string {
		$aliases = array(
			'fluentforms' => array(
				'input_text'     => 'text',
				'input_email'    => 'email',
				'input_number'   => 'number',
				'input_radio'    => 'radio',
				'input_checkbox' => 'checkbox',
				'input_url'      => 'url',
			),
			'ninjaforms'  => array(
				'textbox'      => 'text',
				'listselect'   => 'select',
				'listcheckbox' => 'checkbox',
				'listradio'    => 'radio',
			),
		);
		$kind    = $aliases[ $builder ][ $kind ] ?? $kind;
		return in_array( $kind, ObservationContract::field_types(), true ) ? $kind : 'other';
	}

	/**
	 * @param mixed $raw
	 * @return array<mixed>
	 */
	private static function array_value( $raw ): array {
		global $wpdb;
		if ( ! is_array( $raw ) || ! empty( $wpdb->last_error ) ) {
			throw new \RuntimeException( 'Native data unavailable.' ); }
		return $raw;
	}

	/**
	 * @param mixed $raw
	 * @return array<mixed>
	 */
	private static function json_value( $raw ): array {
		if ( ! is_string( $raw ) ) {
			throw new \RuntimeException( 'Native JSON unavailable.' ); }
		$decoded = json_decode( $raw, true );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			throw new \RuntimeException( 'Native JSON unavailable.' ); }
		return self::array_value( $decoded );
	}

	/** @return array{values:array<string,mixed>,fields:array<string,mixed>} */
	private static function fluent( int $id ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read fresh raw JSON and the first saved feed; the helper decodes and caches metadata.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, value FROM %i WHERE form_id = %d AND meta_key = %s ORDER BY id ASC LIMIT 1', $wpdb->prefix . 'fluentform_form_meta', $id, \ClickSyncr\MailerLite\Builders\FluentForms::FEEDS ), ARRAY_A );
		if ( ! empty( $wpdb->last_error ) ) {
			throw new \RuntimeException( 'Feed unavailable.' ); }
		$feed = null === $row ? array() : self::json_value( self::array_value( $row )['value'] ?? null );
		foreach ( array( 'list_id', 'consent_field', 'fieldEmailAddress' ) as $name ) {
			if ( array_key_exists( $name, $feed ) && ! is_string( $feed[ $name ] ) ) {
				throw new \RuntimeException( 'Feed unavailable.' ); }
		}
		if ( array_key_exists( 'merge_fields', $feed ) ) {
			foreach ( self::array_value( $feed['merge_fields'] ) as $value ) {
				if ( ! is_string( $value ) ) {
					throw new \RuntimeException( 'Feed unavailable.' ); }
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh raw custom-table JSON preserves missing and malformed form detection without stale snapshots.
		$data   = self::json_value( $wpdb->get_var( $wpdb->prepare( 'SELECT form_fields FROM %i WHERE id = %d', $wpdb->prefix . 'fluentform_forms', $id ) ) );
		$fields = array();
		self::fluent_fields( self::array_value( $data['fields'] ?? null ), $fields );
		return array(
			'values' => \ClickSyncr\MailerLite\Builders\FluentForms::values_from( $feed ),
			'fields' => $fields,
		);
	}

	/**
	 * @param array<mixed> $fields
	 * @param array<string,mixed> $out
	 */
	private static function fluent_fields( array $fields, array &$out, int $depth = 0 ): void {
		if ( $depth > 20 ) {
			throw new \RuntimeException( 'Fields unavailable.' ); }
		foreach ( $fields as $field ) {
			$field   = self::array_value( $field );
			$element = $field['element'] ?? null;
			if ( ! is_string( $element ) ) {
				throw new \RuntimeException( 'Field unavailable.' ); }
			if ( 'container' === $element ) {
				foreach ( self::array_value( $field['columns'] ?? null ) as $column ) {
					self::fluent_fields( self::array_value( self::array_value( $column )['fields'] ?? null ), $out, $depth + 1 );
				}
				continue;
			}
			$attributes = self::array_value( $field['attributes'] ?? array() );
			$name       = $attributes['name'] ?? '';
			if ( ! is_string( $name ) ) {
				throw new \RuntimeException( 'Field unavailable.' ); }
			if ( '' === $name || in_array( $element, array( 'custom_submit_button', 'custom_html', 'section_break', 'shortcode', 'recaptcha', 'hcaptcha', 'turnstile', 'form_step' ), true ) ) {
				continue; }
			$out[ $name ] = array( 'kind' => $element );
			foreach ( self::array_value( $field['fields'] ?? array() ) as $child ) {
				$child            = self::array_value( $child );
				$child_attributes = self::array_value( $child['attributes'] ?? array() );
				$child_name       = $child_attributes['name'] ?? '';
				$settings         = self::array_value( $child['settings'] ?? array() );
				if ( ! is_string( $child_name ) ) {
					throw new \RuntimeException( 'Field unavailable.' ); }
				if ( '' === $child_name || false === ( $settings['visible'] ?? true ) ) {
					continue; }
				$child_attributes['name'] = $name . '.' . $child_name;
				$child['attributes']      = $child_attributes;
				self::fluent_fields( array( $child ), $out, $depth + 1 );
			}
		}
	}

	/**
	 * @param array<mixed> $raw
	 * @param list<string> $names
	 */
	private static function strings( array $raw, array $names, string $prefix = '' ): void {
		foreach ( $raw as $name => $value ) {
			if ( ( in_array( $name, $names, true ) || ( '' !== $prefix && 0 === strpos( (string) $name, $prefix ) ) ) && ! is_string( $value ) ) {
				throw new \RuntimeException( 'Setting unavailable.' ); }
		}
	}

	/**
	 * @param array<string,mixed> $out
	 * @param mixed $id
	 * @param mixed $kind
	 * @param list<string> $excluded
	 */
	private static function field( array &$out, $id, $kind, array $excluded = array() ): void {
		if ( ! is_scalar( $id ) || is_bool( $id ) || ! is_string( $kind ) ) {
			throw new \RuntimeException( 'Field unavailable.' ); }
		if ( '' !== (string) $id && ! in_array( $kind, $excluded, true ) ) {
			$out[ (string) $id ] = array( 'kind' => $kind ); }
	}

	/** @return array{values:array<string,mixed>,fields:array<string,mixed>} */
	private static function native( string $builder, int $id ): array {
		$fields = array();
		$raw    = array();
		if ( 'cf7' === $builder ) {
			$form = \WPCF7_ContactForm::get_instance( $id );
			if ( ! $form instanceof \WPCF7_ContactForm ) {
				throw new \RuntimeException( 'Form unavailable.' ); }
			foreach ( self::array_value( $form->scan_form_tags() ) as $tag ) {
				if ( ! $tag instanceof \WPCF7_FormTag ) {
					throw new \RuntimeException( 'Field unavailable.' ); }
				self::field( $fields, $tag->name, $tag->basetype, array( 'submit', 'hidden', 'recaptcha' ) );
			}
			$raw = \ClickSyncr\MailerLite\Core\Settings::get_all( $id );
			self::strings( $raw, array( 'api_key', 'group_id', 'consent_field' ) );
			$map = array();
			foreach ( self::array_value( $raw['field_map'] ?? null ) as $row ) {
				$row = self::array_value( $row );
				self::strings( $row, array( 'ml_field', 'cf7_field' ) );
				$provider = \ClickSyncr\MailerLite\Core\Val::str( $row['ml_field'] ?? '' );
				if ( '' !== $provider ) {
					$map[] = array(
						'provider' => $provider,
						'form'     => $row['cf7_field'] ?? '',
					); }
			}
			$values = array(
				'api_key'       => $raw['api_key'] ?? '',
				'group_id'      => $raw['group_id'] ?? '',
				'consent_field' => $raw['consent_field'] ?? '',
				'field_map'     => $map,
			);
		} elseif ( 'gravity' === $builder ) {
			$feeds = \GFAPI::get_feeds( null, $id, \ClickSyncr\MailerLite\Builders\GravityFeed::SLUG );
			global $wpdb;
			if ( $feeds instanceof \WP_Error && array( 'not_found' ) === $feeds->get_error_codes() && empty( $wpdb->last_error ) ) {
				$feeds = array(); }
			$feeds = self::array_value( $feeds );
			if ( $feeds ) {
				$raw = self::array_value( self::array_value( reset( $feeds ) )['meta'] ?? null ); }
			self::strings( $raw, array( 'ml_group', 'consent_field' ), 'clicksyncr_map_' );
			$values = \ClickSyncr\MailerLite\Builders\Gravity::values_from( $raw );
			$form   = self::array_value( \GFAPI::get_form( $id ) );
			foreach ( self::array_value( $form['fields'] ?? null ) as $field ) {
				if ( ! is_object( $field ) || ! is_string( $field->type ?? null ) ) {
					throw new \RuntimeException( 'Field unavailable.' ); }
				if ( in_array( $field->type, array( 'checkbox', 'consent' ), true ) ) {
					foreach ( self::array_value( $field->inputs ?? array() ) as $input ) {
						$input    = self::array_value( $input );
						$input_id = $input['id'] ?? '';
						if ( ! is_scalar( $input_id ) ) {
							throw new \RuntimeException( 'Field unavailable.' ); }
						if ( 'consent' !== $field->type || '.1' === substr( (string) $input_id, -2 ) ) {
							self::field( $fields, $input_id, $field->type ); }
					}
				} else {
					self::field( $fields, $field->id ?? '', $field->type ); }
			}
		} elseif ( 'formidable' === $builder ) {
			$actions = self::array_value( \FrmFormAction::get_action_for_form( $id, \ClickSyncr\MailerLite\Builders\Formidable::SLUG ) );
			if ( $actions ) {
				$action = reset( $actions );
				if ( ! is_object( $action ) ) {
					throw new \RuntimeException( 'Action unavailable.' ); }
				$raw = self::array_value( $action->post_content ?? null );
			}
			self::strings( $raw, array( 'api_key', 'group_id', 'consent_field', 'email_field' ), 'map_' );
			$values = \ClickSyncr\MailerLite\Builders\Formidable::values_from( $raw );
			foreach ( self::array_value( \FrmField::get_all_for_form( $id ) ) as $field ) {
				$row = is_object( $field ) ? get_object_vars( $field ) : self::array_value( $field );
				self::field( $fields, $row['id'] ?? '', $row['type'] ?? null, array( 'submit', 'html', 'divider', 'break', 'captcha', 'end_divider', 'summary' ) );
			}
		} elseif ( 'ninjaforms' === $builder ) {
			$form = Ninja_Forms()->form( $id );
			foreach ( self::array_value( $form->get_actions() ) as $action ) {
				if ( ! is_object( $action ) || ! method_exists( $action, 'get_setting' ) || ! method_exists( $action, 'get_settings' ) ) {
					throw new \RuntimeException( 'Action unavailable.' ); }
				if ( \ClickSyncr\MailerLite\Builders\NinjaForms::ACTION === $action->get_setting( 'type' ) ) {
					$raw = self::array_value( $action->get_settings() );
					break; }
			}
			self::strings( $raw, array( 'csml_group_id', 'csml_consent_field' ), 'csml_map_' );
			$values = \ClickSyncr\MailerLite\Builders\NinjaForms::values_from( $raw );
			foreach ( self::array_value( $form->get_fields() ) as $field ) {
				if ( ! is_object( $field ) || ! method_exists( $field, 'get_setting' ) ) {
					throw new \RuntimeException( 'Field unavailable.' ); }
				self::field( $fields, $field->get_setting( 'key' ), $field->get_setting( 'type' ), array( 'submit', 'html', 'hr', 'recaptcha', 'spam', 'hidden' ) );
			}
		} elseif ( 'forminator' === $builder ) {
			$meta     = self::array_value( get_post_meta( $id ) );
			$plain    = array();
			$selected = null;
			foreach ( array_keys( $meta ) as $name ) {
				if ( 0 !== strpos( $name, \ClickSyncr\MailerLite\Builders\Forminator::META ) ) {
					continue; }
				$settings = self::array_value( get_post_meta( $id, $name, true ) );
				if ( \ClickSyncr\MailerLite\Builders\Forminator::META === $name ) {
					$plain = $settings; } elseif ( null === $selected ) {
					$selected = $settings; }
			}
			$raw = null === $selected ? $plain : $selected + $plain;
			self::strings( $raw, array( 'api_key', 'ml_group', 'ml_group', 'group_id', 'consent_field', 'email_field' ) );
			if ( array_key_exists( 'fields_map', $raw ) ) {
				foreach ( self::array_value( $raw['fields_map'] ) as $value ) {
					if ( ! is_string( $value ) ) {
						throw new \RuntimeException( 'Mapping unavailable.' ); }
				}
			}
			$values = \ClickSyncr\MailerLite\Builders\Forminator::values_from( $raw );
			foreach ( self::array_value( \Forminator_API::get_form_fields( $id ) ) as $field ) {
				if ( ! is_object( $field ) || ! method_exists( $field, '__get' ) ) {
					throw new \RuntimeException( 'Field unavailable.' ); }
				self::field( $fields, $field->slug ?? '', $field->__get( 'type' ), array( 'html', 'section', 'page-break', 'captcha', 'hidden', 'submit' ) );
			}
		} else {
			throw new \RuntimeException( 'Builder unavailable.' ); }
		return array(
			'values' => $values,
			'fields' => $fields,
		);
	}
}
