<?php
/**
 * @package   clicksyncr-for-mailerlite
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\MailerLite\Admin;

use ClickSyncr\MailerLite\Core\Brand;
use ClickSyncr\MailerLite\Core\Edition;

use ClickSyncr\MailerLite\Core\Builder;
use ClickSyncr\MailerLite\Core\SyncStats;
use ClickSyncr\MailerLite\Core\Val;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin bar menu: every form ClickSyncr touches, across every builder, with
 * its sync record and a direct link to its MailerLite settings. Reaching
 * those settings otherwise takes several clicks through a different UI per
 * builder, and a form that stops syncing is invisible without WP_DEBUG_LOG.
 *
 * @phpstan-import-type SyncEntry from SyncStats
 */
final class AdminBar {

	private const MENU         = 'clicksyncr-menu';
	private const LINKS_GROUP  = 'clicksyncr-menu-links';
	private const PRO_BASENAME = 'clicksyncr-pro/clicksyncr-pro.php';
	private const FORMS_CACHE  = 'syncr_ml_ab_forms';
	private const CACHE_TTL    = 300;
	private const MAX_FORMS    = 30;


	public function __construct() {
		add_action( 'admin_bar_menu', array( $this, 'build' ), 95 );
		add_action( 'admin_enqueue_scripts', array( $this, 'styles' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'styles' ) );
	}

	private function visible(): bool {
		return is_admin_bar_showing() && current_user_can( 'manage_options' );
	}

	public function build( \WP_Admin_Bar $bar ): void {
		if ( ! $this->visible() ) {
			return;
		}

		$stats   = SyncStats::all();
		$grouped = self::forms();
		$failing = 0;

		foreach ( $grouped as $builder_value => $forms ) {
			foreach ( array_keys( $forms ) as $form_id ) {
				$entry = $stats[ $builder_value . ':' . $form_id ] ?? null;
				if ( is_array( $entry ) && SyncStats::is_failing( $entry ) ) {
					++$failing;
				}
			}
		}

		if ( ! isset( $GLOBALS['clicksyncr_admin_bar'] ) || ! is_array( $GLOBALS['clicksyncr_admin_bar'] ) ) {
			$GLOBALS['clicksyncr_admin_bar'] = array(
				'failing' => 0,
				'updates' => array(),
				'links'   => false,
			);
		}
		$family            = &$GLOBALS['clicksyncr_admin_bar'];
		$family['failing'] = Val::int( $family['failing'] ?? 0 ) + $failing;
		$family['updates'] = Val::arr( $family['updates'] ?? null );
		foreach ( self::updates() as $file => $version ) {
			$family['updates'][ $file ] = $version;
		}

		$bar->add_menu(
			array(
				'id'    => self::MENU,
				'title' => '<span class="syncr-ml-ab-icon syncr-ab-icon"></span>'
					. '<span class="screen-reader-text">' . esc_html__( 'ClickSyncr', 'clicksyncr-for-mailerlite' ) . '</span>'
					. self::counter( Val::int( $family['failing'] ) )
					. self::update_counter( count( Val::arr( $family['updates'] ) ) ),
				'href'  => false,
				'meta'  => array( 'title' => esc_attr__( 'ClickSyncr', 'clicksyncr-for-mailerlite' ) ),
			)
		);

		$bar->add_menu(
			array(
				'parent' => self::MENU,
				'id'     => 'clicksyncr-ml-brand',
				'title'  => '<span class="syncr-ml-ab-brand">' . esc_html__( 'MailerLite', 'clicksyncr-for-mailerlite' ) . '</span>'
					. '<span class="syncr-ml-ab-plugin">' . esc_html__( 'ClickSyncr for MailerLite', 'clicksyncr-for-mailerlite' ) . '</span>',
				'href'   => false,
				'meta'   => array( 'class' => 'syncr-ml-ab-header' ),
			)
		);

		$this->add_updates( $bar );
		$this->add_forms( $bar, $grouped, $stats );
		$this->add_links( $bar );
	}

