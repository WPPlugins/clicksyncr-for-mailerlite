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


final class Panel {

	public const CONTROLS = array( 'text', 'password', 'select', 'multiselect', 'checkbox', 'checklist', 'field', 'mapping', 'pair', 'rules', 'html' );

	/**
	 * @param array<string,string> $destinations id => label, from the catalog
	 * @param array<string,array<array-key,mixed>> $fields form field descriptors
	 * @param list<string> $consent_kinds
	 * @param list<array<string,string>> $targets
	 * @param array<array-key,mixed>  $values       stored values by storage key
	 * @return list<array<array-key,mixed>>
	 */
	public static function describe( array $destinations, array $fields, array $values, int $form_id = 0, string $builder = '', array $consent_kinds = array( 'acceptance', 'checkbox', 'radio' ), array $targets = array() ): array {
		$d = Provider::destination();
		$r = Provider::record();
		\ClickSyncr\MailerLite\Admin\PanelRows::$builder = $builder;

		$label  = Provider::label();
		$plural = Provider::destination( true );

		$consent_stored = Val::str( $values['consent_field'] ?? '' );
		$consent_note   = ConsentField::refusal( $builder, $form_id );
		if ( '' === $consent_note && ConsentField::unfit( $fields, $consent_kinds, $consent_stored ) ) {
			$consent_note = ConsentField::message();
		}
		$consent_warn = '' !== $consent_note;

		$sections = array(
			array(

				'id'     => 'connect',
				'title'  => Provider::key_label(),
				'intent' => '',
				'rows'   => array(
					self::row( 'connection', Provider::key_label(), '', 'password', 'api_key', '' ),
				),
			),
			array(
				'id'     => 'destinations',
				/* translators: 1: plural destination noun, 2: record noun */
				'title'  => sprintf( __( '%1$s for every %2$s', 'clicksyncr-for-mailerlite' ), ucfirst( $plural ), $r ),
				/* translators: 1: record noun, 2: provider name, 3: destination noun, 4: plural destination noun */
				'intent' => Edition::pro_active() ? sprintf( __( 'Choose the main %3$s for each %1$s sent to %2$s, then tick any other %4$s to add them to as well.', 'clicksyncr-for-mailerlite' ), $r, $label, $d, $plural ) : sprintf( __( 'Choose the %3$s this form adds each %1$s to in %2$s.', 'clicksyncr-for-mailerlite' ), $r, $label, $d ),
				'rows'   => array(
					self::row( 'destination', ucfirst( $d ), self::destination_hint( count( $destinations ) ), 'select', 'group_id', '', array( 'options' => $destinations ) ),
					self::row(
						'destination_extra',
						__( 'Also add to', 'clicksyncr-for-mailerlite' ),
						'',
						'checklist',
						'pro:destinations',
						array(),
						array(
							'options' => $destinations,
							'pro'     => true,
							'when'    => 'multi_destination',
						)
					),
					/* translators: 1: record noun, 2: plural destination noun */
					self::row(
						'destination_rules',
						sprintf( /* translators: 1: record noun, 2: plural destination noun */ __( 'Add each %1$s to %2$s based on form answers', 'clicksyncr-for-mailerlite' ), $r, $plural ),
						sprintf( /* translators: 1: record noun, 2: plural destination noun */ __( 'Optional. A %1$s can match more than one rule. %2$s selected above are always added.', 'clicksyncr-for-mailerlite' ), $r, ucfirst( $plural ) ),
						'rules',
						'pro:destination_rules',
						array(),
						array(
							'targets' => $targets,
							'options' => $destinations,
							'fields'  => $fields,
							'pro'     => true,
							'when'    => 'multi_destination',
						)
					),
				),
			),
			array(
				'id'     => 'fields',
				/* translators: %s: provider name */
				'title'  => sprintf( __( 'Map %s fields', 'clicksyncr-for-mailerlite' ), $label ),
				/* translators: %s: provider name */
				'intent' => sprintf( __( 'Match each %s field to a form field. Email address mapping is required.', 'clicksyncr-for-mailerlite' ), $label ),
				'rows'   => array(
					self::row( 'mapping', __( 'Fields', 'clicksyncr-for-mailerlite' ), '', 'mapping', 'field_map', array(), array( 'fields' => $fields ) ),
				),
			),
			array(
				'id'     => 'subscribers',
				'title'  => __( 'Subscription and consent', 'clicksyncr-for-mailerlite' ),
				/* translators: 1: record noun, 2: provider name */
				'intent' => sprintf( __( 'How each %1$s is added to %2$s, and what counts as consent.', 'clicksyncr-for-mailerlite' ), $r, $label ),
				'rows'   => array_values(
					array_filter(
						array(
							/* translators: %s: provider name */
							'' === self::kept_state() ? null : self::row(
								'consent_gate',
								sprintf( /* translators: %s: provider name */ __( 'Send to %s', 'clicksyncr-for-mailerlite' ), $label ),
								sprintf( /* translators: 1: provider name, 2: the provider's state for a kept contact */ __( 'With a consent field chosen, an unticked submission is saved in %1$s as %2$s, or not sent.', 'clicksyncr-for-mailerlite' ), $label, self::kept_state() ),
								'select',
								'pro:consent_gate',
								'none',
								array(
									'options' => array(
										'none'     => __( 'Every valid form submission', 'clicksyncr-for-mailerlite' ),
										'required' => __( 'Only when the consent field is ticked', 'clicksyncr-for-mailerlite' ),
									),
									'pro'     => true,
									'sub'     => __( 'Form submission rule', 'clicksyncr-for-mailerlite' ),
								)
							),
							self::row(
								'consent',
								__( 'Consent field', 'clicksyncr-for-mailerlite' ),
								$consent_warn ? $consent_note : StatusPanel::consent_description(),
								'field',
								'consent_field',
								'',
								array(
									'fields'      => ConsentField::offered( $fields, $consent_kinds, $consent_stored ),
									'kinds'       => $consent_kinds,
									'sub'         => __( 'Form field', 'clicksyncr-for-mailerlite' ),
									'placeholder' => __( 'Choose a consent field', 'clicksyncr-for-mailerlite' ),
									'warning'     => $consent_warn,
									'gate'        => array(
										'builder' => $builder,
										'form_id' => $form_id,
									),
								)
							),

							'' === self::confirmation_setting() ? null : self::row(
								'confirmation',
								sprintf( /* translators: %s: provider name */ __( 'Confirmation in %s', 'clicksyncr-for-mailerlite' ), $label ),
								self::confirmation_note(),
								'html',
								'confirmation_note',
								'',
								array(
									'sub'  => __( 'Provider setting', 'clicksyncr-for-mailerlite' ),
									'html' => self::managed_html(),
								)
							),
							/* translators: %s: record noun */
							self::row(
								'status',
								ucfirst( sprintf( /* translators: %s: record noun */ __( '%s status', 'clicksyncr-for-mailerlite' ), $r ) ),
								self::status_explanation(),
								'select',
								'status_preference',
								'active',
								array(
									'options' => StatusPanel::status_options_for( null ),
									'when'    => 'status_choice',
									'sub'     => __( 'Status after submission', 'clicksyncr-for-mailerlite' ),
								)
							),
							/* translators: %s: provider name */
							self::row(
								'existing',
								sprintf( /* translators: %s: provider name */ __( 'Already in %s', 'clicksyncr-for-mailerlite' ), $label ),
								'',
								'select',
								'pro:update_policy',
								'default',
								array(
									'pro'  => true,
									'when' => 'exists_lookup',
									'sub'  => __( 'Update policy', 'clicksyncr-for-mailerlite' ),
								)
							),
							self::row(
								'tags',
								__( 'Tags', 'clicksyncr-for-mailerlite' ),
								__( 'Comma-separated, up to 10 tags of 64 characters each. Applied to everyone this form adds.', 'clicksyncr-for-mailerlite' ),
								'text',
								'pro:tags',
								'',
								array(
									'pro'  => true,
									'when' => 'tags',
									'sub'  => __( 'Applied on submit', 'clicksyncr-for-mailerlite' ),
								)
							),
						)
					)
				),
			),
			array(
				'id'     => 'conditions',
				'title'  => __( 'Conditions', 'clicksyncr-for-mailerlite' ),
				'intent' => __( 'Add people only when the submission matches. With no conditions, everyone who submits is added.', 'clicksyncr-for-mailerlite' ),
				'rows'   => array(
					self::row(
						'conditions',
						__( 'Only add when', 'clicksyncr-for-mailerlite' ),
						'',
						'html',
						'pro:conditions',
						array(),
						array(
							'pro'    => true,
							'fields' => $fields,
							'sub'    => __( 'Conditions', 'clicksyncr-for-mailerlite' ),
						)
					),
					self::row(
						'destination_route',
						__( 'When they match', 'clicksyncr-for-mailerlite' ),
						/* translators: %s: destination noun */
						sprintf( __( 'Overrides the %s chosen above, for matching submissions only.', 'clicksyncr-for-mailerlite' ), $d ),
						'select',
						'pro:route_group',
						'',
						array(
							'options' => $destinations,
							'pro'     => true,
							'when'    => 'multi_destination',
							'sub'     => __( 'Route', 'clicksyncr-for-mailerlite' ),
						)
					),
				),
			),
			array(
				'id'     => 'tools',
				'title'  => __( 'Test and inspect', 'clicksyncr-for-mailerlite' ),
				/* translators: 1: record noun, 2: provider name */
				'intent' => sprintf( __( 'Inspect a %1$s at %2$s or run an occasional task without leaving this screen.', 'clicksyncr-for-mailerlite' ), $r, $label ),
				'rows'   => array( Advanced::test_row( $builder, $form_id ) ),
			),
			array(
				'id'     => 'advanced',
				'title'  => __( 'Advanced', 'clicksyncr-for-mailerlite' ),
				'intent' => __( 'What to reach for when a form stops syncing and nothing above says why. Rows marked for every form apply site-wide and save as you change them.', 'clicksyncr-for-mailerlite' ),
				'rows'   => Advanced::rows( $builder, $form_id ),
			),
		);

		$trusted_html = array();
		foreach ( $sections as $section ) {
			foreach ( $section['rows'] as $row ) {
				if ( ! empty( $row['_kit_html'] ) ) {
					$trusted_html[] = $row['html'];
				}
			}
		}
		$sections = apply_filters(
			'clicksyncr_ml_panel_description',
			$sections,
			$values + array(
				'form_id' => $form_id,
				'builder' => $builder,
				'fields'  => $fields,
				'name'    => \ClickSyncr\MailerLite\Admin\PanelRows::$name_prefix,
			)
		);

		$sections = array_values( array_map( static fn ( $section ): array => Val::arr( $section ), Val::arr( $sections ) ) );
		foreach ( $sections as &$section ) {
			$section         = Val::arr( $section );
			$section['rows'] = Val::arr( $section['rows'] ?? null );
			foreach ( $section['rows'] as &$row ) {
				$row              = Val::arr( $row );
				$row['_kit_html'] = ! empty( $row['_kit_html'] ) && in_array( $row['html'] ?? null, $trusted_html, true );
				if ( 'html' === ( $row['control'] ?? '' ) && ! $row['_kit_html'] ) {
					$row['html'] = \ClickSyncr\MailerLite\Admin\PanelRows::control( $row );
				}
			}
			unset( $row );
		}
		unset( $section );

		$sections = self::validate( self::fill( $sections, $values ) );
		if ( empty( $values['designed_panel'] ) && in_array( $builder, array( 'gravity', 'ninjaforms', 'fluentforms' ), true ) ) {
			foreach ( $sections as &$section ) {
				$rows = Val::arr( $section['rows'] ?? null );
				foreach ( $rows as &$row ) {
					$row = Val::arr( $row );
					if ( 'html' === ( $row['control'] ?? '' ) && '' !== Val::str( $row['html'] ?? '' ) ) {
						if ( 'ninjaforms' === $builder ) {
							$row['html'] = '<h4 class="syncr-fragment-title">' . esc_html( Val::str( $row['label'] ?? '' ) ) . '</h4><p class="description">' . esc_html( Val::str( $row['hint'] ?? '' ) ) . '</p>' . Val::str( $row['html'] );
						}
						$row['html'] = '<div class="syncr-panel" data-syncr-panel="clicksyncr-for-mailerlite" data-syncr-builder="' . esc_attr( $builder ) . '" data-syncr-form="' . esc_attr( (string) $form_id ) . '" data-syncr-group="' . esc_attr( Val::str( $values['group_id'] ?? '' ) ) . '">' . Val::str( $row['html'] ) . '</div>';
					}
				}
				unset( $row );
				$section['rows'] = $rows;
			}
			unset( $section );
		}

		return $sections;
	}

