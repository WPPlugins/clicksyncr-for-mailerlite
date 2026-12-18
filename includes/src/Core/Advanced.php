<?php
/**
 * @package   clicksyncr-for-mailerlite
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\MailerLite\Core;

use ClickSyncr\MailerLite\Signals\Sharing;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


final class Advanced {

	public const OPTION         = 'syncr_ml_advanced';
	public const TOKEN_OPTION   = 'syncr_ml_log_token';
	public const REST_NAMESPACE = 'clicksyncr-ml/v1';
	public const PRO_BASENAME   = 'clicksyncr-pro/clicksyncr-pro.php';
	public const API_HOST       = 'connect.mailerlite.com';

	private const MAX_BYTES  = 2097152;
	private const TAIL_LINES = 500;
	private const AUTO_OFF   = 14 * DAY_IN_SECONDS;

	public static function boot(): void {
		Current::boot();
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		add_action( 'clicksyncr_ml_synced', array( self::class, 'observe_sync' ), 10, 4 );
		add_action( 'http_api_debug', array( self::class, 'observe_request' ), 10, 5 );
		register_shutdown_function( array( self::class, 'observe_shutdown' ) );
	}



	/**
	 * @return array{debug_log:bool,debug_until:int,sender_context:bool}
	 */
	public static function settings(): array {
		$raw = Val::arr( get_option( self::OPTION, array() ) );

		return array(
			'debug_log'      => ! empty( $raw['debug_log'] ),
			'debug_until'    => Val::int( $raw['debug_until'] ?? 0 ),
			'sender_context' => Context::email_enabled(),
		);
	}

	/**
	 * @param array<array-key,mixed> $patch
	 * @return array{debug_log:bool,debug_until:int,sender_context:bool}
	 */
	public static function update( array $patch ): array {
		$current     = self::settings();
		$switched_on = false;
		if ( array_key_exists( 'debug_log', $patch ) ) {
			$on                     = ! empty( $patch['debug_log'] );
			$switched_on            = $on && ! $current['debug_log'];
			$current['debug_log']   = $on;
			$current['debug_until'] = $on ? time() + self::AUTO_OFF : 0;
		}
		if ( array_key_exists( 'sender_context', $patch ) ) {

			Context::set_email_enabled( ! empty( $patch['sender_context'] ) );
			$current['sender_context'] = Context::email_enabled();
		}
		unset( $current['sender_context'] );
		update_option( self::OPTION, $current, false );
		$current['sender_context'] = Context::email_enabled();
		if ( $switched_on ) {
			self::ensure_dir();
			self::log( 'info', 'Debug log switched on; it switches itself off in 14 days.' );
		}

		return $current;
	}

	public static function logging(): bool {
		$s = self::settings();

		return $s['debug_log'] && time() < $s['debug_until'];
	}



	public static function dir(): string {
		$dir = self::base_dir();

		return rtrim( Val::str( apply_filters( 'clicksyncr_ml_log_dir', $dir ) ), '/' );
	}

	private static function base_dir(): string {
		$uploads = wp_upload_dir( null, false );
		if ( ! is_array( $uploads ) || ! empty( $uploads['error'] ) || '' === Val::str( $uploads['basedir'] ?? '' ) ) {
			return '';
		}

		return rtrim( Val::str( $uploads['basedir'] ), '/' ) . '/clicksyncr';
	}

	public static function path(): string {
		return self::dir() . '/clicksyncr-for-mailerlite-' . self::token() . '.log';
	}

	private static function token(): string {
		$token = Val::str( get_option( self::TOKEN_OPTION, '' ) );
		if ( ! preg_match( '/^[a-f0-9]{16}$/', $token ) ) {
			$token = substr( bin2hex( random_bytes( 8 ) ), 0, 16 );
			update_option( self::TOKEN_OPTION, $token, false );
		}

		return $token;
	}

	public static function ensure_dir(): bool {
		$dir = self::dir();
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		if ( ! is_file( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a guard file in our own directory.
		}
		if ( ! is_file( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "# ClickSyncr debug logs. Denied to the web; the plugin reads them itself.\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a guard file in our own directory.
		}

		return wp_is_writable( $dir );
	}

	/**
	 * @param array<array-key,mixed> $context
	 */
	public static function log( string $level, string $message, array $context = array() ): void {
		if ( ! self::logging() ) {
			return;
		}
		if ( ! self::ensure_dir() ) {
			return;
		}
		$path = self::path();
		clearstatcache( true, $path );
		if ( is_file( $path ) && filesize( $path ) > self::MAX_BYTES ) {

			rename( $path, $path . '.1' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- rotating our own log file.
		}
		$line = sprintf(
			"[%s] %s %s%s\n",
			gmdate( 'Y-m-d H:i:s' ),
			strtoupper( substr( $level, 0, 7 ) ),
			self::redact( $message ),
			array() === $context ? '' : ' ' . self::redact( (string) wp_json_encode( $context ) )
		);
		file_put_contents( $path, $line, FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- appending to our own log file.
	}

	public static function redact( string $text ): string {
		$shared = Credentials::shared();
		if ( '' !== $shared ) {
			$text = str_replace( $shared, '[key]', $text );
		}
		$text = (string) preg_replace( '/(bearer|token|api[_-]?key|x-api-key|authorization)(["\s:=]+)[A-Za-z0-9._\-]{8,}/i', '$1$2[key]', $text );
		$text = (string) preg_replace( '/\b[A-Za-z0-9_\-]{32,}\b/', '[token]', $text );
		$text = (string) preg_replace_callback(
			'/([A-Za-z0-9._%+\-])([A-Za-z0-9._%+\-]*)@([A-Za-z0-9.\-]+\.[A-Za-z]{2,})/',
			static fn ( array $m ): string => $m[1] . str_repeat( '*', max( 1, strlen( $m[2] ) ) ) . '@' . $m[3],
			$text
		);
		$text = (string) preg_replace_callback(
			'/([A-Za-z0-9._+\-])([A-Za-z0-9._+\-]*)%40([A-Za-z0-9.\-]+\.[A-Za-z]{2,})/i',
			static fn ( array $m ): string => $m[1] . str_repeat( '*', max( 1, strlen( $m[2] ) ) ) . '%40' . $m[3],
			$text
		);

		return $text;
	}

	/**
	 * @return list<string>
	 */
	public static function tail( int $lines = self::TAIL_LINES ): array {
		return self::tail_of( self::path(), $lines );
	}

	/**
	 * @return list<string>
	 */
	public static function tail_of( string $path, int $lines ): array {
		clearstatcache( true, $path );
		if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return array();
		}
		$size = (int) filesize( $path );
		if ( $size <= 0 ) {
			return array();
		}
		$chunk = min( $size, max( 65536, $lines * 400 ) );
		$fh    = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- reading the tail of a log file.
		if ( false === $fh ) {
			return array();
		}
		fseek( $fh, -$chunk, SEEK_END );
		$data = (string) fread( $fh, $chunk ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- see above.
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see above.
		$all = explode( "\n", rtrim( $data, "\n" ) );
		if ( $chunk < $size && count( $all ) > 1 ) {
			array_shift( $all );
		}

		return array_values( array_slice( $all, -$lines ) );
	}

	public static function clear(): bool {
		$path = self::path();
		foreach ( array( $path, $path . '.1' ) as $file ) {
			if ( is_file( $file ) ) {
				wp_delete_file( $file );
			}
		}
		if ( self::logging() ) {
			self::log( 'info', 'Debug log cleared by an administrator.' );
		}

		return ! is_file( $path . '.1' );
	}

	public static function site_log_path(): string {
		if ( defined( 'WP_DEBUG_LOG' ) ) {
			if ( is_string( WP_DEBUG_LOG ) && '' !== WP_DEBUG_LOG ) {
				return WP_DEBUG_LOG;
			}
			if ( WP_DEBUG_LOG ) {
				return WP_CONTENT_DIR . '/debug.log';
			}
		}
		$ini = Val::str( ini_get( 'error_log' ) );
		if ( '' !== $ini && ! in_array( strtolower( $ini ), array( 'syslog', 'stderr' ), true ) && is_file( $ini ) ) {
			return $ini;
		}

		return '';
	}

	/**
	 * @return list<string>
	 */
	public static function site_log_tail( bool $ours_only, int $lines = self::TAIL_LINES ): array {
		$all = self::tail_of( self::site_log_path(), $ours_only ? $lines * 4 : $lines );
		if ( ! $ours_only ) {
			return $all;
		}
		$needles = array( 'clicksyncr', 'syncr_ml', 'ClickSyncr\\MailerLite' );
		$kept    = array_values(
			array_filter(
				$all,
				static function ( string $line ) use ( $needles ): bool {
					foreach ( $needles as $n ) {
						if ( false !== stripos( $line, $n ) ) {
							return true;
						}
					}

					return false;
				}
			)
		);

		return array_slice( $kept, -$lines );
	}



	/**
	 * @param array<array-key,mixed>  $result
	 * @param array<string,string> $subscriber_data
	 */
	public static function observe_sync( array $result, array $subscriber_data, ?string $builder, int $form_id ): void {
		if ( ! self::logging() ) {
			return;
		}
		$outcome = ! empty( $result['skipped'] ) ? 'skipped' : ( ! empty( $result['success'] ) ? ( ! empty( $result['degraded'] ) ? 'degraded' : 'ok' ) : 'failed' );
		self::log(
			'failed' === $outcome ? 'error' : 'info',
			sprintf( 'sync %s', $outcome ),
			array(
				'builder' => null === $builder ? '' : $builder,
				'form'    => $form_id,
				'email'   => Val::str( $subscriber_data['email'] ?? '' ),
				'message' => Val::str( $result['message'] ?? '' ),
				'dropped' => Val::str_list( $result['dropped_fields'] ?? null ),
			)
		);
	}

	/**
	 * @param mixed                $response
	 * @param mixed $context
	 * @param mixed $class
	 * @param mixed $args
	 * @param mixed $url
	 */
	public static function observe_request( $response, $context, $class, $args, $url ): void {
		unset( $context, $class );
		if ( ! self::logging() || ! is_string( $url ) ) {
			return;
		}
		$host = Val::str( wp_parse_url( $url, PHP_URL_HOST ) );
		if ( ! ApiHost::allows( $url ) ) {
			return;
		}
		$args   = Val::arr( $args );
		$method = strtoupper( Val::str( $args['method'] ?? 'GET' ) );
		$path   = Val::str( wp_parse_url( $url, PHP_URL_PATH ) );
		$probe  = ! empty( $args['clicksyncr_ml_reachability'] ) && 'HEAD' === $method && ApiHost::base() . '/' === $url;
		if ( is_wp_error( $response ) || ! is_array( $response ) ) {
			self::log( $probe ? 'warning' : 'error', sprintf( '%s %s failed: %s', $method, $path, is_object( $response ) && method_exists( $response, 'get_error_message' ) ? (string) $response->get_error_message() : 'no response' ), array( 'host' => $host ) );

			return;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$ctx  = array(
			'host'   => $host,
			'status' => $code,
		);
		if ( $code >= 400 && ! $probe ) {
			$ctx['body'] = substr( (string) wp_remote_retrieve_body( $response ), 0, 300 );
		}
		self::log( $code >= 400 && ! $probe ? 'warning' : 'info', sprintf( '%s %s', $method, $path ), $ctx );
	}

	public static function observe_shutdown(): void {
		$last = error_get_last();
		if ( ! is_array( $last ) || ! in_array( (int) ( $last['type'] ), array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_RECOVERABLE_ERROR ), true ) ) {
			return;
		}
		$file = Val::str( $last['file'] );
		if ( ! defined( 'SYNCR_ML_DIR' ) || strncmp( $file, (string) SYNCR_ML_DIR, strlen( (string) SYNCR_ML_DIR ) ) !== 0 ) {
			return;
		}
		self::log(
			'fatal',
			Val::str( $last['message'] ),
			array(
				'file' => basename( $file ),
				'line' => Val::int( $last['line'] ),
			)
		);
	}



	public static function refresh(): int {
		global $wpdb;
		if ( ! $wpdb instanceof \wpdb ) {
			return 0;
		}
		$like  = $wpdb->esc_like( '_transient_syncr_ml_cat_' ) . '%';
		$names = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- finding our own transients by prefix.
		$n     = 0;
		foreach ( (array) $names as $name ) {
			$key = (string) substr( Val::str( $name ), strlen( '_transient_' ) );
			if ( '' !== $key && delete_transient( $key ) ) {
				++$n;
			}
		}
		self::log( 'info', sprintf( 'Provider cache refreshed: %d entries dropped.', $n ) );

		return $n;
	}

	public static function report(): string {
		global $wpdb;
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$lines   = array();
		$section = static function ( string $title ) use ( &$lines ): void {
			$lines[] = '';
			$lines[] = '== ' . $title;
		};
		$row     = static function ( string $k, $v ) use ( &$lines ): void {
			$lines[] = str_pad( $k . ':', 26 ) . ( is_bool( $v ) ? ( $v ? 'yes' : 'no' ) : Val::str( is_scalar( $v ) ? (string) $v : '' ) );
		};

		$lines[] = 'ClickSyncr for MailerLite system report, ' . gmdate( 'Y-m-d H:i' ) . ' UTC';

		$section( 'ClickSyncr' );
		$row( 'Connector', 'clicksyncr-for-mailerlite ' . ( defined( 'SYNCR_ML_VER' ) ? SYNCR_ML_VER : '' ) );
		$row( 'Pro', Edition::pro_installed() ? Edition::pro_version() . ( Edition::pro_active() ? ' (active)' : ' (installed, not active)' ) : 'not installed' );
		$row( 'Keys', Credentials::per_form() ? 'one per form' : 'site key until an administrator opens the dashboard' );
		$row( 'Debug log', self::logging() ? 'on until ' . gmdate( 'Y-m-d H:i', self::settings()['debug_until'] ) . ' UTC' : 'off' );
		$row( 'Site log', '' === self::site_log_path() ? 'none' : basename( self::site_log_path() ) );
		$forms = 0;
		foreach ( SyncStats::all() as $entry ) {
			++$forms;
		}
		$row( 'Forms with sync history', $forms );

		$section( 'Provider reachability' );
		$start = microtime( true );
		$probe = wp_remote_head(
			ApiHost::base() . '/',
			array(
				'clicksyncr_ml_reachability' => true,
				'timeout'     => 5,
				'redirection' => 0,
			)
		);
		$row( 'Host', Val::str( wp_parse_url( ApiHost::base(), PHP_URL_HOST ) ) );
		$row( 'Answer', $probe instanceof \WP_Error ? 'error: ' . $probe->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $probe ) . ' in ' . (int) round( ( microtime( true ) - $start ) * 1000 ) . ' ms' );

		$section( 'Form builders' );
		foreach ( Builder::cases() as $b ) {
			$row( Builder::label( $b ), Builder::is_active( $b ) ? 'active' : 'absent' );
		}

		$section( 'WordPress' );
		$row( 'Site', home_url() );
		$row( 'WordPress', get_bloginfo( 'version' ) );
		$row( 'Multisite', is_multisite() );
		$row( 'Language', get_locale() );
		$row( 'Timezone', wp_timezone_string() );
		$row( 'WP_DEBUG', defined( 'WP_DEBUG' ) && WP_DEBUG );
		$row( 'WP_MEMORY_LIMIT', defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : '' );
		$row( 'Cron', defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'DISABLE_WP_CRON set' : 'WP-Cron' );
		$theme = wp_get_theme();
		$row( 'Theme', $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) );

		$section( 'Server' );
		$row( 'PHP', PHP_VERSION );
		$row( 'memory_limit', ini_get( 'memory_limit' ) );
		$row( 'max_execution_time', ini_get( 'max_execution_time' ) );
		$row( 'upload_max_filesize', ini_get( 'upload_max_filesize' ) );
		$row( 'cURL', function_exists( 'curl_version' ) ? Val::str( curl_version()['version'] ?? '' ) : 'absent' );
		$row( 'OpenSSL', defined( 'OPENSSL_VERSION_TEXT' ) ? OPENSSL_VERSION_TEXT : 'absent' );
		$row( 'Database', $wpdb instanceof \wpdb ? $wpdb->db_version() : '' );
		$row( 'Web server', isset( $_SERVER['SERVER_SOFTWARE'] ) && is_string( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '' );

		$section( 'Active plugins' );
		$active  = (array) get_option( 'active_plugins', array() );
		$updates = get_site_transient( 'update_plugins' );
		foreach ( get_plugins() as $file => $data ) {
			if ( ! in_array( $file, $active, true ) ) {
				continue;
			}
			$pending = is_object( $updates ) && isset( $updates->response[ $file ]->new_version ) ? ' (update ' . Val::str( $updates->response[ $file ]->new_version ) . ' pending)' : '';
			$lines[] = ( SYNCR_ML_BASENAME === $file ? Brand::name() : Val::str( $data['Name'] ?? $file ) ) . ' ' . Val::str( $data['Version'] ?? '' ) . $pending;
		}

		$section( 'Last lines of the debug log' );
		foreach ( array_slice( self::tail( 20 ), -20 ) as $line ) {
			$lines[] = $line;
		}
		$section( 'Last lines of the site log' );
		foreach ( self::site_log_tail( true, 20 ) as $line ) {
			$lines[] = self::redact( $line );
		}

		return implode( "\n", $lines ) . "\n";
	}




	public static function routes(): void {
		$routes = array(
			'/advanced/settings'    => 'rest_settings',
			'/advanced/log'         => 'rest_log',
			'/advanced/log-clear'   => 'rest_log_clear',
			'/advanced/report'      => 'rest_report',
			'/advanced/refresh'     => 'rest_refresh',
			'/advanced/stats'       => 'rest_stats',
			'/advanced/stats-reset' => 'rest_stats_reset',
			'/advanced/test'        => 'rest_test',
			'/advanced/form-reset'  => 'rest_form_reset',
			'/advanced/found-key'   => 'rest_found_key',
		);
		foreach ( $routes as $route => $callback ) {
			register_rest_route(
				self::REST_NAMESPACE,
				$route,
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, $callback ),
					'permission_callback' => array( self::class, 'permitted' ),
				)
			);
		}
		register_rest_route(
			self::REST_NAMESPACE,
			'/advanced/current',
			array(
				'methods'             => 'POST',
				'callback'            => array( Current::class, 'save' ),
				'permission_callback' => array( self::class, 'permitted' ),
			)
		);
		if ( class_exists( Sharing::class ) ) {
			register_rest_route(
				self::REST_NAMESPACE,
				'/advanced/sharing',
				array(
					'methods'             => 'POST',
					'callback'            => array( Sharing::class, 'save' ),
					'permission_callback' => array( self::class, 'permitted' ),
				)
			);
		}
		register_rest_route(
			self::REST_NAMESPACE,
			'/advanced/log-download',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'rest_log_download' ),
				'permission_callback' => array( self::class, 'permitted' ),
			)
		);
	}

	/** @return true|\WP_Error */
	public static function permitted( \WP_REST_Request $request ) {
		return Access::rest_permission( $request );
	}

	/**
	 * @return array<array-key,mixed>
	 */
	private static function body( \WP_REST_Request $request ): array {
		return Val::arr( $request->get_json_params() );
	}

	public static function rest_settings( \WP_REST_Request $request ): \WP_REST_Response {
		$body  = self::body( $request );
		$patch = array();
		foreach ( array( 'debug_log', 'sender_context' ) as $k ) {
			if ( array_key_exists( $k, $body ) ) {
				$patch[ $k ] = ! empty( $body[ $k ] );
			}
		}

		return new \WP_REST_Response(
			array(
				'success'  => true,
				'settings' => self::update( $patch ),
				'logging'  => self::logging(),
			)
		);
	}

	public static function rest_log( \WP_REST_Request $request ): \WP_REST_Response {
		$body   = self::body( $request );
		$source = 'site' === Val::str( $body['source'] ?? '' ) ? 'site' : 'own';
		if ( 'site' === $source ) {
			$path  = self::site_log_path();
			$lines = self::site_log_tail( empty( $body['all'] ) );
			$lines = array_map( array( self::class, 'redact' ), $lines );
		} else {
			$path  = self::path();
			$lines = self::tail();
		}

		return new \WP_REST_Response(
			array(
				'success' => true,
				'source'  => $source,
				'filtered' => 'site' === $source && empty( $body['all'] ),
				'exists'  => '' !== $path && is_file( $path ),
				'path'    => '' === $path ? '' : basename( $path ),
				'size'    => '' !== $path && is_file( $path ) ? (int) filesize( $path ) : 0,
				'lines'   => $lines,
				'logging' => self::logging(),
			)
		);
	}

	public static function rest_log_clear(): \WP_REST_Response {
		return new \WP_REST_Response( array( 'success' => self::clear() ) );
	}

	public static function rest_log_download(): void {
		$path = self::path();
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="clicksyncr-for-mailerlite-debug-' . gmdate( 'Ymd-His' ) . '.log"' );
		if ( is_file( $path ) ) {
			readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming our own log file to an administrator.
		}
		exit;
	}

	public static function rest_report(): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'success' => true,
				'report'  => self::report(),
			)
		);
	}

	public static function rest_refresh(): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'success' => true,
				'dropped' => self::refresh(),
			)
		);
	}

	public static function rest_stats( \WP_REST_Request $request ): \WP_REST_Response {
		$body = self::body( $request );
		$builder = Builder::tryFrom( Val::str( $body['builder'] ?? '' ) );
		$form_id = Val::int( $body['form_id'] ?? 0 );
		if ( null === $builder || $form_id <= 0 ) {
			return new \WP_REST_Response( array( 'success' => false ), 400 );
		}
		$response = array(
			'success' => true,
			'html'    => self::stats_html( $builder, $form_id ),
			'ready'   => self::test_ready( $builder, $form_id ),
		);
		if ( Builder::NinjaForms === $builder && true === ( $body['refresh_panel'] ?? false ) ) {
			$adapter = new \ClickSyncr\MailerLite\Builders\NinjaForms();
			$response['panel'] = BuilderPanel::render( $adapter, $form_id, $adapter->values( $form_id ) );
		}
		return new \WP_REST_Response( $response );
	}

	public static function rest_stats_reset( \WP_REST_Request $request ): \WP_REST_Response {
		$body    = self::body( $request );
		$builder = Builder::tryFrom( Val::str( $body['builder'] ?? '' ) );
		$form_id = Val::int( $body['form_id'] ?? 0 );
		if ( null === $builder || $form_id <= 0 ) {
			return new \WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'Unknown form.', 'clicksyncr-for-mailerlite' ),
				),
				400
			);
		}
		SyncStats::forget( $builder, $form_id );

		return new \WP_REST_Response( array( 'success' => true ) );
	}

	public static function rest_test( \WP_REST_Request $request ): \WP_REST_Response {
		$body    = self::body( $request );
		$builder = Builder::tryFrom( Val::str( $body['builder'] ?? '' ) );
		$form_id = Val::int( $body['form_id'] ?? 0 );
		$email   = sanitize_email( Val::str( $body['email'] ?? '' ) );
		if ( null === $builder || $form_id <= 0 ) {
			return new \WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'Unknown form.', 'clicksyncr-for-mailerlite' ),
				),
				400
			);
		}
		if ( ! is_email( $email ) ) {
			return new \WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'Enter a valid email address for the test.', 'clicksyncr-for-mailerlite' ),
				),
				400
			);
		}
		$class = Builder::adapter( $builder );
		if ( ! class_exists( $class ) ) {
			return new \WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'That form builder is not active.', 'clicksyncr-for-mailerlite' ),
				),
				400
			);
		}
		/**
		 * @var \ClickSyncr\MailerLite\Builders\Adapter $adapter
		 */
		$adapter = new $class();
		$values  = $adapter->values( $form_id );
		$key     = $adapter->key( $form_id );
		$group   = Val::str( $values['group_id'] ?? '' );
		if ( '' === $key || '' === $group ) {
			return new \WP_REST_Response(
				array(
					'success' => false,
					'message' => self::not_ready_message(),
				),
				400
			);
		}
		self::log(
			'info',
			'test send requested',
			array(
				'builder' => $builder,
				'form'    => $form_id,
				'email'   => $email,
			)
		);
		$sent    = array();
		$observe = static function ( $r, $subscriber ) use ( &$sent ): void {
			unset( $r );
			$sent = Val::arr( $subscriber );
		};
		add_action( 'clicksyncr_ml_synced', $observe, 1, 2 );
		$result = SubscriberSync::push(
			$key,
			$group,
			array(
				'email' => $email,
				'name'  => 'ClickSyncr test',
			),
			StatusResolver::resolve( StatusPreference::from_setting( $values['status_preference'] ?? '' ), Val::str( $values['consent_field'] ?? '' ), array() ),
			$builder,
			$form_id,
			array()
		);
		remove_action( 'clicksyncr_ml_synced', $observe, 1 );

		$reason = rtrim( trim( Val::str( $result['message'] ?? '' ) ), '.' );
		if ( '' === $reason ) {
			$reason = __( 'Nothing was sent', 'clicksyncr-for-mailerlite' );
		}

		return new \WP_REST_Response(
			array(
				'success' => ! empty( $result['success'] ) || ! empty( $result['skipped'] ),
				'skipped' => ! empty( $result['skipped'] ),
				'sent'    => self::scalars( $sent ),
				'stored'  => self::stored( $result ),
				'message' => ! empty( $result['skipped'] )
					/* translators: %s: the reason the sync engine gave */
					? sprintf( __( 'Skipped: %s. A test carries no form answers, so a consent gate or an answer rule on this form sees an empty submission.', 'clicksyncr-for-mailerlite' ), $reason )
					: Val::str( $result['message'] ?? '' ),
				'dropped' => Val::str_list( $result['dropped_fields'] ?? null ),
			)
		);
	}



	/**
	 * @return list<array<array-key,mixed>>
	 */
	public static function rows( string $builder, int $form_id ): array {
		$id = static fn ( string $part ): string => 'clicksyncr-for-mailerlite-adv-' . $part;
		$s  = self::settings();
		$b  = Builder::tryFrom( $builder );

		$stats_html = self::stats_html( $b, $form_id ) . '<div class="syncr-actions"><button type="button" class="button" id="' . $id( 'stats-reset' ) . '">' . esc_html__( 'Reset counters', 'clicksyncr-for-mailerlite' ) . '</button> <span id="' . $id( 'stats-feedback' ) . '" aria-live="polite"></span></div>';

		$log_html = '<label class="syncr-adv__toggle"><input type="checkbox" id="' . $id( 'debug' ) . '"' . checked( self::logging(), true, false ) . ' /> '
			. esc_html__( 'Write a debug log', 'clicksyncr-for-mailerlite' ) . '</label>'
			. '<p class="description" id="' . $id( 'debug-state' ) . '">' . esc_html(
				self::logging()
				/* translators: %s: date */
				? sprintf( __( 'On until %s, then off by itself. Keys and addresses are redacted as they are written.', 'clicksyncr-for-mailerlite' ), wp_date( Val::str_or( get_option( 'date_format' ), 'Y-m-d' ), $s['debug_until'] ) )
				: __( 'Off. When on, every request to the provider and every sync outcome is written to a private file for 14 days.', 'clicksyncr-for-mailerlite' )
			) . '</p>'
			. '<div class="syncr-adv__viewer">'
			. '<div class="syncr-adv__tabs">'
			. '<button type="button" class="button button-small is-active" aria-pressed="true" data-syncr-log="own">' . esc_html__( 'Plugin log', 'clicksyncr-for-mailerlite' ) . '</button> '
			. '<button type="button" class="button button-small" aria-pressed="false" data-syncr-log="site">' . esc_html__( 'Site errors', 'clicksyncr-for-mailerlite' ) . '</button> '
			. '<label class="syncr-adv__auto"><input type="checkbox" id="' . $id( 'log-auto' ) . '" /> ' . esc_html__( 'Auto-refresh', 'clicksyncr-for-mailerlite' ) . '</label>'
			. '</div>'
			. '<pre class="syncr-adv__log" id="' . $id( 'log' ) . '" tabindex="0">' . esc_html__( 'Open the log to read it.', 'clicksyncr-for-mailerlite' ) . '</pre>'
			. '<p class="description" id="' . $id( 'log-meta' ) . '"></p>'
			. '<div class="syncr-actions">'
			. '<button type="button" class="button" id="' . $id( 'log-open' ) . '">' . esc_html__( 'Open', 'clicksyncr-for-mailerlite' ) . '</button> '
			. '<button type="button" class="button" id="' . $id( 'log-clear' ) . '">' . esc_html__( 'Clear', 'clicksyncr-for-mailerlite' ) . '</button> '
			. '<button type="button" class="button" id="' . $id( 'log-download' ) . '">' . esc_html__( 'Download', 'clicksyncr-for-mailerlite' ) . '</button>'
			. '</div></div>';

		$report_html = '<textarea class="syncr-adv__report" id="' . $id( 'report' ) . '" rows="10" readonly spellcheck="false" placeholder="' . esc_attr__( 'Build the report to see it here.', 'clicksyncr-for-mailerlite' ) . '"></textarea>'
			. '<div class="syncr-actions">'
			. '<button type="button" class="button" id="' . $id( 'report-build' ) . '">' . esc_html__( 'Build report', 'clicksyncr-for-mailerlite' ) . '</button> '
			. '<button type="button" class="button" id="' . $id( 'report-copy' ) . '" disabled>' . esc_html__( 'Copy', 'clicksyncr-for-mailerlite' ) . '</button> '
			. '<a class="button" id="' . $id( 'report-mail' ) . '" href="' . esc_url( Brand::campaign( Brand::support_url(), 'panel', $builder . '-report' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open support', 'clicksyncr-for-mailerlite' ) . '</a> '
			. '<span id="' . $id( 'report-feedback' ) . '" aria-live="polite"></span></div>';

		$refresh_html = '<div class="syncr-actions"><button type="button" class="button" id="' . $id( 'refresh' ) . '">' . esc_html__( 'Refresh now', 'clicksyncr-for-mailerlite' ) . '</button> <span id="' . $id( 'refresh-feedback' ) . '" aria-live="polite"></span></div>';

		$site = __( 'For every form on this site.', 'clicksyncr-for-mailerlite' );

		$context_html = '<label class="syncr-adv__toggle"><input type="checkbox" id="' . $id( 'context' ) . '"' . checked( $s['sender_context'], true, false ) . ' /> '
			. esc_html__( 'Add sender context to notification emails', 'clicksyncr-for-mailerlite' ) . '</label>'
			. '<p class="description">' . esc_html__( 'Four lines at the end of every email a form sends to the site owner, in every form builder: the page, form, time, and browser. Emails addressed to the visitor are left alone. On until you switch it off.', 'clicksyncr-for-mailerlite' ) . '</p>'
			. '<pre class="syncr-adv__sample">' . esc_html( __( 'URL', 'clicksyncr-for-mailerlite' ) . ': https://example.com/contact' . "\n" . __( 'Form', 'clicksyncr-for-mailerlite' ) . ': Contact (#12)' . "\n" . __( 'Time', 'clicksyncr-for-mailerlite' ) . ': 7:35 am' . "\n" . __( 'User agent', 'clicksyncr-for-mailerlite' ) . ': Mozilla/5.0 …' ) . '</pre>'
			. '<span id="' . $id( 'context-feedback' ) . '" aria-live="polite"></span>';

		$reset_html = '<div class="syncr-actions"><button type="button" class="button" id="' . $id( 'form-reset' ) . '">' . esc_html__( 'Reset this form', 'clicksyncr-for-mailerlite' ) . '</button> <span id="' . $id( 'form-reset-feedback' ) . '" aria-live="polite"></span></div>';

		$rows = 'cf7' === $builder ? array() : array(
			Panel::row( 'adv_stats', __( 'Sync activity', 'clicksyncr-for-mailerlite' ), __( 'This form. Counted since the first sync, or since the last reset.', 'clicksyncr-for-mailerlite' ), 'html', 'adv_stats', '', array( 'html' => $stats_html ) ),
		);

		$current_html = Current::html( $builder );
		$sharing_html = class_exists( Sharing::class ) ? Sharing::html( $builder ) : '';

		$rows = array_merge(
			$rows,
			array(
				Panel::row( 'adv_log', __( 'Debug log', 'clicksyncr-for-mailerlite' ), $site . ' ' . __( 'Private file, never served by the web server; the viewer reads it for you.', 'clicksyncr-for-mailerlite' ), 'html', 'adv_log', '', array( 'html' => $log_html ) ),
				Panel::row( 'adv_report', __( 'System report', 'clicksyncr-for-mailerlite' ), $site . ' ' . __( 'What support asks for first. No keys, no addresses.', 'clicksyncr-for-mailerlite' ), 'html', 'adv_report', '', array( 'html' => $report_html ) ),
				/* translators: %s: provider name */
				Panel::row( 'adv_refresh', sprintf( __( 'Refresh from %s', 'clicksyncr-for-mailerlite' ), 'MailerLite' ), $site . ' ' . __( 'Forgets the cached lists, fields and tags and reads them again. The fix when something new is missing from a dropdown.', 'clicksyncr-for-mailerlite' ), 'html', 'adv_refresh', '', array( 'html' => $refresh_html ) ),
				Panel::row( 'adv_context', __( 'Sender context in emails', 'clicksyncr-for-mailerlite' ), $site . ' ' . __( 'One switch for the whole ClickSyncr family on this site.', 'clicksyncr-for-mailerlite' ), 'html', 'adv_context', '', array( 'html' => $context_html ) ),
				/* translators: 1: provider name, 2: list noun. */
				Panel::row( 'adv_reset', __( 'Reset this form', 'clicksyncr-for-mailerlite' ), sprintf( __( 'This form only. Forgets the %1$s key, %2$s, mapping, consent and status saved here, and its counters. The form itself is untouched.', 'clicksyncr-for-mailerlite' ), 'MailerLite', Provider::destination() ), 'html', 'adv_reset', '', array( 'html' => $reset_html ) ),
				...( '' === $current_html ? array() : array( Panel::row( 'adv_current', __( 'New versions', 'clicksyncr-for-mailerlite' ), '', 'html', 'adv_current', '', array( 'html' => $current_html ) ) ) ),
				...( '' === $sharing_html ? array() : array( Panel::row( 'adv_sharing', __( 'Help Us Improve', 'clicksyncr-for-mailerlite' ), '', 'html', 'adv_sharing', '', array( 'html' => $sharing_html ) ) ) ),
			)
		);
		if ( ! Access::account( $builder ) ) {
			$rows = array_values( array_filter( $rows, static fn ( array $row ): bool => in_array( $row['id'] ?? '', array( 'adv_stats', 'adv_refresh', 'adv_reset' ), true ) ) );
		}
		return $rows;
	}

	/**
	 * @param array<array-key,mixed> $result
	 * @return array<string,string>
	 */
	public static function stored( array $result ): array {
		$data                   = Val::arr( $result['data'] ?? null );
		$array_is_list_function = function ( array $array ): bool {
			if ( function_exists( 'array_is_list' ) ) {
				return array_is_list( $array );
			}
			if ( array() === $array ) {
				return true;
			}
			$current_key = 0;
			foreach ( $array as $key => $noop ) {
				if ( $key !== $current_key ) {
					return false;
				}
				++$current_key;
			}
			return true;
		};
		if ( isset( $data['data'] ) && is_array( $data['data'] ) && ! $array_is_list_function( $data['data'] ) ) {
			$data = Val::arr( $data['data'] );
		}
		$out = self::scalars( $data );
		foreach ( array( 'fields', 'attributes', 'custom_fields', 'merge_fields', 'properties' ) as $bag ) {
			foreach ( self::scalars( Val::arr( $data[ $bag ] ?? null ) ) as $k => $v ) {
				$out[ $k ] = $v;
			}
		}
		foreach ( array( 'attributes', 'fields' ) as $bag ) {

			foreach ( self::scalars( Val::arr( Val::arr( $data[ $bag ] ?? null )['properties'] ?? null ) ) as $k => $v ) {
				$out[ $k ] = $v;
			}
		}

		return array_slice( $out, 0, 40, true );
	}

	/**
	 * @param array<mixed> $in
	 * @return array<string,string>
	 */
	private static function scalars( array $in ): array {
		$out = array();
		foreach ( $in as $k => $v ) {
			if ( is_scalar( $v ) && '' !== (string) $v && ! is_int( $k ) ) {
				$out[ (string) $k ] = mb_substr( is_bool( $v ) ? ( $v ? 'true' : 'false' ) : (string) $v, 0, 160 );
			}
		}

		return $out;
	}

	public static function rest_form_reset( \WP_REST_Request $request ): \WP_REST_Response {
		$body    = self::body( $request );
		$builder = Builder::tryFrom( Val::str( $body['builder'] ?? '' ) );
		$form_id = Val::int( $body['form_id'] ?? 0 );
		$class   = null === $builder ? '' : Builder::adapter( $builder );
		if ( null === $builder || $form_id <= 0 || ! class_exists( $class ) ) {
			return new \WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'Unknown form.', 'clicksyncr-for-mailerlite' ),
				),
				400
			);
		}
		/**
		 * @var \ClickSyncr\MailerLite\Builders\Adapter $adapter
		 */
		$adapter = new $class();
		$adapter->save(
			$form_id,
			array(
				'api_key'           => '',
				'group_id'          => '',
				'field_map'         => array(),
				'consent_field'     => '',
				'status_preference' => '',
			)
		);
		Credentials::store_form( $builder, $form_id, '' );
		SyncStats::forget( $builder, $form_id );
		self::log(
			'info',
			'form settings reset',
			array(
				'builder' => $builder,
				'form'    => $form_id,
			)
		);

		do_action( 'clicksyncr_ml_form_reset', $form_id, $builder );

		return new \WP_REST_Response(
			array(
				'success' => true,
				'panel'   => BuilderPanel::render( $adapter, $form_id, $adapter->values( $form_id ) ),
			)
		);
	}

	public static function rest_found_key( \WP_REST_Request $request ): \WP_REST_Response {
		unset( $request );
		$found = KeyHints::found();
		if ( null === $found ) {
			return new \WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'No key from another plugin was found.', 'clicksyncr-for-mailerlite' ),
				),
				404
			);
		}

		return new \WP_REST_Response(
			array(
				'success' => true,
				'key'     => $found['key'],
				'source'  => $found['source'],
			)
		);
	}

	public static function test_ready( string $builder, int $form_id ): bool {
		if ( $form_id <= 0 || null === Builder::tryFrom( $builder ) ) {
			return false;
		}
		$class = Builder::adapter( $builder );
		if ( ! class_exists( $class ) ) {
			return false;
		}
		/**
		 * @var \ClickSyncr\MailerLite\Builders\Adapter $adapter
		 */
		$adapter = new $class();

		return '' !== $adapter->key( $form_id ) && '' !== Val::str( $adapter->values( $form_id )['group_id'] ?? '' );
	}

	public static function not_ready_message(): string {
		/* translators: %s: list noun. */
		return sprintf( __( 'Save an API key and a %s for this form first.', 'clicksyncr-for-mailerlite' ), Provider::destination() );
	}

	/** @return array<array-key,mixed> */
	public static function test_row( string $builder = '', int $form_id = 0 ): array {
		$id    = 'clicksyncr-for-mailerlite-adv-test';
		$ready = self::test_ready( $builder, $form_id );
		$html  = '<div class="syncr-tool-field"><div><label for="' . $id . '-email">' . esc_html__( 'Send a test to', 'clicksyncr-for-mailerlite' ) . '</label>'
			. '<input type="email" id="' . $id . '-email" class="regular-text" placeholder="you@example.com" autocomplete="off" /></div>'
			. '<div class="syncr-actions"><button type="button" class="button button-primary" id="' . $id . '"' . ( $ready ? '' : ' disabled' ) . '>' . esc_html__( 'Send test', 'clicksyncr-for-mailerlite' ) . '</button></div></div>'
			. '<div class="syncr-tool-results"><span id="' . $id . '-feedback" aria-live="polite">' . ( $ready ? '' : esc_html( self::not_ready_message() ) ) . '</span></div>';

		return Panel::row( 'adv_test', __( 'Send a test', 'clicksyncr-for-mailerlite' ), __( 'A real subscriber, added through this form\'s saved settings, so you see exactly what a visitor gets.', 'clicksyncr-for-mailerlite' ), 'html', 'adv_test', '', array( 'html' => $html ) );
	}

	public static function status_box( int $form_id ): string {
		$e       = SyncStats::get( Builder::CF7, $form_id );
		$ok      = Val::int( $e['ok'] ?? 0 );
		$failed  = Val::int( $e['failed'] ?? 0 );
		$last_ok = Val::int( $e['last_ok_at'] ?? 0 );
		$failing = SyncStats::is_failing( $e );
		$parts   = array(
			/* translators: %s: number of syncs */
			sprintf( _n( '%s synced', '%s synced', $ok, 'clicksyncr-for-mailerlite' ), number_format_i18n( $ok ) ),
			/* translators: %s: number of failures */
			sprintf( _n( '%s failed', '%s failed', $failed, 'clicksyncr-for-mailerlite' ), number_format_i18n( $failed ) ),
		);
		if ( $last_ok > 0 ) {
			/* translators: %s: human time diff */
			$parts[] = sprintf( __( 'last %s ago', 'clicksyncr-for-mailerlite' ), human_time_diff( $last_ok ) );
		} elseif ( 0 === $ok && 0 === $failed ) {
			$parts = array( __( 'no syncs yet', 'clicksyncr-for-mailerlite' ) );
		}
		$html = '<div class="misc-pub-section syncr-ml-status' . ( $failing ? ' syncr-ml-status--failing' : '' ) . '">'
			. '<a href="#clicksyncr-for-mailerlite" data-syncr-tab="clicksyncr-for-mailerlite-tab" class="syncr-ml-status__name">' . esc_html__( 'MailerLite', 'clicksyncr-for-mailerlite' ) . '</a>'
			. '<span class="syncr-ml-status__facts">' . esc_html( implode( ' · ', $parts ) ) . '</span>';
		if ( $failing && '' !== Val::str( $e['last_error'] ?? '' ) ) {
			$html .= '<span class="syncr-ml-status__error">' . esc_html( Val::str( $e['last_error'] ) ) . '</span>';
		}

		$html .= '<p><button type="button" class="button button-small" id="clicksyncr-for-mailerlite-adv-stats-reset">' . esc_html__( 'Reset counters', 'clicksyncr-for-mailerlite' ) . '</button></p>'
			. '<span id="clicksyncr-for-mailerlite-adv-stats-feedback" aria-live="polite"></span>';

		return $html . '</div>';
	}

	private static function stats_html( ?string $builder, int $form_id ): string {
		if ( null === $builder || $form_id <= 0 ) {
			return '<p class="description">' . esc_html__( 'Save the form once to start counting.', 'clicksyncr-for-mailerlite' ) . '</p>';
		}
		$e    = SyncStats::get( $builder, $form_id );
		$when = static fn ( int $t ): string => $t > 0 ? sprintf( /* translators: %s: human time diff */ __( '%s ago', 'clicksyncr-for-mailerlite' ), human_time_diff( $t ) ) : '–';
		$rows = array(
			__( 'Counting since', 'clicksyncr-for-mailerlite' ) => Val::int( $e['since'] ?? 0 ) > 0 ? wp_date( Val::str_or( get_option( 'date_format' ), 'Y-m-d' ), Val::int( $e['since'] ) ) : __( 'no syncs yet', 'clicksyncr-for-mailerlite' ),
			__( 'Succeeded', 'clicksyncr-for-mailerlite' )      => (string) Val::int( $e['ok'] ?? 0 ),
			__( 'Failed', 'clicksyncr-for-mailerlite' )         => (string) Val::int( $e['failed'] ?? 0 ),
			__( 'Degraded', 'clicksyncr-for-mailerlite' )       => (string) Val::int( $e['degraded'] ?? 0 ),
			__( 'Last success', 'clicksyncr-for-mailerlite' )   => $when( Val::int( $e['last_ok_at'] ?? 0 ) ),
			__( 'Last failure', 'clicksyncr-for-mailerlite' )   => $when( Val::int( $e['last_error_at'] ?? 0 ) ),
		);
		$html = '<dl class="syncr-adv__stats">';
		foreach ( $rows as $k => $v ) {
			$html .= '<dt>' . esc_html( $k ) . '</dt><dd>' . esc_html( Val::str( $v ) ) . '</dd>';
		}
		$html .= '</dl>';
		if ( '' !== Val::str( $e['last_error'] ?? '' ) ) {
			$html .= '<p class="syncr-adv__error"><strong>' . esc_html__( 'Last error', 'clicksyncr-for-mailerlite' ) . ':</strong> ' . esc_html( Val::str( $e['last_error'] ) ) . '</p>';
		}
		$dropped = Val::str_list( $e['dropped'] ?? null );
		if ( array() !== $dropped ) {
			$html .= '<p class="description">' . esc_html__( 'Fields the provider dropped last time:', 'clicksyncr-for-mailerlite' ) . ' ' . esc_html( implode( ', ', $dropped ) ) . '</p>';
		}

		return $html;
	}
}