	/**
	 * @param array<string,array<int,string>>  $grouped
	 * @param array<string,SyncEntry>          $stats
	 */
	private function add_forms( \WP_Admin_Bar $bar, array $grouped, array $stats ): void {
		if ( array() === $grouped ) {
			$bar->add_menu(
				array(
					'parent' => self::MENU,
					'id'     => 'clicksyncr-ml-noforms',
					'title'  => esc_html__( 'No forms found', 'clicksyncr-for-mailerlite' ),
					'href'   => false,
				)
			);
			return;
		}

		foreach ( $grouped as $builder_value => $forms ) {
			$builder = Builder::tryFrom( $builder_value );
			if ( null === $builder ) {
				continue;
			}

			$bar->add_menu(
				array(
					'parent' => self::MENU,
					'id'     => 'clicksyncr-ml-group-' . $builder,
					'title'  => esc_html( Builder::label( $builder ) ),
					'href'   => false,
					'meta'   => array( 'class' => 'syncr-ml-ab-group' ),
				)
			);

			foreach ( $forms as $form_id => $title ) {
				$entry = $stats[ SyncStats::key( $builder, $form_id ) ] ?? null;

				$bar->add_menu(
					array(
						'parent' => self::MENU,
						'id'     => 'clicksyncr-ml-form-' . $builder . '-' . $form_id,
						'title'  => '<span class="syncr-ml-ab-name">' . esc_html( $title ) . '</span>' . self::pill( $entry ),
						'href'   => self::edit_url( $builder, $form_id ),
						'meta'   => array(
							'class' => 'syncr-ml-ab-form',
							'title' => self::tooltip( $entry ),
						),
					)
				);
			}
		}
	}

	private function add_links( \WP_Admin_Bar $bar ): void {

		$bar->add_menu(
			array(
				'parent' => self::MENU,
				'id'     => 'clicksyncr-ml-reviews',
				/* translators: %s: provider name */
				'title'  => esc_html( sprintf( __( 'Review the %s connector', 'clicksyncr-for-mailerlite' ), 'MailerLite' ) ),
				'href'   => Brand::review_url(),
				'meta'   => array(
					'class'  => 'syncr-ml-ab-link syncr-ml-ab-review',
					'target' => '_blank',
					'rel'    => 'noopener noreferrer',
				),
			)
		);

		if ( ! empty( Val::arr( $GLOBALS['clicksyncr_admin_bar'] ?? null )['links'] ) ) {
			return;
		}
		$GLOBALS['clicksyncr_admin_bar'] = array_merge( Val::arr( $GLOBALS['clicksyncr_admin_bar'] ?? null ), array( 'links' => true ) );

		$bar->add_group(
			array(
				'parent' => self::MENU,
				'id'     => self::LINKS_GROUP,
				'meta'   => array( 'class' => 'ab-sub-secondary' ),
			)
		);
		$links = array(
			'docs'    => array( __( 'Documentation', 'clicksyncr-for-mailerlite' ), self::campaign( Brand::docs_url(), 'docs' ) ),
			'support' => array( __( 'Support', 'clicksyncr-for-mailerlite' ), self::campaign( Brand::support_url(), 'support' ) ),
		);
		foreach ( $links as $id => $link ) {
			$bar->add_menu(
				array(
					'parent' => self::LINKS_GROUP,
					'id'     => 'clicksyncr-' . $id,
					'title'  => esc_html( $link[0] ),
					'href'   => $link[1],
					'meta'   => array(
						'class'  => 'syncr-ml-ab-link',
						'target' => '_blank',
						'rel'    => 'noopener noreferrer',
					),
				)
			);
		}

		if ( Edition::pro_active() ) {
			return;
		}

		$bar->add_menu(
			array(
				'parent' => self::LINKS_GROUP,
				'id'     => 'clicksyncr-upgrade',
				'title'  => esc_html__( 'Upgrade to Pro', 'clicksyncr-for-mailerlite' ),
				'href'   => self::campaign( Brand::upgrade_url(), 'upgrade' ),
				'meta'   => array(
					'class'  => 'syncr-ml-ab-upgrade',
					'target' => '_blank',
					'rel'    => 'noopener noreferrer',
				),
			)
		);
	}



