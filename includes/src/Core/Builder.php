<?php

declare(strict_types=1);

namespace ClickSyncr\MailerLite\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


final class Builder {

	public const CF7 = 'cf7';
	public const WPForms = 'wpforms';
	public const FluentForms = 'fluentforms';
	public const NinjaForms = 'ninjaforms';
	public const Formidable = 'formidable';
	public const Gravity = 'gravity';
	public const Forminator = 'forminator';

	/** @return list<string> */
	public static function cases(): array {
		return array( self::CF7, self::WPForms, self::FluentForms, self::NinjaForms, self::Formidable, self::Gravity, self::Forminator );
	}

	// phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Backed-enum compatibility API.
	public static function tryFrom( string $value ): ?string {
		return in_array( $value, self::cases(), true ) ? $value : null;
	}

	public static function from( string $value ): string {
		if ( null === self::tryFrom( $value ) ) {
			$message = '"' . $value . '" is not a valid backing value for enum ' . self::class;
			throw class_exists( 'ValueError' ) ? new \ValueError( $message ) : new \Error( $message );
		}

		return $value;
	}

	public static function label( string $builder ): string {
		switch ( $builder ) {
			case self::CF7:
				return __( 'Contact Form 7', 'clicksyncr-for-mailerlite' );
			case self::WPForms:
				return __( 'WPForms', 'clicksyncr-for-mailerlite' );
			case self::FluentForms:
				return __( 'Fluent Forms', 'clicksyncr-for-mailerlite' );
			case self::NinjaForms:
				return __( 'Ninja Forms', 'clicksyncr-for-mailerlite' );
			case self::Formidable:
				return __( 'Formidable Forms', 'clicksyncr-for-mailerlite' );
			case self::Gravity:
				return __( 'Gravity Forms', 'clicksyncr-for-mailerlite' );
			case self::Forminator:
				return __( 'Forminator', 'clicksyncr-for-mailerlite' );
		}
		throw new \InvalidArgumentException( 'Unknown builder.' );
	}


	public static function names(): string {
		return implode( ', ', array_map( static fn ( string $builder ): string => self::label( $builder ), self::cases() ) );
	}

	public static function any_active(): bool {
		foreach ( self::cases() as $builder ) {
			if ( self::is_active( $builder ) ) {
				return true;
			}
		}

		return false;
	}


	public static function forms_url( string $builder ): string {
		switch ( $builder ) {
			case self::CF7:
				return admin_url( 'admin.php?page=wpcf7' );
			case self::WPForms:
				return admin_url( 'admin.php?page=wpforms-overview' );
			case self::FluentForms:
				return admin_url( 'admin.php?page=fluent_forms' );
			case self::NinjaForms:
				return admin_url( 'admin.php?page=ninja-forms' );
			case self::Formidable:
				return admin_url( 'admin.php?page=formidable' );
			case self::Gravity:
				return admin_url( 'admin.php?page=gf_edit_forms' );
			case self::Forminator:
				return admin_url( 'admin.php?page=forminator-cform' );
			default:
				throw class_exists( 'UnhandledMatchError' ) ? new \UnhandledMatchError() : new \Error( 'Unhandled match case' );
		}
	}


