<?php
/**
 * @package clicksyncr-for-mailerlite
 * @author clicksyncr
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\MailerLite\Admin;

use ClickSyncr\MailerLite\Core\Access;
use ClickSyncr\MailerLite\Core\Assets;
use ClickSyncr\MailerLite\Core\Builder;
use ClickSyncr\MailerLite\Core\Provider;
use ClickSyncr\MailerLite\Core\Val;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SetupLink {

	private const FORMINATOR_NONCE = 'clicksyncr_ml_forminator_activate';

	public static function boot(): void {
		add_action( 'admin_init', array( self::class, 'forminator_activate' ) );
		add_action( 'frm_update_form', array( self::class, 'formidable_edited' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'fluentform/after_global_menu_render', array( self::class, 'module_notice' ) );
	}

	public static function forminator_ready(): bool {
		return function_exists( 'forminator_addon_is_active' )
			&& forminator_addon_is_active( 'clicksyncrml' )
			&& class_exists( 'Forminator_Clicksyncrml' )
			&& (bool) \Forminator_Clicksyncrml::get_instance()->is_authorized();
	}

	public static function forminator_activate(): void {
		$nonce = Val::get( 'clicksyncr_activate' );
		if ( '' === $nonce || 'forminator-cform-wizard' !== Val::get( 'page' ) || 'ml' !== Val::get( 'clicksyncr_setup' ) ) {
			return;
		}
		if ( ! Access::credentials() || ! Access::builder( Builder::Forminator ) || false === wp_verify_nonce( $nonce, self::FORMINATOR_NONCE ) ) {
			return;
		}
		if ( ! class_exists( 'Forminator_Clicksyncrml' ) || self::forminator_ready() ) {
			return;
		}
		$addon = \Forminator_Clicksyncrml::get_instance();
		if ( $addon instanceof \Forminator_Clicksyncrml ) {
			$addon->activate_for_forms();
		}
	}

	public static function module_notice(): void {
		if ( 'ml' !== Val::get( 'clicksyncr_enable' ) || 'fluent_forms_add_ons' !== Val::get( 'page' ) || ! Access::builder( Builder::FluentForms ) ) {
			return;
		}
		echo '<div class="notice notice-info fluentform-admin-notice"><p>' . esc_html__( 'Enable the ClickSyncr for MailerLite module below, then return to your form to connect it.', 'clicksyncr-for-mailerlite' ) . '</p></div>';
	}

	public static function enqueue(): void {
		wp_enqueue_script( 'clicksyncr-ml-form-picker', SYNCR_ML_ASSETS . 'js/form-picker.js', array(), Assets::version( SYNCR_ML_DIR . 'assets/js/form-picker.js' ), true );
		if ( 'ninja-forms' === Val::get( 'page' ) && Access::form( Builder::NinjaForms, Val::get_int( 'form_id' ) ) ) {
			$action = \ClickSyncr\MailerLite\Builders\NinjaForms::action_model( Val::get_int( 'form_id' ) );
			wp_localize_script( 'clicksyncr-ml-form-picker', 'clicksyncr_ml_picker', array( 'actionId' => null === $action ? 0 : Val::int( $action->get_id() ) ) );
		}
	}

	/** @param mixed $form_id */
	public static function formidable_edited( $form_id ): void {
		$form_id = Val::int( $form_id );
		if ( $form_id > 0 ) {
			update_option( 'clicksyncr_formidable_edited_' . $form_id, time(), false );
		}
	}

	/** @return array<string,list<array{id:int,title:string,modified:int,url:string}>> */
	public static function forms(): array {
		$groups = array();
		$left   = 50;
		foreach ( Builder::cases() as $builder ) {
			if ( $left <= 0 || ! Access::builder( $builder ) ) {
				continue;
			}
			$rows = self::rows( $builder );
			usort( $rows, static fn ( array $a, array $b ): int => array( $b['modified'], $b['id'] ) <=> array( $a['modified'], $a['id'] ) );
			foreach ( $rows as $row ) {
				if ( ! Access::form( $builder, $row['id'] ) ) {
					continue;
				}
				$row['url']           = self::edit_url( $builder, $row['id'] );
				$groups[ $builder ][] = $row;
				if ( --$left <= 0 ) {
					break;
				}
			}
		}

		return $groups;
	}

	private static function post_title( string $builder, \WP_Post $post ): string {
		if ( 'forminator' === $builder ) {
			$meta = Val::arr( get_post_meta( $post->ID, 'forminator_form_meta', true ) );
			$name = Val::str( Val::arr( $meta['settings'] ?? null )['formName'] ?? '' );
			if ( '' !== $name ) {
				return $name;
			}
		}

		return $post->post_title;
	}

	/** @return list<array{id:int,title:string,modified:int,url:string}> */
	private static function rows( string $builder ): array {
		global $wpdb;

		$post_types = array(
			'cf7'        => 'wpcf7_contact_form',
			'wpforms'    => 'wpforms',
			'forminator' => 'forminator_forms',
		);
		if ( isset( $post_types[ $builder ] ) ) {
			$posts = get_posts(
				array(
					'post_type'      => $post_types[ $builder ],
					'post_status'    => array( 'publish', 'draft', 'private' ),
					'posts_per_page' => 50,
					'orderby'        => 'modified',
					'order'          => 'DESC',
				)
			);
			return array_values(
				array_map(
					static fn ( \WP_Post $post ): array => array(
						'id'       => $post->ID,
						'title'    => self::post_title( $builder, $post ),
						'modified' => (int) strtotime( $post->post_modified_gmt ),
						'url'      => '',
					),
					$posts
				)
			);
		}
		$tables = array(
			'fluentforms' => array( 'fluentform_forms', 'title', 'updated_at' ),
			'ninjaforms'  => array( 'nf3_forms', 'title', 'updated_at' ),
			'formidable'  => array( 'frm_forms', 'name', 'created_at' ),
			'gravity'     => array( 'gf_form', 'title', 'date_updated' ),
		);
		if ( ! isset( $tables[ $builder ] ) || ! $wpdb instanceof \wpdb ) {
			return array();
		}
		[ $table, $title, $date ] = $tables[ $builder ];
		$where                    = 'gravity' === $builder ? 'WHERE is_trash = 0' : ( 'formidable' === $builder ? "WHERE is_template = 0 AND status <> 'trash' AND parent_form_id = 0" : '' );
		if ( 'formidable' === $builder ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = Val::arr( $wpdb->get_results( $wpdb->prepare( "SELECT id, name AS title, created_at AS modified FROM %i WHERE is_template = 0 AND status <> 'trash' AND parent_form_id = 0", $wpdb->prefix . 'frm_forms' ), ARRAY_A ) );
			if ( function_exists( 'wp_prime_option_caches' ) ) {
				$names = array_map( static fn ( $row ): string => 'clicksyncr_formidable_edited_' . Val::int( Val::arr( $row )['id'] ?? 0 ), $rows );
				foreach ( array_chunk( $names, 500 ) as $chunk ) {
					wp_prime_option_caches( $chunk );
				}
			}
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = Val::arr( $wpdb->get_results( $wpdb->prepare( "SELECT id, %i AS title, %i AS modified FROM %i $where ORDER BY %i DESC, id DESC LIMIT 50", $title, $date, $wpdb->prefix . $table, $date ), ARRAY_A ) );
		}
		$out = array();
		foreach ( $rows as $row ) {
			$row      = Val::arr( $row );
			$id       = Val::int( $row['id'] ?? 0 );
			$modified = (int) strtotime( Val::str( $row['modified'] ?? '' ) );
			if ( 'formidable' === $builder ) {
				$modified = max( $modified, Val::int( get_option( 'clicksyncr_formidable_edited_' . $id, 0 ) ) );
			}
			$out[] = array(
				'id'       => $id,
				'title'    => Val::str( $row['title'] ?? '' ),
				'modified' => $modified,
				'url'      => '',
			);
		}

		if ( 'formidable' === $builder ) {
			usort(
				$out,
				static function ( array $a, array $b ): int {
					$modified = $b['modified'] <=> $a['modified'];
					return 0 === $modified ? $b['id'] <=> $a['id'] : $modified;
				}
			);
			return array_slice( $out, 0, 50 );
		}
		return $out;
	}

	public static function edit_url( string $builder, int $form_id ): string {
		$url = AdminBar::edit_url( $builder, $form_id );
		if ( Builder::Gravity === $builder ) {
			$feeds = Val::arr( \ClickSyncr\MailerLite\Builders\GravityFeed::get_instance()->get_feeds( $form_id ) );
			$feed  = Val::arr( $feeds[0] ?? null );
			$url   = add_query_arg( 'fid', Val::int( $feed['id'] ?? 0 ), $url );
		}

		if ( Builder::FluentForms === $builder ) {
			if ( ! ( new \FluentForm\App\Services\Integrations\GlobalIntegrationService() )->isEnabled( 'clicksyncr_mailerlite' ) ) {
				return admin_url( 'admin.php?page=fluent_forms_add_ons&clicksyncr_enable=ml' );
			}
			$feed = \ClickSyncr\MailerLite\Builders\FluentForms::first_feed( $form_id );
			$url  = strstr( $url, '#', true ) . '#/all-integrations/' . Val::int( $feed['id'] ?? 0 ) . '/clicksyncr_mailerlite';
		}
		if ( Builder::NinjaForms === $builder ) {
			$action = \ClickSyncr\MailerLite\Builders\NinjaForms::action_model( $form_id );
			$url    = add_query_arg(
				array(
					'clicksyncr_setup'  => Provider::PREFIX,
					'clicksyncr_action' => null === $action ? 0 : Val::int( $action->get_id() ),
				),
				$url
			);
		}

		if ( Builder::Formidable === $builder ) {
			$url = add_query_arg( 'clicksyncr_setup', Provider::PREFIX, $url ) . '#email_settings';
		}
		if ( Builder::Forminator === $builder ) {
			$args = array( 'clicksyncr_setup' => Provider::PREFIX );
			if ( ! self::forminator_ready() ) {
				$args['clicksyncr_activate'] = wp_create_nonce( self::FORMINATOR_NONCE );
			}
			$url = add_query_arg( $args, $url ) . '#/integrations';
		}

		return $url;
	}

	public static function create_url( string $builder ): string {
		$paths = array(
			'cf7'         => 'admin.php?page=wpcf7-new',
			'wpforms'     => 'admin.php?page=wpforms-builder&view=setup',
			'fluentforms' => 'admin.php?page=fluent_forms&clicksyncr_create=ml',
			'ninjaforms'  => 'admin.php?page=ninja-forms#new-form',
			'formidable'  => 'admin.php?page=formidable&frm_action=new',
			'gravity'     => 'admin.php?page=gf_new_form',
			'forminator'  => 'admin.php?page=forminator-cform-wizard',
		);

		return admin_url( $paths[ $builder ] ?? 'plugins.php' );
	}

	public static function html(): string {
		$groups = self::forms();
		$count  = array_sum( array_map( 'count', $groups ) );
		if ( 1 === $count ) {
			$form = array_values( $groups )[0][0];
			/* translators: %s: form title. */
			$label = sprintf( __( 'Connect %s', 'clicksyncr-for-mailerlite' ), $form['title'] );
			return '<p><a class="button button-primary" href="' . esc_url( $form['url'] ) . '">' . esc_html( $label ) . '</a></p>';
		}
		if ( $count > 1 ) {
			$out = '<p><label class="screen-reader-text" for="clicksyncr-ml-form-picker">' . esc_html__( 'Choose a form', 'clicksyncr-for-mailerlite' ) . '</label><select id="clicksyncr-ml-form-picker" data-syncr-form-picker>';
			foreach ( $groups as $builder => $forms ) {
				$out .= '<optgroup label="' . esc_attr( Builder::label( $builder ) ) . '">';
				foreach ( $forms as $form ) {
					$out .= '<option value="' . esc_url( $form['url'] ) . '">' . esc_html( $form['title'] ) . '</option>';
				}
				$out .= '</optgroup>';
			}
			return $out . '</select> <button type="button" class="button button-primary" data-syncr-form-go>' . esc_html__( 'Go', 'clicksyncr-for-mailerlite' ) . '</button></p>';
		}
		$out = '';
		foreach ( Builder::cases() as $builder ) {
			if ( Access::builder( $builder ) ) {
				/* translators: %s: form builder name. */
				$label = sprintf( __( 'Create your first form in %s', 'clicksyncr-for-mailerlite' ), Builder::label( $builder ) );
				$out  .= '<p><a class="button button-primary" href="' . esc_url( self::create_url( $builder ) ) . '">' . esc_html( $label ) . '</a></p>';
			}
		}

		return $out;
	}
}