	/**
	 * @return array<string,string> plugin file => new version
	 */
	private static function updates(): array {
		$known = get_site_transient( 'update_plugins' );
		if ( ! is_object( $known ) || ! isset( $known->response ) || ! is_array( $known->response ) ) {
			return array();
		}
		$out = array();
		foreach ( array( SYNCR_ML_BASENAME, self::PRO_BASENAME ) as $file ) {
			$row = $known->response[ $file ] ?? null;
			if ( is_object( $row ) && isset( $row->new_version ) && is_scalar( $row->new_version ) && '' !== (string) $row->new_version ) {
				$out[ $file ] = (string) $row->new_version;
			}
		}

		return $out;
	}

	private function add_updates( \WP_Admin_Bar $bar ): void {
		foreach ( self::updates() as $file => $version ) {
			$pro = self::PRO_BASENAME === $file;
			$bar->add_menu(
				array(
					'parent' => self::MENU,
					'id'     => $pro ? 'clicksyncr-update-pro' : 'clicksyncr-ml-update-lite',
					'title'  => esc_html(
						sprintf(
							/* translators: %s: version number */
							$pro ? __( 'ClickSyncr Pro update: %s', 'clicksyncr-for-mailerlite' ) : __( 'Update available: %s', 'clicksyncr-for-mailerlite' ),
							$version
						)
					),
					'href'   => admin_url( 'plugins.php?plugin_status=upgrade' ),
					'meta'   => array(
						'class' => 'syncr-ml-ab-update',
						'title' => esc_attr__( 'Open the plugin updates', 'clicksyncr-for-mailerlite' ),
					),
				)
			);
		}

		if ( Edition::pro_installed() && ! Edition::pro_active() ) {
			$bar->add_menu(
				array(
					'parent' => self::MENU,
					'id'     => 'clicksyncr-licence',
					'title'  => esc_html__( 'Activate your Pro license', 'clicksyncr-for-mailerlite' ),
					'href'   => admin_url( 'options-general.php?page=clicksyncr-pro' ),
					'meta'   => array( 'class' => 'syncr-ml-ab-update' ),
				)
			);
		}
	}

	private static function update_counter( int $count ): string {
		if ( $count < 1 ) {
			return '';
		}

		return sprintf(
			'<span class="wp-core-ui wp-ui-notification syncr-ml-ab-count syncr-ml-ab-count--update"><span aria-hidden="true">%1$d</span><span class="screen-reader-text">%2$s</span></span>',
			$count,
			esc_html(
				sprintf(
					/* translators: %s: number of plugin updates waiting. */
					_n( '%s update available', '%s updates available', $count, 'clicksyncr-for-mailerlite' ),
					number_format_i18n( $count )
				)
			)
		);
	}

	private static function campaign( string $url, string $content ): string {
		return Brand::campaign( $url, 'admin-bar', $content );
	}

	/**
	 * @param SyncEntry|null $entry
	 */
	private static function pill( ?array $entry ): string {
		if ( null === $entry ) {
			return '<span class="syncr-ml-ab-pill syncr-ml-ab-idle">' . esc_html__( 'no syncs yet', 'clicksyncr-for-mailerlite' ) . '</span>';
		}

		$parts = array();

		if ( $entry['ok'] > 0 ) {
			$parts[] = '<span class="syncr-ml-ab-ok">' . esc_html( number_format_i18n( Val::int( $entry['ok'] ) ) ) . '&nbsp;&#10003;</span>';
		}
		if ( SyncStats::is_failing( $entry ) ) {
			$parts[] = '<span class="syncr-ml-ab-fail">' . esc_html( number_format_i18n( Val::int( $entry['failed'] ) ) ) . '&nbsp;&#10007;</span>';
		}
		if ( $entry['degraded'] > 0 ) {
			$parts[] = '<span class="syncr-ml-ab-warn">' . esc_html( number_format_i18n( Val::int( $entry['degraded'] ) ) ) . '&nbsp;!</span>';
		}

		if ( array() === $parts ) {
			return '<span class="syncr-ml-ab-pill syncr-ml-ab-idle">' . esc_html__( 'no syncs yet', 'clicksyncr-for-mailerlite' ) . '</span>';
		}

		return '<span class="syncr-ml-ab-pill">' . implode( ' ', $parts ) . '</span>';
	}

