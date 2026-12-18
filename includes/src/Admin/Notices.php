<?php
/**
 * @package   clicksyncr-for-mailerlite
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\MailerLite\Admin;

use ClickSyncr\MailerLite\Core\Assets;
use ClickSyncr\MailerLite\Core\Brand;
use ClickSyncr\MailerLite\Core\Builder;
use ClickSyncr\MailerLite\Core\Provider;
use ClickSyncr\MailerLite\Core\SyncStats;
use ClickSyncr\MailerLite\Core\Val;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


final class Notices {

	public const ROUTE       = '/notices/act';
	private const REGISTRY   = 'clicksyncr_notices';
	private const OWNER      = 'clicksyncr_notices_owner';
	private const SCHEMA_KEY = 'clicksyncr_notices_schema';
	private const RETIRED    = 'clicksyncr_notices_retired';
	private const SCHEMA     = 2;
	private const META       = 'clicksyncr_notices';
	private const META_LAST  = 'clicksyncr_notice_last';
	private const FIRST_SEEN = 'clicksyncr_first_seen';
	private const HANDLE     = 'clicksyncr-notices';

	private const SNOOZE       = 30 * DAY_IN_SECONDS;
	private const SNOOZE_SHORT = 7 * DAY_IN_SECONDS;
	private const QUIET        = DAY_IN_SECONDS;
	private const WELCOME_DAYS = 30;
	private const REVIEW_DAYS  = 14;
	private const REVIEW_SYNCS = 25;
	private const GROUPS       = array( 'failing', 'onboarding', 'review' );

	public static function boot(): void {
		SetupLink::boot();
		add_action( 'admin_init', array( self::class, 'contribute' ), 5 );
		add_action( 'rest_api_init', array( self::class, 'contribute' ), 5 );
		if ( ! self::claim() ) {
			return;
		}
		add_action( 'admin_notices', array( self::class, 'render' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	private static function claim(): bool {
		$owner_key  = self::OWNER;
		$schema_key = self::SCHEMA_KEY;
		$owner      = Val::str( $GLOBALS[ $owner_key ] ?? '' );
		if ( '' !== $owner ) {
			if ( Provider::PREFIX === $owner ) {
				return true;
			}
			if ( Val::int( $GLOBALS[ $schema_key ] ?? 1 ) >= self::SCHEMA ) {
				return false;
			}
			self::retire( $owner );
		}
		$GLOBALS[ $owner_key ]  = Provider::PREFIX; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- one slot shared by every ClickSyncr connector.
		$GLOBALS[ $schema_key ] = self::SCHEMA; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- one slot shared by every ClickSyncr connector.

		return true;
	}

	private static function retire( string $prefix ): void {
		$retired_key            = self::RETIRED;
		$GLOBALS[ $retired_key ] = $prefix; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- one slot shared by every ClickSyncr connector.
		foreach ( get_declared_classes() as $class ) {
			if ( self::class !== $class && 1 === preg_match( '/^ClickSyncr\\\\[A-Za-z0-9_]+\\\\Admin\\\\Notices$/', $class ) ) {
				remove_action( 'admin_notices', array( $class, 'render' ) );
				remove_action( 'admin_enqueue_scripts', array( $class, 'enqueue' ) );
			}
		}
	}

	private static function retired_setup(): string {
		$retired_key = self::RETIRED;
		$prefix      = Val::str( $GLOBALS[ $retired_key ] ?? '' );
		if ( '' === $prefix ) {
			return '';
		}
		foreach ( get_declared_classes() as $class ) {
			if ( 1 === preg_match( '/^(ClickSyncr\\\\[A-Za-z0-9_]+)\\\\Core\\\\Provider$/', $class, $found )
				&& defined( $class . '::PREFIX' ) && constant( $class . '::PREFIX' ) === $prefix ) {
				$setup = $found[1] . '\\Admin\\SetupLink';
				if ( class_exists( $setup ) && method_exists( $setup, 'html' ) ) {
					return Val::str( $setup::html() );
				}
			}
		}

		return '';
	}

	public static function contribute(): void {
		if ( ! get_option( self::FIRST_SEEN ) ) {
			update_option( self::FIRST_SEEN, time(), false );
		}
		$registry = self::REGISTRY;
		$all      = Val::arr( $GLOBALS[ $registry ] ?? null );
		foreach ( self::entries() as $entry ) {
			$all[ Val::str( $entry['id'] ?? '' ) ] = $entry;
		}
		$GLOBALS[ $registry ] = $all; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- one slot shared by every ClickSyncr connector.
	}

	/**
	 * @return list<array<array-key,mixed>>
	 */
	public static function entries(): array {
		$provider = Provider::label();
		$syncs    = self::syncs();
		$entries  = array();

		$entries[] = array(
			'id'       => 'onboarding:' . Provider::PREFIX,
			'group'    => 'onboarding',
			'weight'   => Val::int( get_option( self::FIRST_SEEN, 0 ) ),
			'setup'    => array( SetupLink::class, 'html' ),
			'title'    => __( 'Welcome to ClickSyncr for MailerLite', 'clicksyncr-for-mailerlite' ),
			'message'  => __( 'Your forms can start sending subscribers to your email service as soon as you add its API key on the ClickSyncr tab of a form. If anything is unclear, we would rather you asked than guessed.', 'clicksyncr-for-mailerlite' ),
			'actions'  => array(

				self::action( __( 'Read the setup guide', 'clicksyncr-for-mailerlite' ), Brand::campaign( 'https://clicksyncr.com/integrations/mailerlite', 'notice', 'setup-guide' ), 'secondary' ),
				self::action( __( 'Dismiss', 'clicksyncr-for-mailerlite' ), '', 'link', 'dismiss' ),
			),
			'modifier' => 'onboarding',
			'top'      => true,
			'snooze'   => self::SNOOZE,
			'when'     => static fn (): bool => self::days_installed() <= self::WELCOME_DAYS && array() === SyncStats::all(),
		);

		$entries[] = array(
			'id'       => 'review:ml',
			'group'    => 'review',
			'weight'   => $syncs,
			'title'    => '',
			/* translators: 1: number of subscribers synced, 2: provider name */
			'message'  => sprintf( __( 'ClickSyncr has sent %1$d subscribers to %2$s from your forms. If it has saved you some work, a review on WordPress.org helps other people find it. If it has not, tell us instead and we will fix it.', 'clicksyncr-for-mailerlite' ), $syncs, $provider ),
			'actions'  => array(
				self::action( __( 'Leave a review', 'clicksyncr-for-mailerlite' ), Brand::review_url(), 'primary', 'dismiss' ),
				self::action( __( 'Maybe later', 'clicksyncr-for-mailerlite' ), '', 'link', 'snooze' ),
				self::action( __( 'I already did', 'clicksyncr-for-mailerlite' ), '', 'link', 'dismiss' ),
			),
			'modifier' => '',
			'top'      => true,
			'snooze'   => self::SNOOZE,
			'when'     => static fn (): bool => self::days_installed() >= self::REVIEW_DAYS && $syncs >= self::REVIEW_SYNCS,
		);

		foreach ( SyncStats::all() as $key => $entry ) {
			if ( ! SyncStats::is_failing( $entry ) ) {
				continue;
			}
			$parts   = explode( ':', (string) $key, 2 );
			$builder = Builder::tryFrom( $parts[0] );
			$form_id = Val::int( $parts[1] ?? 0 );
			if ( null === $builder || $form_id <= 0 ) {
				continue;
			}
			$entries[] = array(
				'id'       => 'failing:ml:' . $key,
				'group'    => 'failing',
				'weight'   => Val::int( $entry['last_error_at'] ?? 0 ),
				/* translators: %s: provider name */
				'title'    => sprintf( __( 'A form is not reaching %s', 'clicksyncr-for-mailerlite' ), $provider ),
				/* translators: 1: form builder name, 2: form id, 3: provider name, 4: the provider's last error */
				'message'  => sprintf( __( 'The last submission on %1$s form #%2$d did not reach %3$s: %4$s', 'clicksyncr-for-mailerlite' ), Builder::label( $builder ), $form_id, $provider, Val::str_or( Val::str( $entry['last_error'] ?? '' ), __( 'no reason was given', 'clicksyncr-for-mailerlite' ) ) ),
				'actions'  => array(
					self::action( __( 'Open the form', 'clicksyncr-for-mailerlite' ), AdminBar::edit_url( $builder, $form_id ), 'primary' ),
					self::action( __( 'Remind me in a week', 'clicksyncr-for-mailerlite' ), '', 'link', 'snooze' ),
				),
				'modifier' => 'failing',
				'top'      => true,
				'snooze'   => self::SNOOZE_SHORT,
				'when'     => null,
			);
		}

		$filtered = apply_filters( 'clicksyncr_ml_notices', $entries );

		return array_values( array_filter( is_array( $filtered ) ? $filtered : $entries, static fn ( $e ): bool => is_array( $e ) && '' !== Val::str( $e['id'] ?? '' ) ) );
	}

	/**
	 * @return array{label:string,url:string,style:string,act:string}
	 */
	public static function action( string $label, string $url = '', string $style = 'secondary', string $act = '' ): array {
		return array(
			'label' => $label,
			'url'   => $url,
			'style' => $style,
			'act'   => $act,
		);
	}

	/**
	 * @return array<array-key,mixed>|null
	 */
	public static function due( int $user_id = 0 ): ?array {
		$user_id = $user_id > 0 ? $user_id : get_current_user_id();
		if ( $user_id <= 0 ) {
			return null;
		}
		$state = self::state( $user_id );
		$best  = array();
		foreach ( Val::arr( $GLOBALS[ self::REGISTRY ] ?? null ) as $entry ) {
			$entry = Val::arr( $entry );
			$id    = Val::str( $entry['id'] ?? '' );
			$group = Val::str( $entry['group'] ?? '' );
			if ( ! in_array( $group, self::GROUPS, true ) ) {
				continue;
			}
			if ( self::hidden( $state, $id ) ) {
				continue;
			}
			$when = $entry['when'] ?? null;
			if ( is_callable( $when ) && true !== call_user_func( $when ) ) {
				continue;
			}
			if ( ! isset( $best[ $group ] ) || Val::int( $entry['weight'] ?? 0 ) > Val::int( $best[ $group ]['weight'] ?? 0 ) ) {
				$best[ $group ] = $entry;
			}
		}
		foreach ( self::GROUPS as $group ) {
			if ( ! isset( $best[ $group ] ) ) {
				continue;
			}
			$entry = $best[ $group ];
			$last  = Val::arr( get_user_meta( $user_id, self::META_LAST, true ) );
			if ( Val::str( $last['id'] ?? '' ) !== $entry['id'] && time() - Val::int( $last['at'] ?? 0 ) < self::QUIET ) {
				return null;
			}

			return $entry;
		}

		return null;
	}

	public static function on_our_screen(): bool {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}
		$screen = get_current_screen();
		if ( ! $screen instanceof \WP_Screen ) {
			return false;
		}
		if ( in_array( $screen->id, array( 'dashboard', 'plugins', 'plugins-network' ), true ) ) {
			return true;
		}
		foreach ( Builder::cases() as $builder ) {
			$page = Builder::admin_page( $builder );
			if ( '' !== $page && false !== strpos( $screen->id, $page ) ) {
				return true;
			}
		}

		return false;
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) || ! self::on_our_screen() ) {
			return;
		}
		foreach ( self::preview() as $sample ) {
			echo self::html( $sample ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped piece by piece in html().
		}
		if ( array() !== self::preview() ) {
			return;
		}
		$entry = self::due();
		if ( null === $entry ) {
			return;
		}
		$user_id = get_current_user_id();
		$last    = Val::arr( get_user_meta( $user_id, self::META_LAST, true ) );
		if ( Val::str( $last['id'] ?? '' ) !== $entry['id'] ) {
			update_user_meta(
				$user_id,
				self::META_LAST,
				array(
					'id' => $entry['id'],
					'at' => Val::int( $last['at'] ?? 0 ),
				)
			);
		}
		echo self::html( $entry ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped piece by piece in html().
	}

	/**
	 * @param array<array-key,mixed> $entry
	 */
	public static function html( array $entry ): string {
		$modifier = Val::str( $entry['modifier'] ?? '' );
		$out      = sprintf(
			'<div class="notice syncr-notice%s%s" role="status" data-syncr-notice="%s">',
			! empty( $entry['top'] ) ? ' inline' : '',
			'' === $modifier ? '' : ' syncr-notice--' . esc_attr( $modifier ),
			esc_attr( Val::str( $entry['id'] ?? '' ) )
		);
		$title    = Val::str( $entry['title'] ?? '' );
		if ( '' !== $title ) {
			$out .= '<p class="syncr-notice__title">' . esc_html( $title ) . '</p>';
		}
		$out .= '<p class="syncr-notice__body">' . esc_html( Val::str( $entry['message'] ?? '' ) ) . '</p>';
		$setup = $entry['setup'] ?? null;
		if ( 'onboarding' === Val::str( $entry['group'] ?? '' ) ) {
			$out .= is_callable( $setup ) ? Val::str( call_user_func( $setup ) ) : self::retired_setup();
		}
		$actions = Val::arr( $entry['actions'] ?? null );
		if ( array() !== $actions ) {
			$out .= '<p class="syncr-notice__actions">';
			foreach ( $actions as $action ) {
				$action = Val::arr( $action );
				$label  = Val::str( $action['label'] ?? '' );
				$url    = Val::str( $action['url'] ?? '' );
				$act    = Val::str( $action['act'] ?? '' );
				if ( '' === $label ) {
					continue;
				}
				$class = 'syncr-notice__action syncr-notice__action--' . sanitize_html_class( Val::str( $action['style'] ?? 'secondary' ) );
				$data  = '' === $act ? '' : ' data-syncr-act="' . esc_attr( $act ) . '"';
				if ( '' !== $url && wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( admin_url(), PHP_URL_HOST ) ) {
					$data .= ' target="_blank" rel="noopener noreferrer"';
				}
				$out .= '' !== $url
					? '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $url ) . '"' . $data . '>' . esc_html( $label ) . '</a>'
					: '<button type="button" class="' . esc_attr( $class ) . '"' . $data . '>' . esc_html( $label ) . '</button>';
			}
			$out .= '</p>';
		}

		return $out . '</div>';
	}

	public static function enqueue(): void {
		if ( ! current_user_can( 'manage_options' ) || ! self::on_our_screen() ) {
			return;
		}
		if ( null === self::due() && array() === self::preview() ) {
			return;
		}
		$css = SYNCR_ML_DIR . 'assets/css/admin.css';
		wp_enqueue_style( 'clicksyncr-ml-admin', SYNCR_ML_ASSETS . 'css/admin.css', array(), Assets::version( $css ) );
		$js = SYNCR_ML_DIR . 'assets/js/notices.js';
		wp_enqueue_script( self::HANDLE, SYNCR_ML_ASSETS . 'js/notices.js', array(), Assets::version( $js ), true );
		wp_localize_script(
			self::HANDLE,
			'clicksyncrNotices',
			array(
				'url'   => esc_url_raw( rest_url( 'clicksyncr-ml/v1' . self::ROUTE ) ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
			)
		);
	}

	public static function routes(): void {
		register_rest_route(
			'clicksyncr-ml/v1',
			self::ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'rest_act' ),
				'permission_callback' => array( \ClickSyncr\MailerLite\Core\Access::class, 'rest_permission' ),
			)
		);
	}

	public static function rest_act( \WP_REST_Request $request ): \WP_REST_Response {
		$params = Val::arr( $request->get_json_params() );
		$id     = Val::str( $params['id'] ?? $request->get_param( 'id' ) );
		$act    = Val::str( $params['act'] ?? $request->get_param( 'act' ) );
		$done   = self::act( $id, 'snooze' === $act ? 'snooze' : 'dismiss', get_current_user_id() );

		return new \WP_REST_Response( array( 'success' => $done ), $done ? 200 : 400 );
	}

	public static function act( string $id, string $act, int $user_id ): bool {
		$entry = Val::arr( Val::arr( $GLOBALS[ self::REGISTRY ] ?? null )[ $id ] ?? null );
		if ( array() === $entry || $user_id <= 0 ) {
			return false;
		}
		$state        = self::state( $user_id );
		$state[ $id ] = 'snooze' === $act
			? array( 'until' => time() + Val::int( $entry['snooze'] ?? self::SNOOZE ) )
			: array( 'dismissed' => true );
		update_user_meta( $user_id, self::META, $state );
		update_user_meta(
			$user_id,
			self::META_LAST,
			array(
				'id' => $id,
				'at' => time(),
			)
		);

		return true;
	}

	/**
	 * @return list<array<array-key,mixed>>
	 */
	public static function preview(): array {
		$want = Val::get( 'clicksyncr_notice' );
		if ( '' === $want ) {
			return array();
		}
		$all = array_values( Val::arr( $GLOBALS[ self::REGISTRY ] ?? null ) );
		if ( ! array_filter( $all, static fn ( $e ): bool => strncmp( Val::str( Val::arr( $e )['id'] ?? '' ), 'failing:', strlen( 'failing:' ) ) === 0 ) ) {
			$all[] = array(
				'id'       => 'failing:sample',
				'group'    => 'failing',
				'title'    => sprintf( /* translators: %s: provider name */ __( 'A form is not reaching %s', 'clicksyncr-for-mailerlite' ), Provider::label() ),
				/* translators: 1: form builder name, 2: form id, 3: provider name, 4: the provider's last error */
				'message'  => sprintf( __( 'The last submission on %1$s form #%2$d did not reach %3$s: %4$s', 'clicksyncr-for-mailerlite' ), Builder::label( Builder::CF7 ), 12, Provider::label(), __( 'the API key was rejected', 'clicksyncr-for-mailerlite' ) ),
				'actions'  => array( self::action( __( 'Open the form', 'clicksyncr-for-mailerlite' ), '#', 'primary' ), self::action( __( 'Remind me in a week', 'clicksyncr-for-mailerlite' ), '', 'link', 'snooze' ) ),
				'modifier' => 'failing',
				'top'      => true,
			);
		}
		if ( 'all' === $want ) {
			return array_map( static fn ( $e ): array => Val::arr( $e ), $all );
		}

		return array_values( array_filter( array_map( static fn ( $e ): array => Val::arr( $e ), $all ), static fn ( array $e ): bool => Val::str( $e['id'] ?? '' ) === $want ) );
	}

	/**
	 * @return array<array-key,array<array-key,mixed>>
	 */
	private static function state( int $user_id ): array {
		return array_map( static fn ( $state ): array => Val::arr( $state ), Val::arr( get_user_meta( $user_id, self::META, true ) ) );
	}

	/**
	 * @param array<array-key,array<array-key,mixed>> $state
	 */
	private static function hidden( array $state, string $id ): bool {
		$s = Val::arr( $state[ $id ] ?? null );
		if ( 0 === strpos( $id, 'onboarding:' ) && ! isset( $state[ $id ] ) ) {
			$s = Val::arr( $state['onboarding'] ?? null );
		}

		return ! empty( $s['dismissed'] ) || Val::int( $s['until'] ?? 0 ) > time();
	}


	public static function days_installed(): int {
		$since = Val::int( get_option( self::FIRST_SEEN, 0 ) );

		return $since > 0 ? (int) floor( ( time() - $since ) / DAY_IN_SECONDS ) : 0;
	}

	public static function syncs(): int {
		$total = 0;
		foreach ( SyncStats::all() as $entry ) {
			$total += Val::int( Val::arr( $entry )['ok'] ?? 0 );
		}

		return $total;
	}
}