	public static function managed_html(): string {
		$label  = Provider::label();
		$parts  = parse_url( Provider::key_url() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- a constant of ours, not user input.
		$origin = is_array( $parts ) && isset( $parts['scheme'], $parts['host'] ) ? $parts['scheme'] . '://' . $parts['host'] . '/' : '';

		$text = self::confirmation_managed();
		if ( '' === $text ) {
			/* translators: %s: provider name */
			$text = sprintf( __( 'Set in your %s account, for everything added through the API.', 'clicksyncr-for-mailerlite' ), $label );
		}

		return '<div class="syncr-managed">'
			/* translators: %s: provider name */
			. '<strong>' . esc_html( sprintf( __( 'Managed by %s', 'clicksyncr-for-mailerlite' ), $label ) ) . '</strong>'
			. '<p>' . esc_html( $text )
			/* translators: %s: provider name */
			. ( '' === $origin ? '' : ' <a href="' . esc_url( $origin ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( sprintf( __( 'Open %s', 'clicksyncr-for-mailerlite' ), $label ) ) . '</a>' )
			. '</p></div>';
	}

	/**
	 * @return list<array{value:string,label:string,group:string}>
	 */
	public static function rule_targets_for( string $api_key ): array {
		if ( '' === $api_key ) {
			return array();
		}
		$out = array();
		foreach ( Val::arr( Catalog::rule_targets( $api_key ) ) as $target ) {
			$target = Val::arr( $target );
			$value  = Val::str( $target['value'] ?? '' );
			if ( '' !== $value ) {
				$out[] = array(
					'value' => $value,
					'label' => Val::str_or( Val::str( $target['label'] ?? '' ), $value ),
					'group' => Val::str( $target['group'] ?? '' ),
				);
			}
		}

		return $out;
	}

	private static function confirmation_setting(): string {
		return StatusPanel::confirmation_setting();
	}

	private static function confirmation_managed(): string {
		return StatusPanel::confirmation_managed();
	}

	private static function confirmation_note(): string {
		if ( '' !== Val::str( StatusPanel::confirmation_note() ) ) {
			return Val::str( StatusPanel::confirmation_note() );
		}

		/* translators: %s: provider name */
		return sprintf( __( 'Whether new people must confirm by email before %s adds them. The status choice below can override it for this form.', 'clicksyncr-for-mailerlite' ), Provider::label() );
	}

	private static function kept_state(): string {
		return method_exists( StatusPanel::class, 'kept_state' ) ? Val::str( StatusPanel::kept_state() ) : '';
	}

	private static function status_explanation(): string {
		if ( '' !== Val::str( StatusPanel::status_explanation() ) ) {
			return Val::str( StatusPanel::status_explanation() );
		}

		/* translators: %s: provider name */
		return sprintf( __( 'The first choice follows the confirmation setting above; the other two override it for this form. When a consent field is chosen, it decides instead: ticked subscribes them to %s, unticked is not sent.', 'clicksyncr-for-mailerlite' ), Provider::label() );
	}

	public static function destination_hint( int $count ): string {
		$plural = Provider::destination( true );
		if ( $count > 0 ) {
			/* translators: 1: how many, 2: plural destination noun, 3: provider name */
			return sprintf( __( '%1$d %2$s at %3$s. Everyone who submits joins the one you choose.', 'clicksyncr-for-mailerlite' ), $count, $count > 1 ? $plural : Provider::destination(), Provider::label() );
		}

		/* translators: %s: plural destination noun */
		return sprintf( __( 'Connect to load your %s.', 'clicksyncr-for-mailerlite' ), $plural );
	}

	/**
	 * @param array<array-key,mixed> $extra
	 * @return array<array-key,mixed>
	 * @param mixed $default
	 */
	public static function row( string $id, string $label, string $hint, string $control, string $key, $default, array $extra = array() ): array {
		return array(
			'id'          => $id,
			'label'       => $label,
			'hint'        => $hint,
			'control'     => $control,
			'key'         => $key,
			'default'     => $default,
			'pro'         => ! empty( $extra['pro'] ),
			'locked'      => ! empty( $extra['locked'] ),
			'when'        => isset( $extra['when'] ) && is_string( $extra['when'] ) ? $extra['when'] : '',
			'options'     => isset( $extra['options'] ) && is_array( $extra['options'] ) ? $extra['options'] : array(),
			'fields'      => isset( $extra['fields'] ) && is_array( $extra['fields'] ) ? $extra['fields'] : array(),
			'kinds'       => isset( $extra['kinds'] ) && is_array( $extra['kinds'] ) ? $extra['kinds'] : array(),
			'html'        => isset( $extra['html'] ) && is_string( $extra['html'] ) ? $extra['html'] : '',
			'_kit_html'   => 'html' === $control,

			'show_when'   => isset( $extra['show_when'] ) && is_array( $extra['show_when'] ) ? array_values( $extra['show_when'] ) : array(),

			'under'       => ! empty( $extra['under'] ),

			'sub'         => isset( $extra['sub'] ) && is_string( $extra['sub'] ) ? $extra['sub'] : '',
			'placeholder' => isset( $extra['placeholder'] ) && is_string( $extra['placeholder'] ) ? $extra['placeholder'] : '',
			'note'        => isset( $extra['note'] ) && is_string( $extra['note'] ) ? $extra['note'] : '',
			'warning'     => ! empty( $extra['warning'] ),
			'explain'     => isset( $extra['explain'] ) && is_string( $extra['explain'] ) ? $extra['explain'] : '',
			'gate'        => isset( $extra['gate'] ) && is_array( $extra['gate'] ) ? $extra['gate'] : array(),
			'joined'      => ! empty( $extra['joined'] ),
			'targets'     => Val::arr( $extra['targets'] ?? null ),
			'value'       => null,
		);
	}

	/**
	 * @param list<array<array-key,mixed>> $sections
	 * @param array<array-key,mixed>       $values
	 * @return list<array<array-key,mixed>>
	 */
	private static function fill( array $sections, array $values ): array {
		$caps = Provider::capabilities();
		$out  = array();
		foreach ( $sections as $section ) {
			$section = Val::arr( $section );
			$rows    = array();
			foreach ( Val::arr( $section['rows'] ?? null ) as $row ) {
				$row  = Val::arr( $row );
				$when = Val::str( $row['when'] ?? '' );
				if ( '' !== $when && empty( $caps[ $when ] ) ) {
					continue;
				}
				$key = Val::str( $row['key'] ?? '' );

				if ( ! array_key_exists( 'value', $row ) || null === $row['value'] ) {
					$row['value'] = array_key_exists( $key, $values ) ? $values[ $key ] : ( $row['default'] ?? null );
				}
				$rows[] = $row;
			}
			$section['rows'] = $rows;
			$out[]           = $section;
		}

		return $out;
	}

	/**
	 * @param list<array<array-key,mixed>> $sections
	 * @return list<array<array-key,mixed>>
	 */
	private static function validate( array $sections ): array {
		$keys = array();
		foreach ( $sections as $section ) {
			foreach ( Val::arr( Val::arr( $section )['rows'] ?? null ) as $row ) {
				$row     = Val::arr( $row );
				$control = Val::str( $row['control'] ?? '' );
				$key     = Val::str( $row['key'] ?? '' );
				if ( ! in_array( $control, self::CONTROLS, true ) ) {
					throw new \InvalidArgumentException( 'Unknown panel control: ' . esc_html( $control ) );
				}
				if ( '' === $key || isset( $keys[ $key ] ) ) {
					throw new \InvalidArgumentException( 'Duplicate or empty panel key: ' . esc_html( $key ) );
				}
				$keys[ $key ] = true;
			}
		}

		return $sections;
	}

	/**
	 * @param list<array<array-key,mixed>> $sections
	 * @param array<array-key,mixed>       $incoming
	 * @return array{own:array<array-key,mixed>,pro:array<array-key,mixed>}
	 */
	public static function split( array $sections, array $incoming ): array {
		$own = array();
		$pro = array();
		foreach ( $sections as $section ) {
			foreach ( Val::arr( Val::arr( $section )['rows'] ?? null ) as $row ) {
				$row = Val::arr( $row );
				$key = Val::str( $row['key'] ?? '' );
				if ( ! array_key_exists( $key, $incoming ) ) {
					continue;
				}
				if ( strncmp( $key, 'pro:', strlen( 'pro:' ) ) === 0 ) {
					$pro[ substr( $key, 4 ) ] = $incoming[ $key ];
					continue;
				}
				$gate = Val::arr( $row['gate'] ?? null );
				if ( 'consent_field' === $key && array() !== $gate ) {
					$keep = ConsentField::keep( Val::str( $gate['builder'] ?? '' ), Val::int( $gate['form_id'] ?? 0 ), Val::str( $incoming[ $key ] ) );
					if ( null !== $keep ) {
						ConsentField::refuse( Val::str( $gate['builder'] ?? '' ), Val::int( $gate['form_id'] ?? 0 ) );
						$own[ $key ] = $keep;
						continue;
					}
				}
				$own[ $key ] = $incoming[ $key ];
			}
		}

		return array(
			'own' => $own,
			'pro' => $pro,
		);
	}
}