	/**
	 * @param SyncEntry|null $entry
	 */
	private static function tooltip( ?array $entry ): string {
		if ( null === $entry ) {
			return esc_attr__( 'No submissions have synced to MailerLite yet.', 'clicksyncr-for-mailerlite' );
		}

		if ( SyncStats::is_failing( $entry ) ) {
			return esc_attr(
				sprintf(
					/* translators: %s: the error MailerLite returned. */
					__( 'Last error: %s', 'clicksyncr-for-mailerlite' ),
					Val::str_or( $entry['last_error'], __( 'unknown', 'clicksyncr-for-mailerlite' ) )
				)
			);
		}

		if ( $entry['degraded'] > 0 && array() !== Val::str_list( $entry['dropped'] ?? null ) ) {
			return esc_attr(
				sprintf(
					/* translators: %s: comma-separated MailerLite field keys. */
					__( 'Synced, but MailerLite rejected: %s', 'clicksyncr-for-mailerlite' ),
					implode( ', ', Val::str_list( $entry['dropped'] ?? null ) )
				)
			);
		}

		return esc_attr__( 'Syncing normally.', 'clicksyncr-for-mailerlite' );
	}

	private static function counter( int $count ): string {
		if ( $count < 1 ) {
			return '';
		}

		return sprintf(
			'<span class="wp-core-ui wp-ui-notification syncr-ml-ab-count"><span aria-hidden="true">%1$d</span><span class="screen-reader-text">%2$s</span></span>',
			$count,
			esc_html(
				sprintf(
					/* translators: %s: number of forms failing to sync. */
					_n( '%s form is failing to sync', '%s forms are failing to sync', $count, 'clicksyncr-for-mailerlite' ),
					number_format_i18n( $count )
				)
			)
		);
	}

	public static function edit_url( string $builder, int $form_id ): string {
		switch ( $builder ) {
			case Builder::CF7:
				return admin_url( 'admin.php?page=wpcf7&post=' . $form_id . '&action=edit&active-tab=clicksyncr-for-mailerlite' );
			case Builder::WPForms:
				return admin_url( 'admin.php?page=wpforms-builder&view=settings&form_id=' . $form_id . '&section=clicksyncr-for-mailerlite' );
			case Builder::FluentForms:
				return admin_url( 'admin.php?page=fluent_forms&form_id=' . $form_id . '&route=settings&sub_route=form_settings#/all-integrations' );
			case Builder::NinjaForms:
				return admin_url( 'admin.php?page=ninja-forms&form_id=' . $form_id );
			case Builder::Formidable:
				return admin_url( 'admin.php?page=formidable&frm_action=settings&id=' . $form_id );
			case Builder::Gravity:
				return admin_url( 'admin.php?page=gf_edit_forms&view=settings&subview=clicksyncr_mailerlite&id=' . $form_id );
			case Builder::Forminator:
				return admin_url( 'admin.php?page=forminator-cform-wizard&id=' . $form_id );
		}
		throw new \InvalidArgumentException( 'Unknown builder.' );
	}

	/**
	 * @return array<string,array<int,string>>
	 */
	private static function forms(): array {
		$cached = get_transient( self::FORMS_CACHE );
		if ( is_array( $cached ) ) {
			/**
			 * @var array<string,array<int,string>> $cached
			 */
			return $cached;
		}

		$grouped = array();
		foreach ( Builder::cases() as $builder ) {
			if ( ! Builder::is_active( $builder ) ) {
				continue;
			}

			$forms = self::forms_for( $builder );
			if ( array() !== $forms ) {
				$grouped[ $builder ] = $forms;
			}
		}

		set_transient( self::FORMS_CACHE, $grouped, self::CACHE_TTL );

		return $grouped;
	}