	public static function edit_url( string $builder, int $form_id ): string {
		switch ( $builder ) {
			case self::CF7:
				return admin_url( 'admin.php?page=wpcf7&post=' . $form_id . '&action=edit&active-tab=clicksyncr-for-mailerlite' );
			case self::WPForms:
				return admin_url( 'admin.php?page=wpforms-builder&view=settings&form_id=' . $form_id . '&section=clicksyncr-for-mailerlite' );
			case self::FluentForms:
				return admin_url( 'admin.php?page=fluent_forms&form_id=' . $form_id . '&route=settings&sub_route=form_settings#/all-integrations' );
			case self::NinjaForms:
				return admin_url( 'admin.php?page=ninja-forms&form_id=' . $form_id );
			case self::Formidable:
				return admin_url( 'admin.php?page=formidable&frm_action=settings&id=' . $form_id );
			case self::Gravity:
				$feed = '';
				if ( class_exists( '\\GFAPI' ) ) {
					$feeds = \GFAPI::get_feeds( null, $form_id, \ClickSyncr\MailerLite\Builders\GravityFeed::SLUG );
					$first = is_array( $feeds ) ? Val::arr( reset( $feeds ) ) : array();
					$feed  = Val::int( $first['id'] ?? 0 ) > 0 ? '&fid=' . Val::int( $first['id'] ) : '';
				}
				return admin_url( 'admin.php?page=gf_edit_forms&view=settings&subview=clicksyncr_mailerlite&id=' . $form_id . $feed );
			case self::Forminator:
				return admin_url( 'admin.php?page=forminator-cform-wizard&id=' . $form_id );
			default:
				throw class_exists( 'UnhandledMatchError' ) ? new \UnhandledMatchError() : new \Error( 'Unhandled match case' );
		}
	}

	/**
	 * @return list<string>
	 */
	public static function consent_types( string $builder ): array {
		switch ( $builder ) {
			case self::CF7:
				return array();
			case self::WPForms:
				return array( 'gdpr-checkbox', 'checkbox', 'radio', 'select' );
			case self::FluentForms:
				return array( 'input_checkbox', 'input_radio', 'select', 'terms_and_condition', 'gdpr_agreement' );
			case self::NinjaForms:
				return array( 'checkbox', 'listcheckbox', 'listradio', 'listselect' );
			case self::Formidable:
				return array( 'checkbox', 'radio', 'select' );
			case self::Gravity:
				return array( 'radio', 'select', 'checkbox', 'consent' );
			case self::Forminator:
				return array( 'checkbox', 'radio', 'select', 'gdprcheckbox', 'consent' );
			default:
				throw class_exists( 'UnhandledMatchError' ) ? new \UnhandledMatchError() : new \Error( 'Unhandled match case' );
		}
	}

	/**
	 * @return array<int,string>
	 */
	public static function forms( string $builder, int $limit ): array {
		switch ( $builder ) {
			case self::CF7:
				$rows = self::posts( 'wpcf7_contact_form', $limit );
				break;
			case self::WPForms:
				$rows = self::posts( 'wpforms', $limit );
				break;
			case self::FluentForms:
				$rows = self::table( 'fluentform_forms', 'title', $limit );
				break;
			case self::NinjaForms:
				$rows = self::table( 'nf3_forms', 'title', $limit );
				break;
			case self::Formidable:
				$rows = self::table( 'frm_forms', 'name', $limit );
				break;
			case self::Gravity:
				$rows = array_map( static fn ( $form ): array => array( Val::arr( $form )['id'] ?? 0, Val::arr( $form )['title'] ?? '' ), array_slice( Val::arr( \GFAPI::get_forms() ), 0, $limit ) );
				break;
			case self::Forminator:
				$rows = array_map( static fn ( object $model ): array => array( $model->id ?? 0, Val::arr( $model->settings ?? null )['formName'] ?? '' ), array_filter( Val::arr( \Forminator_API::get_forms( null, 1, $limit ) ), 'is_object' ) );
				break;
			default:
				throw class_exists( 'UnhandledMatchError' ) ? new \UnhandledMatchError() : new \Error( 'Unhandled match case' );
		}

		$forms = array();
		foreach ( $rows as [ $id, $title ] ) {
			$id = Val::int( $id );
			if ( $id > 0 ) {
				$forms[ $id ] = Val::str_or( $title, sprintf( /* translators: %d: form id. */ __( 'Form %d', 'clicksyncr-for-mailerlite' ), $id ) );
			}
		}

		return $forms;
	}

