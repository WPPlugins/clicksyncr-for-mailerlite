<?php
/**
 * @package   clicksyncr-for-mailerlite
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\MailerLite\Admin;

use ClickSyncr\MailerLite\Core\Edition;
use ClickSyncr\MailerLite\Core\Provider;
use ClickSyncr\MailerLite\Core\Brand;
use ClickSyncr\MailerLite\Core\KeyHints;
use ClickSyncr\MailerLite\Core\Val;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


final class PanelRows {

	public const KEY_MASK = '••••••••••••••••';

	private const PROSE_TAGS = array(
		'a'      => array(
			'href'   => true,
			'target' => true,
			'rel'    => true,
		),
		'code'   => array(),
		'strong' => array(),
		'em'     => array(),
	);

	private static bool $section_open = false;
	private static bool $policy_open  = false;
	private static bool $tools_open   = false;

	public static string $name_prefix = 'syncr_ml';

	public static string $builder = '';

	/**
	 * @return array<string,array<string,bool>>
	 */
	public static function form_tags( string $html = '' ): array {
		$attributes = array_fill_keys( array( 'id', 'class', 'title', 'role', 'data-*', 'name', 'type', 'value', 'checked', 'selected', 'disabled', 'hidden', 'readonly', 'multiple', 'required', 'placeholder', 'for', 'tabindex', 'rows', 'cols', 'min', 'max', 'step', 'autocomplete' ), true );
		preg_match_all( '/\baria-[a-z0-9_-]+(?=\s*=)/i', $html, $matches );
		foreach ( $matches[0] as $attribute ) {
			$attributes[ strtolower( $attribute ) ] = true;
		}
		$tags = array();
		foreach ( array( 'div', 'span', 'p', 'strong', 'em', 'code', 'pre', 'br', 'label', 'input', 'select', 'option', 'optgroup', 'textarea', 'button', 'fieldset', 'legend', 'ul', 'ol', 'li', 'h3', 'h4' ) as $tag ) {
			$tags[ $tag ] = $attributes;
		}
		$tags['a'] = $attributes + array(
			'href'   => true,
			'target' => true,
			'rel'    => true,
		);

		return $tags;
	}


	public static function masked( string $key ): string {
		return '' === $key ? '' : substr( $key, 0, 8 ) . self::KEY_MASK . substr( $key, -4 );
	}

	/**
	 * @param list<array<array-key,mixed>> $sections
	 */
	public static function control_html( array $sections, bool $pro_active = true ): string {
		ob_start();
		self::render( $sections, $pro_active );

		return (string) ob_get_clean();
	}

	/**
	 * @param list<array<array-key,mixed>> $sections
	 */
	public static function render( array $sections, bool $pro_active ): void {
		self::open();

		foreach ( $sections as $license_section ) {
			$license_extra = self::find_row( Val::arr( Val::arr( $license_section )['rows'] ?? null ), 'pro:destinations' );
			if ( null !== $license_extra && ! empty( $license_extra['locked'] ) && Edition::pro_installed() ) {
				$expired = 'expired' === Val::str( $license_extra['license_state'] ?? '' );
				$title   = $expired ? __( 'Your license has expired', 'clicksyncr-for-mailerlite' ) : __( 'Activate your license', 'clicksyncr-for-mailerlite' );
				$action  = $expired ? __( 'Renew', 'clicksyncr-for-mailerlite' ) : __( 'Activate', 'clicksyncr-for-mailerlite' );
				printf( '<div class="syncr-license-row"><h4>%s</h4><a href="%s">%s</a></div>', esc_html( $title ), esc_url( admin_url( 'options-general.php?page=clicksyncr-pro' ) ), esc_html( $action ) );
				break;
			}
		}

		$drawn = array_values( array_filter( $sections, static fn ( $s ): bool => array() !== Val::arr( Val::arr( $s )['rows'] ?? null ) ) );
		foreach ( $drawn as $section ) {
			$section = Val::arr( $section );
			$id      = Val::str( $section['id'] ?? '' );
			$rows    = Val::arr( $section['rows'] ?? null );
			$key_row = self::find_control( $rows, 'password' );
			if ( null !== $key_row ) {
				self::section( Val::str( $section['title'] ?? '' ), $id, \ClickSyncr\MailerLite\Core\Access::account( self::$builder ) ? self::key_help( '' !== Val::str( $key_row['value'] ?? '' ), Val::str( $key_row['label'] ?? '' ) ) : '', true );
			} else {

				self::section( Val::str( $section['title'] ?? '' ), $id, Val::str( $section['intent'] ?? '' ), false, 'advanced' === $id );
			}
			$extra = self::find_row( $rows, 'pro:destinations' );
			foreach ( $rows as $row ) {
				$row     = Val::arr( $row );
				$slot    = Val::str( $row['id'] ?? '' );
				$control = Val::str( $row['control'] ?? '' );
				$key     = Val::str( $row['key'] ?? '' );
				$locked  = ! empty( $row['pro'] ) && ( ! $pro_active || ! empty( $row['locked'] ) );

				if ( 'password' === $control ) {
					self::block( $slot, self::control( $row ), self::row_classes( $row ) );
					continue;
				}
				if ( 'select' === $control && 'destination' === $slot && null !== $extra ) {
					self::tiles( $row, $extra, $pro_active );
					continue;
				}
				if ( 'checklist' === $control && 'pro:destinations' === $key && null !== self::find_row( $rows, 'group_id' ) ) {
					continue;
				}
				if ( 'rules' === $control ) {
					self::rules( $row, $locked );
					continue;
				}
				if ( 'mapping' === $control ) {
					self::close_groups();
					self::block( $slot, self::control( $row ) . '<p class="description syncr-readback"></p>' );
					continue;
				}
				if ( 'tools' === $id || 'advanced' === $id ) {
					self::tool_row( $row, $locked );
					continue;
				}
				if ( 'fields' === $id && 'html' === $control ) {
					self::close_groups();
					self::tile_html( $row, $locked );
					continue;
				}
				self::policy_row( $row, $locked );
			}
			self::end_section();
		}
		self::close();
	}

	public static function open(): void {
		self::$section_open = false;
		self::$policy_open  = false;
		self::$tools_open   = false;
		echo '<div class="syncr-rows" id="clicksyncr-for-mailerlite-rows">';
	}

	public static function close(): void {
		self::end_section();
		echo '</div>';
	}

	public static function section( string $title, string $id = '', string $intent = '', bool $intent_is_markup = false, bool $collapsed = false ): void {
		self::end_section();
		$heading = '' === $title ? '' : ( $collapsed
			? '<h3><button type="button" class="syncr-section__toggle" aria-expanded="false" aria-controls="clicksyncr-for-mailerlite-section-' . esc_attr( $id ) . '">' . esc_html( $title ) . '<span class="syncr-section__chevron" aria-hidden="true"></span></button></h3>'
			: '<h3>' . esc_html( $title ) . '</h3>' );
		printf(
			'<section class="syncr-card syncr-section%s"%s>%s%s',
			$collapsed ? ' syncr-section--collapsible is-collapsed' : '',
			'' === $id ? '' : ' id="clicksyncr-for-mailerlite-section-' . esc_attr( $id ) . '"',
			$heading, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
			'' === $intent ? '' : '<p class="description">' . ( $intent_is_markup ? wp_kses( $intent, self::PROSE_TAGS ) : esc_html( $intent ) ) . '</p>'
		);
		self::$section_open = true;
	}

	public static function end_section(): void {
		self::close_groups();
		if ( self::$section_open ) {
			echo '</section>';
			self::$section_open = false;
		}
	}

	private static function close_groups(): void {
		if ( self::$policy_open ) {
			echo '</div>';
			self::$policy_open = false;
		}
		if ( self::$tools_open ) {
			echo '</div>';
			self::$tools_open = false;
		}
	}

	public static function block( string $slot, string $body, string $classes = '' ): void {
		self::close_groups();
		printf(
			'<div class="syncr-block syncr-block--%s%s">%s</div>',
			esc_attr( $slot ),
			'' === $classes ? '' : ' ' . esc_attr( $classes ),
			$body // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by control() from escaped parts.
		);
	}

	public static function intro( string $text ): void {
		if ( '' === $text ) {
			return;
		}
		printf( '<p class="description">%s</p>', esc_html( $text ) );
	}

	public static function row( string $slot, string $label, string $hint, string $body, string $classes = '', string $attributes = '' ): void {
		self::policy_row(
			array(
				'id'        => $slot,
				'label'     => $label,
				'hint'      => $hint,
				'html'      => $body,
				'_kit_html' => true,
				'control'   => 'html',
			),
			false,
			$classes,
			$attributes
		);
	}

	/**
	 * @param array<array-key,mixed> $row
	 */
	private static function policy_row( array $row, bool $locked, string $classes = '', string $attributes = '' ): void {
		if ( self::$tools_open ) {
			self::close_groups();
		}
		if ( ! self::$policy_open ) {
			echo '<div class="syncr-policy">';
			self::$policy_open = true;
		}
		$slot    = Val::str( $row['id'] ?? '' );
		$control = Val::str( $row['control'] ?? '' );
		$label   = Val::str( $row['label'] ?? '' );
		$sub     = Val::str( $row['sub'] ?? '' );
		$hint    = 'checkbox' === $control ? Val::str( $row['explain'] ?? '' ) : Val::str( $row['hint'] ?? '' );
		$joined  = ! empty( $row['joined'] );
		$id      = 'clicksyncr-for-mailerlite-' . $slot;
		$named   = in_array( $control, array( 'text', 'select', 'multiselect', 'field', 'checkbox' ), true );
		$classes = trim( $classes . ' ' . self::row_classes( $row ) . ( $locked ? ' syncr-row--locked' : '' ) . ( ! empty( $row['warning'] ) ? ' syncr-policy__row--warning' : '' ) . ( $joined ? ' syncr-policy__row--joined' : '' ) );
		$name    = $joined ? '' : sprintf( '<strong>%s</strong>', esc_html( $label ) );
		if ( $named && ! $locked && ! $joined ) {
			$name = sprintf( '<label for="%s">%s</label>', esc_attr( $id ), $name );
		}
		$body = $locked
			? '<p class="description syncr-locked">' . self::locked_note( Val::str( $row['id'] ?? '' ) ) . '</p>'
			: self::control( $row );
		printf(
			'<div class="syncr-row syncr-row--%s syncr-policy__row%s" id="clicksyncr-for-mailerlite-row-%s"%s>'
				. '<div class="syncr-policy__name">%s%s</div>'
				. '<div class="syncr-policy__control%s">%s</div>'
				. '<p class="syncr-policy__note">%s</p>'
			. '</div>',
			esc_attr( $slot ),
			'' === $classes ? '' : ' ' . esc_attr( $classes ),
			esc_attr( $slot ),
			'' === $attributes ? self::row_attributes( $row ) : $attributes, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by row_attributes() from escaped parts.
			$name, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			'' === $sub ? '' : '<span>' . esc_html( $sub ) . '</span>',
			'checkbox' === $control ? ' syncr-policy__checks' : '',
			$body, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by control() from escaped parts.
			esc_html( $hint )
		);
	}

	/**
	 * @param array<array-key,mixed> $row
	 */
	private static function tool_row( array $row, bool $locked ): void {
		if ( self::$policy_open ) {
			self::close_groups();
		}
		if ( ! self::$tools_open ) {
			echo '<div class="syncr-tools">';
			self::$tools_open = true;
		}
		$slot = Val::str( $row['id'] ?? '' );
		$body = $locked
			? '<p class="description syncr-locked">' . self::locked_note( Val::str( $row['id'] ?? '' ) ) . '</p>'
			: self::control( $row );
		printf(
			'<div class="syncr-row syncr-row--%s syncr-tools__row%s" id="clicksyncr-for-mailerlite-row-%s">'
				. '<div class="syncr-tools__copy"><strong>%s</strong>%s</div>'
				. '<div class="syncr-tools__control">%s</div>'
			. '</div>',
			esc_attr( $slot ),
			$locked ? ' syncr-row--locked' : '',
			esc_attr( $slot ),
			esc_html( Val::str( $row['label'] ?? '' ) ),
			'' === Val::str( $row['hint'] ?? '' ) ? '' : '<p>' . esc_html( Val::str( $row['hint'] ) ) . '</p>',
			$body // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by control() from escaped parts.
		);
	}

	/**
	 * @param array<array-key,mixed> $row
	 */
	private static function tile_html( array $row, bool $locked ): void {
		printf(
			'<div class="syncr-tiles syncr-tiles--extra"><div class="syncr-tile syncr-tile--contributed syncr-tile--%s%s" id="clicksyncr-for-mailerlite-row-%s"><label><strong>%s</strong></label>%s%s</div></div>',
			esc_attr( Val::str( $row['id'] ?? '' ) ),
			$locked ? ' syncr-row--locked' : '',
			esc_attr( Val::str( $row['id'] ?? '' ) ),
			esc_html( Val::str( $row['label'] ?? '' ) ),
			$locked ? '<p class="description syncr-locked">' . wp_kses( self::locked_note( Val::str( $row['id'] ?? '' ) ), self::PROSE_TAGS ) . '</p>' : self::control( $row ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by control() from escaped parts.
			'' === Val::str( $row['hint'] ?? '' ) ? '' : '<p class="description">' . esc_html( Val::str( $row['hint'] ) ) . '</p>'
		);
	}

	/**
	 * @param array<array-key,mixed> $primary the destination select row
	 * @param array<array-key,mixed> $extra   the pro:destinations checklist row
	 */
	private static function tiles( array $primary, array $extra, bool $pro_active ): void {
		self::close_groups();
		$options = Val::arr( $primary['options'] ?? null );
		$chosen  = Val::str( $primary['value'] ?? '' );
		$ticked  = Val::str_list( $extra['value'] ?? null );
		$locked  = ! $pro_active || ! empty( $extra['locked'] );
		$name    = self::$name_prefix . '[' . Val::str( $primary['key'] ?? '' ) . ']';
		$extras  = self::$name_prefix . '[' . Val::str( $extra['key'] ?? '' ) . '][]';
		$plural  = Provider::destination( true );

		$real   = array_values( array_filter( array_map( 'strval', array_keys( $options ) ), static fn ( string $k ): bool => '' !== $k ) );
		$single = 1 === count( $real );
		if ( ! in_array( $chosen, $real, true ) && array() !== $real ) {
			$chosen = $real[0];
		}

		echo '<div class="syncr-block syncr-block--destination" id="clicksyncr-for-mailerlite-row-destination">';

		if ( array() === $options ) {
			/* translators: %s: plural destination noun */
			printf( '<div class="syncr-locked-box" id="clicksyncr-for-mailerlite-destination-empty"><span>2</span><p>%s</p></div>', esc_html( sprintf( __( 'Connect to load your %s.', 'clicksyncr-for-mailerlite' ), $plural ) ) );
		}
		printf(
			'<div class="syncr-tiles syncr-tiles--destinations%s" id="clicksyncr-for-mailerlite-destination" data-syncr-name="%s" data-syncr-extras="%s" data-syncr-locked="%s" data-syncr-value="%s">%s</div>',
			$single ? ' syncr-tiles--single' : '',
			esc_attr( $name ),
			esc_attr( $extras ),
			$locked ? '1' : '0',
			esc_attr( $chosen ),
			self::tile_items( $options, $chosen, $ticked, $name, $extras, $locked ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in tile_items().
		);
		echo '<p id="clicksyncr-for-mailerlite-destination-status" role="status" class="syncr-destination-status"></p>';
		printf(
			'<div class="syncr-actions syncr-actions--end"><span id="clicksyncr-for-mailerlite-destination-feedback" class="syncr-feedback" aria-live="polite"></span> <button type="button" class="button" id="clicksyncr-for-mailerlite-destination-refresh">%s</button></div>',
			/* translators: %s: plural destination noun */
			esc_html( sprintf( __( 'Refresh %s', 'clicksyncr-for-mailerlite' ), $plural ) )
		);
		if ( $locked ) {
			/* translators: %s: plural destination noun */
			printf( '<p class="syncr-notice">%s</p>', '' !== self::license_note() ? self::license_note() : sprintf( /* translators: 1: plural destination noun, 2: link to ClickSyncr Pro */ esc_html__( 'Additional %1$s and answer-based rules require %2$s.', 'clicksyncr-for-mailerlite' ), esc_html( $plural ), Brand::pro_link( 'panel', self::$builder . '-destinations' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the link is built from escaped parts.
		}
		echo '</div>';
	}

	/**
	 * @param array<string|int,mixed> $options
	 * @param list<string>            $ticked
	 */
	public static function tile_items( array $options, string $chosen, array $ticked, string $name, string $extras, bool $locked ): string {

		$real = array_filter( $options, static fn ( $label, $value ): bool => '' !== (string) $value, ARRAY_FILTER_USE_BOTH );
		if ( ! isset( $real[ $chosen ] ) ) {
			$chosen = (string) array_key_first( $real );
		}
		$out = $locked ? '' : '<input type="hidden" name="' . esc_attr( substr( $extras, 0, -2 ) ) . '" value="" />';
		$i = 0;
		foreach ( $real as $value => $label ) {
			$value = (string) $value;
			$primary = $value === $chosen;
			$saved = in_array( $value, $ticked, true );
			$out .= '<div class="syncr-tile" data-syncr-destination="' . esc_attr( $value ) . '" data-syncr-label="' . esc_attr( Val::str( $label ) ) . '">';
			$out .= '<label><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . ( $primary ? ' checked' : '' ) . ' /> ' . esc_html( Val::str( $label ) ) . '</label>';
			/* translators: 1: list noun, 2: record noun */
			$caption = $primary ? sprintf( __( 'Main %1$s: every %2$s goes here', 'clicksyncr-for-mailerlite' ), Provider::destination(), Provider::record() ) : sprintf( __( 'Send each %s here', 'clicksyncr-for-mailerlite' ), Provider::record() );
			$out .= '<span class="syncr-main-caption">' . esc_html( $caption ) . '</span>';
			$extra_name = 'wpforms' === self::$builder ? substr( $extras, 0, -2 ) . '[' . $i . ']' : $extras;
			$out .= '<label class="syncr-destination-extra"' . ( $primary ? ' hidden' : '' ) . ( $locked ? ' tabindex="0" role="button" data-syncr-destination-tip' : '' ) . '>';
			$out .= '<input type="checkbox"' . ( $locked ? ' tabindex="-1" aria-disabled="true" disabled' : ' name="' . esc_attr( $extra_name ) . '"' ) . ' value="' . esc_attr( $value ) . '"' . ( $saved && ! $primary ? ' checked' : '' ) . ' /> ' . esc_html__( 'Also add here', 'clicksyncr-for-mailerlite' ) . ( $locked ? ' <span class="syncr-pro-chip">PRO</span>' : '' ) . '</label>';
			$out .= '<span class="syncr-destination-paused"' . ( $locked && $saved && ! $primary ? '' : ' hidden' ) . '>' . esc_html__( 'Saved. Renew your license to send here too.', 'clicksyncr-for-mailerlite' ) . '</span></div>';
			++$i;
		}
		return $out;
	}


	public static function destination_tip(): string {
		/* translators: 1: record noun, 2: plural destination noun */
		if ( Edition::pro_installed() ) {
			/* translators: 1: record noun, 2: plural destination noun */
			return sprintf( __( 'Adding each %1$s to several %2$s needs an active ClickSyncr Pro license.', 'clicksyncr-for-mailerlite' ), Provider::record(), Provider::destination( true ) );
		}
		/* translators: 1: record noun, 2: plural destination noun */
		return sprintf( __( 'Our Pro version lets you add each %1$s to several %2$s at once.', 'clicksyncr-for-mailerlite' ), Provider::record(), Provider::destination( true ) );
	}

	/**
	 * @param array<array-key,mixed> $row
	 */
	private static function rules( array $row, bool $locked ): void {
		self::close_groups();

		if ( $locked ) {
			foreach ( Val::arr( $row['value'] ?? null ) as $saved ) {
				$saved = Val::arr( $saved );
				$options = Val::arr( $row['options'] ?? null );
				$list = Val::str( $options[ Val::str( $saved['group'] ?? '' ) ] ?? $saved['group'] ?? '' );
				printf( '<p class="syncr-rule-paused">%s: %s = %s, %s <span class="syncr-pro-chip">%s</span></p>', esc_html__( 'Saved rule', 'clicksyncr-for-mailerlite' ), esc_html( Val::str( $saved['field'] ?? '' ) ), esc_html( Val::str( $saved['value'] ?? '' ) ), esc_html( $list ), esc_html__( 'PAUSED', 'clicksyncr-for-mailerlite' ) );
			}
		}

		printf(
			'<div class="syncr-block syncr-block--rules" id="clicksyncr-for-mailerlite-row-destination_rules"><h4>%s</h4><p class="description">%s</p>%s%s</div>',
			esc_html( Val::str( $row['label'] ?? '' ) ),
			esc_html( Val::str( $row['hint'] ?? '' ) ),
			$locked ? '<button type="button" class="button syncr-destination-extra" data-syncr-destination-tip>' . esc_html__( 'Add rule', 'clicksyncr-for-mailerlite' ) . '</button> <span class="syncr-pro-chip">PRO</span>' : self::control( $row ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by control() from escaped parts.
			$locked ? '<p class="syncr-notice">' . ( '' !== self::license_note() ? self::license_note() : sprintf( /* translators: %s: link to ClickSyncr Pro */ esc_html__( 'Answer-based rules require %s.', 'clicksyncr-for-mailerlite' ), Brand::pro_link( 'panel', self::$builder . '-destination_rules' ) ) ) . '</p>' : '' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pro_link() returns escaped markup.
		);
	}

	public static function license_note(): string {
		if ( ! Edition::pro_installed() ) {
			return '';
		}
		$text = esc_html__( 'This needs an active ClickSyncr Pro license.', 'clicksyncr-for-mailerlite' );

		return current_user_can( 'manage_options' ) ? $text . ' <a href="' . esc_url( admin_url( 'options-general.php?page=clicksyncr-pro' ) ) . '">' . esc_html__( 'Open the license screen', 'clicksyncr-for-mailerlite' ) . '</a>' : $text;
	}

	private static function locked_note( string $slot ): string {
		$note = self::license_note();

		return '' !== $note ? $note : sprintf( /* translators: %s: link to ClickSyncr Pro */ esc_html__( 'Available in %s.', 'clicksyncr-for-mailerlite' ), Brand::pro_link( 'panel', self::$builder . '-' . $slot ) );
	}

	/**
	 * @param array<mixed> $rows
	 * @return array<array-key,mixed>|null
	 */
	private static function find_row( array $rows, string $key ): ?array {
		foreach ( $rows as $row ) {
			$row = Val::arr( $row );
			if ( Val::str( $row['key'] ?? '' ) === $key ) {
				return $row;
			}
		}

		return null;
	}

	/**
	 * @param array<mixed> $rows
	 * @return array<array-key,mixed>|null
	 */
	private static function find_control( array $rows, string $control ): ?array {
		foreach ( $rows as $row ) {
			$row = Val::arr( $row );
			if ( Val::str( $row['control'] ?? '' ) === $control ) {
				return $row;
			}
		}

		return null;
	}

	/**
	 * @param array<array-key,mixed> $row
	 */
	private static function row_classes( array $row ): string {
		$classes = array();
		if ( ! empty( $row['pro'] ) ) {
			$classes[] = 'syncr-row--pro';
		}
		if ( ! empty( $row['under'] ) ) {
			$classes[] = 'syncr-row--sub';
		}

		return implode( ' ', $classes );
	}

	/**
	 * @param array<array-key,mixed> $row
	 */
	private static function row_attributes( array $row ): string {
		$conditions = array();
		foreach ( Val::arr( $row['show_when'] ?? null ) as $condition ) {
			$condition = Val::arr( $condition );
			$key       = Val::str( $condition['key'] ?? '' );
			if ( '' === $key ) {
				continue;
			}
			$entry = array( 'name' => self::$name_prefix . '[' . $key . ']' );
			if ( array_key_exists( 'is', $condition ) ) {
				$entry['is'] = Val::str( $condition['is'] );
			}
			if ( array_key_exists( 'not', $condition ) ) {
				$entry['not'] = Val::str( $condition['not'] );
			}
			$conditions[] = $entry;
		}
		if ( array() === $conditions ) {
			return '';
		}

		return ' data-syncr-show="' . esc_attr( (string) wp_json_encode( $conditions ) ) . '"';
	}

	/** @param array<array-key,mixed> $row */
	private static function credential_url( array $row, string $id ): string {
		$config = Val::arr( $row['credential_url'] ?? null );
		if ( array() === $config ) {
			return '';
		}
		return sprintf(
			'<div id="%1$s-base-row" data-key-prefix="%2$s" hidden><label for="%1$s-base">%3$s</label> <input type="url" id="%1$s-base" value="%4$s" class="regular-text" autocomplete="off" /><p class="description">%5$s</p></div>',
			esc_attr( $id ),
			esc_attr( Val::str( $config['prefix'] ?? '' ) ),
			esc_html( Val::str( $config['label'] ?? '' ) ),
			esc_attr( Val::str( $config['value'] ?? '' ) ),
			esc_html( Val::str( $config['help'] ?? '' ) )
		);
	}

	private static function key_help( bool $saved, string $label ): string {
		if ( $saved ) {
			return esc_html__( 'Paste a new key, then click Connect to verify and save it. Stored in your WordPress database. Revealing or changing it requires site administrator permission.', 'clicksyncr-for-mailerlite' );
		}
		$link = sprintf( '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>', esc_url( Provider::key_url() ), esc_html( Provider::key_path() ) );

		/* translators: 1: credential label, 2: link to the provider's key page */
		return sprintf( esc_html__( 'Create an %1$s in %2$s and paste it here.', 'clicksyncr-for-mailerlite' ), esc_html( $label ), $link );
	}

	/**
	 * @param array<string|int,mixed> $options
	 */
	private static function chosen( array $options, string $value ): string {
		if ( array() === $options ) {
			return $value;
		}
		foreach ( array_keys( $options ) as $opt_value ) {
			if ( (string) $opt_value === $value ) {
				return $value;
			}
		}

		return (string) array_key_first( $options );
	}

	/**
	 * @param array<array-key,mixed> $row
	 */
	public static function control( array $row ): string {
		$slot    = Val::str( $row['id'] ?? '' );
		$key     = Val::str( $row['key'] ?? '' );
		$name    = self::$name_prefix . '[' . $key . ']';
		$id      = 'clicksyncr-for-mailerlite-' . $slot;
		$value   = $row['value'] ?? null;
		$options = Val::arr( $row['options'] ?? null );
		$label   = Val::str( $row['label'] ?? '' );

		switch ( Val::str( $row['control'] ?? '' ) ) {
			case 'text':
				return sprintf(
					'<input type="text" id="%s" name="%s" class="regular-text" value="%s" />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( Val::str( $value ) )
				);
			case 'password':
				$admin  = current_user_can( 'manage_options' );
				$access = __( 'Only site administrators can view this key.', 'clicksyncr-for-mailerlite' );

				$saved = '' !== Val::str( $value );
				$mask  = $admin ? self::masked( Val::str( $value ) ) : ( $saved ? '••••••••••••••••' : '' );

				return sprintf(
					'<div class="syncr-key-row"><input type="text" id="%s" name="%s" class="regular-text syncr-key" value="%s" autocomplete="off" spellcheck="false" data-1p-ignore="true" data-lpignore="true" data-bwignore="true" data-has-key="%s" placeholder="%s" aria-label="%s"%s /> '
					. '<button type="button" class="button syncr-key-toggle" id="%s-reveal" aria-label="%s" aria-pressed="false"%s><span class="dashicons dashicons-visibility" aria-hidden="true"></span></button> '
					. '<button type="button" class="button%s" id="%s-connect"%s>%s</button> <span id="%s-feedback" class="syncr-feedback" aria-live="polite"></span></div>',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( $mask ),
					$saved ? '1' : '0',
					esc_attr( sprintf( /* translators: %s: credential label */ __( 'Paste your %s', 'clicksyncr-for-mailerlite' ), $label ) ),
					esc_attr( $label ),
					$admin ? '' : ' readonly aria-describedby="' . esc_attr( $id ) . '-access"',
					esc_attr( $id ),
					esc_attr( __( 'Show the key', 'clicksyncr-for-mailerlite' ) ),
					$admin ? ( $saved ? '' : ' hidden' ) : ' data-syncr-key-tip="' . esc_attr( $access ) . '"',
					$saved ? ' syncr-btn-connected' : '',
					esc_attr( $id ),
					$admin ? '' : ' disabled',
					$saved ? esc_html__( 'Synced', 'clicksyncr-for-mailerlite' ) : esc_html__( 'Connect', 'clicksyncr-for-mailerlite' ),
					esc_attr( $id )
				) . ( $admin ? KeyHints::line( $saved ) : '<p class="description" id="' . esc_attr( $id ) . '-access">' . esc_html( $access ) . '</p>' ) . self::credential_url( $row, $id );
			case 'select':
				$out = sprintf( '<select id="%s" name="%s" class="regular-text">', esc_attr( $id ), esc_attr( $name ) );
				if ( ! isset( $options[''] ) && '' === Val::str( $row['default'] ?? '' ) ) {
					$options = array( '' => __( 'Choose…', 'clicksyncr-for-mailerlite' ) ) + $options;
				}
				$chosen = self::chosen( $options, Val::str( $value ) );
				foreach ( $options as $opt_value => $opt_label ) {
					$out .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( (string) $opt_value ), selected( (string) $opt_value, $chosen, false ), esc_html( Val::str( $opt_label ) ) );
				}

				return $out . '</select>';
			case 'multiselect':
				$chosen = Val::str_list( $value );
				$out    = sprintf( '<select id="%s" name="%s[]" multiple size="4" class="regular-text">', esc_attr( $id ), esc_attr( $name ) );
				foreach ( $options as $opt_value => $opt_label ) {
					$out .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( (string) $opt_value ), in_array( (string) $opt_value, $chosen, true ) ? ' selected' : '', esc_html( Val::str( $opt_label ) ) );
				}

				return $out . '</select>';
			case 'checkbox':
				return sprintf(
					'<label for="%s"><input type="checkbox" id="%s" name="%s" value="1"%s /> %s</label>%s',
					esc_attr( $id ),
					esc_attr( $id ),
					esc_attr( $name ),
					! empty( $value ) ? ' checked' : '',
					esc_html( Val::str( $row['hint'] ?? '' ) ),
					'' === Val::str( $row['note'] ?? '' ) ? '' : '<p>' . esc_html( Val::str( $row['note'] ) ) . '</p>'
				);
			case 'pair':
				$pair = Val::arr( $value );
				$mode = self::chosen( $options, Val::str( $pair['mode'] ?? '' ) );
				$out  = sprintf( '<span class="syncr-pair"><select id="%s-mode" name="%s[mode]" aria-label="%s">', esc_attr( $id ), esc_attr( $name ), esc_attr( $label ) );
				foreach ( $options as $opt_value => $opt_label ) {
					$out .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( (string) $opt_value ), selected( (string) $opt_value, $mode, false ), esc_html( Val::str( $opt_label ) ) );
				}
				$out .= sprintf(
					'</select> <input type="text" id="%s" name="%s[value]" class="regular-text" value="%s" /></span>',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( Val::str( $pair['value'] ?? '' ) )
				);

				return $out;
			case 'checklist':
				$chosen = Val::str_list( $value );
				$out    = sprintf( '<fieldset class="syncr-checklist" id="%s"><legend class="screen-reader-text">%s</legend>', esc_attr( $id ), esc_html( $label ) );
				if ( array() === $options ) {
					$out .= '<p class="description">' . esc_html__( 'Nothing to choose from yet.', 'clicksyncr-for-mailerlite' ) . '</p>';
				}
				foreach ( $options as $opt_value => $opt_label ) {
					$out .= sprintf(
						'<label><input type="checkbox" name="%s[]" value="%s"%s /> %s</label><br>',
						esc_attr( $name ),
						esc_attr( (string) $opt_value ),
						in_array( (string) $opt_value, $chosen, true ) ? ' checked' : '',
						esc_html( Val::str( $opt_label ) )
					);
				}

				return $out . '</fieldset>';
			case 'field':
				$kinds   = Val::str_list( $row['kinds'] ?? null );
				$offered = array( '' => Val::str( $row['placeholder'] ?? __( 'Not used', 'clicksyncr-for-mailerlite' ) ) );
				foreach ( Val::arr( $row['fields'] ?? null ) as $field_id => $field_label ) {
					$field_id = (string) $field_id;
					$field    = is_array( $field_label ) ? $field_label : array( 'label' => Val::str( $field_label ) );
					$kind     = Val::str( $field['kind'] ?? '' );
					if ( array() !== $kinds && '' !== $kind && ! in_array( $kind, $kinds, true ) ) {
						continue;
					}
					$offered[ $field_id ] = Val::str( $field['label'] ?? $field_id );
				}
				$chosen = self::chosen( $offered, Val::str( $value ) );
				$out    = sprintf( '<select id="%s" name="%s" class="regular-text" data-syncr-field-select data-syncr-kinds="%s">', esc_attr( $id ), esc_attr( $name ), esc_attr( implode( ',', $kinds ) ) );
				foreach ( $offered as $opt_value => $opt_label ) {
					$out .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( (string) $opt_value ), selected( (string) $opt_value, $chosen, false ), esc_html( $opt_label ) );
				}

				return $out . '</select>';
			case 'mapping':
				return sprintf(
					'<div class="syncr-mapping" id="%s" data-syncr-map="%s" data-syncr-name="%s"><div class="syncr-locked-box"><span>3</span><p>%s</p></div></div>',
					esc_attr( $id ),
					esc_attr( (string) wp_json_encode( is_array( $value ) ? array_values( $value ) : array() ) ),
					esc_attr( $name ),
					esc_html( sprintf( /* translators: %s: destination noun */ __( 'Choose a %s to load its fields.', 'clicksyncr-for-mailerlite' ), Provider::destination() ) )
				);
			case 'rules':
				$rules = array();
				foreach ( Val::arr( $value ) as $rule ) {
					$rule = Val::arr( $rule );
					if ( '' !== Val::str( $rule['field'] ?? '' ) ) {
						$rules[] = array(
							'field' => Val::str( $rule['field'] ),
							'value' => Val::str( $rule['value'] ?? '' ),
							'group' => Val::str( $rule['group'] ?? '' ),
						);
					}
				}

				return sprintf(
					'<div class="syncr-rules" id="%s" data-syncr-rules="%s" data-syncr-name="%s" data-syncr-groups="%s" data-syncr-targets="%s"></div>',
					esc_attr( $id ),
					esc_attr( (string) wp_json_encode( $rules ) ),
					esc_attr( $name ),
					esc_attr( (string) wp_json_encode( (object) $options ) ),
					esc_attr( (string) wp_json_encode( array_values( Val::arr( $row['targets'] ?? null ) ) ) )
				);
			case 'html':
				$html = Val::str( $row['html'] ?? '' );
				return ! empty( $row['_kit_html'] ) ? $html : wp_kses( $html, self::form_tags( $html ) );
		}

		return '';
	}
}