	/**
	 * @return array<int,string>
	 */
	private static function forms_for( string $builder ): array {
		switch ( $builder ) {
			case Builder::CF7:
				return self::from_posts( 'wpcf7_contact_form' );
			case Builder::WPForms:
				return self::from_posts( 'wpforms' );
			case Builder::FluentForms:
				return self::from_table( 'fluentform_forms', 'title' );
			case Builder::NinjaForms:
				return self::from_table( 'nf3_forms', 'title' );
			case Builder::Formidable:
				return self::from_table( 'frm_forms', 'name' );
			case Builder::Gravity:
				return self::from_gravity();
			case Builder::Forminator:
				return self::from_forminator();
		}
		throw new \InvalidArgumentException( 'Unknown builder.' );
	}

	/**
	 * @return array<int,string>
	 */
	private static function from_forminator(): array {
		if ( ! class_exists( 'Forminator_API' ) ) {
			return array();
		}

		$forms = array();
		foreach ( Val::arr( \Forminator_API::get_forms( null, 1, self::MAX_FORMS ) ) as $model ) {
			if ( ! is_object( $model ) ) {
				continue;
			}
			$id = Val::int( $model->id ?? 0 );
			if ( $id > 0 ) {
				$settings     = Val::arr( $model->settings ?? null );
				$forms[ $id ] = Val::str_or(
					$settings['formName'] ?? '',
					sprintf(
						/* translators: %d: form id. */
						__( 'Form %d', 'clicksyncr-for-mailerlite' ),
						$id
					)
				);
			}
		}

		return $forms;
	}

	/**
	 * @return array<int,string>
	 */
	private static function from_gravity(): array {
		if ( ! class_exists( 'GFAPI' ) ) {
			return array();
		}

		$forms = array();
		foreach ( array_slice( (array) \GFAPI::get_forms(), 0, self::MAX_FORMS ) as $form ) {
			$form = Val::arr( $form );
			$id   = Val::int( $form['id'] ?? 0 );
			if ( $id > 0 ) {
				$forms[ $id ] = Val::str_or(
					$form['title'] ?? '',
					sprintf(
						/* translators: %d: form id. */
						__( 'Form %d', 'clicksyncr-for-mailerlite' ),
						$id
					)
				);
			}
		}

		return $forms;
	}

	/**
	 * @return array<int,string>
	 */
	private static function from_posts( string $post_type ): array {
		$forms = array();
		foreach ( get_posts(
			array(
				'post_type'              => $post_type,
				'post_status'            => 'any',
				'posts_per_page'         => self::MAX_FORMS,
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		) as $post ) {
			$forms[ (int) $post->ID ] = Val::str_or(
				$post->post_title,
				sprintf(
					/* translators: %d: form id. */
					__( 'Form %d', 'clicksyncr-for-mailerlite' ),
					(int) $post->ID
				)
			);
		}

		return $forms;
	}

	/**
	 * @return array<int,string>
	 */
	private static function from_table( string $table, string $title_column ): array {
		global $wpdb;
		if ( ! $wpdb instanceof \wpdb ) {
			return array();
		}

		$name = $wpdb->prefix . $table;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- builder tables have no API for this; the result is cached in a transient by the caller.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, %i AS form_title FROM %i ORDER BY %i ASC LIMIT %d',
				$title_column,
				$name,
				$title_column,
				self::MAX_FORMS
			)
		);

		$forms = array();
		foreach ( Val::arr( $rows ) as $row ) {
			$vars = is_object( $row ) ? get_object_vars( $row ) : Val::arr( $row );
			$id   = Val::int( $vars['id'] ?? 0 );
			if ( $id > 0 ) {
				$forms[ $id ] = Val::str_or(
					$vars['form_title'] ?? '',
					sprintf(
						/* translators: %d: form id. */
						__( 'Form %d', 'clicksyncr-for-mailerlite' ),
						$id
					)
				);
			}
		}