	/** @return array<int,array{0:mixed,1:mixed}> */
	private static function posts( string $post_type, int $limit ): array {
		$posts = get_posts(
			array(
				'post_type'              => $post_type,
				'post_status'            => 'any',
				'posts_per_page'         => $limit,
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		return array_map( static fn ( \WP_Post $post ): array => array( $post->ID, $post->post_title ), $posts );
	}

	/** @return array<int,array{0:mixed,1:mixed}> */
	private static function table( string $table, string $title_column, int $limit ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- builder tables have no API for this; the caller caches the result.
		$rows = Val::arr( $wpdb->get_results( $wpdb->prepare( 'SELECT id, %i FROM %i ORDER BY %i ASC LIMIT %d', $title_column, $wpdb->prefix . $table, $title_column, $limit ), ARRAY_N ) );
		return array_map( static fn ( $row ): array => array( Val::arr( $row )[0] ?? 0, Val::arr( $row )[1] ?? '' ), array_values( $rows ) );
	}

	/**
	 * @return class-string<\ClickSyncr\MailerLite\Builders\Adapter>|null
	 */
	public static function live_panel( string $builder ): ?string {
		switch ( $builder ) {
			case self::CF7:
				return \ClickSyncr\MailerLite\Builders\CF7::class;
			case self::WPForms:
				return \ClickSyncr\MailerLite\Builders\WPForms::class;
			default:
				return null;
		}
	}

	/**
	 * @return list<string>
	 */
	public static function default_types( string $builder ): array {
		switch ( $builder ) {
			case self::WPForms:
				return array( 'text', 'textarea', 'email', 'name', 'number', 'number-slider', 'select', 'radio', 'checkbox', 'phone', 'url', 'address', 'date-time', 'hidden' );
			default:
				return array();
		}
	}

	/**
	 * @return array<string,list<string>>
	 */
	public static function type_compat( string $builder ): array {
		switch ( $builder ) {
			case self::WPForms:
				return array(
					'number' => array( 'number', 'number-slider' ),
					'date'   => array( 'date-time' ),
				);
			case self::NinjaForms:
			case self::Formidable:
				return array(
					'number' => array( 'number' ),
					'date'   => array( 'date' ),
				);
			default:
				return array();
		}
	}


	public static function boot( string $builder ): void {
		switch ( $builder ) {
			case self::CF7:
				self::on(
					$builder,
					'plugins_loaded',
					static function (): void {
						( new \ClickSyncr\MailerLite\Builders\CF7() )->register();
						new \ClickSyncr\MailerLite\CF7\SubmissionHandler();
					}
				);
				return;
			case self::WPForms:
				self::on(
					$builder,
					'plugins_loaded',
					static function (): void {
						( new \ClickSyncr\MailerLite\Builders\WPForms() )->register();
						new \ClickSyncr\MailerLite\WPForms\SubmissionHandler();
					}
				);
				return;
			case self::FluentForms:
				self::on(
					$builder,
					'init',
					static function (): void {
						if ( class_exists( 'FluentForm\\App\\Http\\Controllers\\IntegrationManagerController' ) ) {
							new \ClickSyncr\MailerLite\Builders\FluentIntegration();
						}
					},
					20
				);
				return;
			case self::NinjaForms:
				self::on(
					$builder,
					'init',
					static function (): void {
						Ninja_Forms()->actions['clicksyncr_ml'] = new \ClickSyncr\MailerLite\Builders\NinjaAction();
					},
					0
				);
				return;
			case self::Formidable:
				self::on(
					$builder,
					'plugins_loaded',
					static function (): void {
						add_filter( 'frm_lite_form_actions', static fn ( $slugs ): array => array_merge( Val::arr( $slugs ), array( 'clicksyncr_ml' ) ) );
						add_filter( 'frm_registered_form_actions', static fn ( $actions ): array => Val::arr( $actions ) + array( 'clicksyncr_ml' => \ClickSyncr\MailerLite\Builders\FormidableAction::class ) );
						new \ClickSyncr\MailerLite\Formidable\Handler();
					}
				);
				return;
			case self::Gravity:
				self::on(
					$builder,
					'gform_loaded',
					static function (): void {
						\GFForms::include_feed_addon_framework();
						\GFAddOn::register( \ClickSyncr\MailerLite\Builders\GravityFeed::class );
					},
					5
				);
				return;
			case self::Forminator:
				self::on(
					$builder,
					'forminator_addons_loaded',
					static function (): void {
						require_once SYNCR_ML_DIR . 'includes/src/Forminator/Integration.php';
						require_once SYNCR_ML_DIR . 'includes/src/Builders/ForminatorFormSettings.php';
						require_once SYNCR_ML_DIR . 'includes/src/Forminator/FormHooks.php';
						\Forminator_Integration_Loader::get_instance()->register( 'Forminator_Clicksyncrml' );
					}
				);
				return;
			default:
				throw class_exists( 'UnhandledMatchError' ) ? new \UnhandledMatchError() : new \Error( 'Unhandled match case' );
		}
	}


	private static function on( string $builder, string $hook, callable $wire, int $priority = 10 ): void {
		add_action(
			$hook,
			function () use ( $builder, $wire ): void {
				if ( self::is_active( $builder ) ) {
					$wire();
				}
			},
			$priority
		);
	}

	public static function is_active( string $builder ): bool {
		switch ( $builder ) {
			case self::CF7:
				return class_exists( 'WPCF7' );
			case self::WPForms:
				return function_exists( 'wpforms' );
			case self::FluentForms:
				return defined( 'FLUENTFORM' );
			case self::NinjaForms:
				return class_exists( 'Ninja_Forms' );
			case self::Formidable:
				return class_exists( 'FrmFormAction' );
			case self::Gravity:
				return class_exists( 'GFForms' );
			case self::Forminator:
				return class_exists( 'Forminator' );
		}
		throw new \InvalidArgumentException( 'Unknown builder.' );
	}

	public static function admin_page( string $builder ): string {
		switch ( $builder ) {
			case self::CF7:
				return 'wpcf7';
			case self::WPForms:
				return 'wpforms-builder';
			case self::FluentForms:
				return 'fluent_forms';
			case self::NinjaForms:
				return 'ninja-forms';
			case self::Formidable:
				return 'formidable';
			case self::Gravity:
				return 'gf_edit_forms';
			case self::Forminator:
				return 'forminator-cform-wizard';
		}
		throw new \InvalidArgumentException( 'Unknown builder.' );
	}

	/** @return class-string<\ClickSyncr\MailerLite\Builders\Adapter> */
	public static function adapter( string $builder ): string {
		switch ( $builder ) {
			case self::CF7:
				return '\\ClickSyncr\\MailerLite\\Builders\\CF7';
			case self::WPForms:
				return '\\ClickSyncr\\MailerLite\\Builders\\WPForms';
			case self::FluentForms:
				return '\\ClickSyncr\\MailerLite\\Builders\\FluentForms';
			case self::NinjaForms:
				return '\\ClickSyncr\\MailerLite\\Builders\\NinjaForms';
			case self::Formidable:
				return '\\ClickSyncr\\MailerLite\\Builders\\Formidable';
			case self::Gravity:
				return '\\ClickSyncr\\MailerLite\\Builders\\Gravity';
			case self::Forminator:
				return '\\ClickSyncr\\MailerLite\\Builders\\Forminator';
		}
		throw new \InvalidArgumentException( 'Unknown builder.' );
	}

	public static function capability( string $builder ): string {
		switch ( $builder ) {
			case self::CF7:
				return 'wpcf7_edit_contact_forms';
			case self::WPForms:
				return 'wpforms_edit_forms';
			case self::FluentForms:
				return 'fluentform_forms_manager';
			case self::NinjaForms:
				return 'manage_options';
			case self::Formidable:
				return 'frm_edit_forms';
			case self::Gravity:
				return 'gravityforms_edit_forms';
			case self::Forminator:
				return 'manage_options';
		}
		throw new \InvalidArgumentException( 'Unknown builder.' );
	}

	/** @return list<\ClickSyncr\MailerLite\Builders\Adapter> */
	public static function adapters(): array {
		$out = array();
		foreach ( self::cases() as $builder ) {
			if ( ! self::is_active( $builder ) ) {
				continue; }
			$class = self::adapter( $builder );
			if ( class_exists( $class ) ) {
				$out[] = new $class(); }
		}
		return $out;
	}
}