		return $forms;
	}

	public function styles(): void {
		if ( ! $this->visible() ) {
			return;
		}

		wp_add_inline_style( 'admin-bar', self::css() );
	}

	private static function css(): string {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- inlined icon, not obfuscated code.
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="#ffffff">'
			. '<path d="M20 4H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4l-8 5-8-5V6l8 5 8-5v2z"/></svg>'
		);

		return '
		#wpadminbar #wp-admin-bar-' . self::MENU . ' .syncr-ml-ab-icon{background:url("' . $icon . '") center/18px no-repeat;width:26px;height:30px;float:left;margin-top:2px}
		#wpadminbar #wp-admin-bar-' . self::MENU . ' .syncr-ml-ab-count{background-color:#d63638;border-radius:9px;color:#fff;display:inline;margin-left:7px;padding:1px 7px 1px 6px!important}
		#wpadminbar #wp-admin-bar-' . self::MENU . ' .syncr-ml-ab-header>.ab-item{height:auto;line-height:1.5;padding:11px 12px 10px!important;border-bottom:1px solid rgba(255,255,255,.14);pointer-events:none}
		#wpadminbar #wp-admin-bar-' . self::MENU . ' .syncr-ml-ab-brand{color:#fff;font-weight:600;display:block}
		#wpadminbar #wp-admin-bar-' . self::MENU . ' .syncr-ml-ab-plugin{display:block;font-size:11px;color:#a7aaad;line-height:1.3}
		#wpadminbar #wp-admin-bar-' . self::MENU . ' .ab-sub-secondary{margin-top:6px}
		/* A group label belongs to the rows beneath it, so it sits far from what precedes it and close to what follows. */
		#wpadminbar #wp-admin-bar-' . self::MENU . ' .syncr-ml-ab-group>.ab-item{height:auto;line-height:1.4;padding:13px 12px 2px!important;font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:#8f9296!important;pointer-events:none}
		#wpadminbar #wp-admin-bar-' . self::MENU . ' .syncr-ml-ab-form>.ab-item{display:flex;justify-content:space-between;align-items:center;gap:18px;padding-left:20px!important;background:rgba(255,255,255,.04)}
		#wpadminbar #wp-admin-bar-' . self::MENU . ' .syncr-ml-ab-form>.ab-item:hover{background:rgba(255,255,255,.1)}
		#wpadminbar #wp-admin-bar-' . self::MENU . ' .syncr-ml-ab-name{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:230px}
		#wpadminbar #wp-admin-bar-' . self::MENU . ' .syncr-ml-ab-pill{font-size:11px;font-weight:600;flex-shrink:0;white-space:nowrap}
		#wpadminbar #wp-admin-bar-' . self::MENU . ' .syncr-ml-ab-ok{color:#00ba37}
		#wpadminbar #wp-admin-bar-' . self::MENU . ' .syncr-ml-ab-fail{color:#ff6b6b}
		#wpadminbar #wp-admin-bar-' . self::MENU . ' .syncr-ml-ab-warn{color:#dba617}
		#wpadminbar #wp-admin-bar-' . self::MENU . ' .syncr-ml-ab-idle{color:#787c82;font-weight:400}
		#wpadminbar #wp-admin-bar-' . self::MENU . ' .syncr-ml-ab-update>.ab-item{color:#fff!important;font-weight:600}
		#wpadminbar #wp-admin-bar-' . self::MENU . ' .syncr-ml-ab-update>.ab-item:hover{background:rgba(255,255,255,.1)}
		#wpadminbar #wp-admin-bar-' . self::MENU . ' .syncr-ml-ab-link>.ab-item{border-top:1px solid rgba(255,255,255,.1)}
		#wpadminbar #wp-admin-bar-' . self::MENU . ' li.syncr-ml-ab-upgrade{display:flex}
		#wpadminbar #wp-admin-bar-' . self::MENU . ' li.syncr-ml-ab-upgrade>.ab-item{display:inline-flex;align-items:center;justify-content:center;width:100%;margin:8px 12px;padding:6px 10px;border-radius:6px;background-color:#00be28;color:#fff!important;font-size:13px;font-weight:500;text-align:center;text-decoration:none;cursor:pointer;height:auto;line-height:1.4}
		#wpadminbar #wp-admin-bar-' . self::MENU . ' li.syncr-ml-ab-upgrade>.ab-item:hover{background-color:#00a522;color:#fff!important}
		/* Below the admin bar breakpoint core drops to icons only; the label would wrap the row. */
		@media screen and (max-width:782px){
			#wpadminbar #wp-admin-bar-' . self::MENU . ' .syncr-ml-ab-icon{background-size:24px;width:52px;height:46px;margin-top:0}
		}
		';
	}
}
