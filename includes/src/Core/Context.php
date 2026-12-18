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


final class Context {

	public const ID_PREFIX    = '_syncr:';
	public const KIND         = 'context';
	public const OPTION_EMAIL = 'clicksyncr_sender_context';
	public const MARK         = 'clicksyncr-sender-context';
	private const OWNER       = 'clicksyncr_context_owner';
	private const DATE_TYPES  = array( 'date', 'datetime', 'date_time', 'birthday', 'birthdate' );

	public static function boot(): void {
		add_filter( 'clicksyncr_ml_push', array( self::class, 'fill_push' ), 5, 3 );
		if ( ! self::claim() ) {
			return;
		}
		add_action( 'init', array( self::class, 'hooks' ) );
	}

	private static function claim(): bool {
		$owner = self::OWNER;
		if ( ! empty( $GLOBALS[ $owner ] ) ) {
			return Provider::PREFIX === $GLOBALS[ $owner ];
		}
		$GLOBALS[ $owner ] = Provider::PREFIX;

		return true;
	}



	/**
	 * @return array<string,array{label:string,kind:string}>
	 */
	public static function fields(): array {
		$out = array();
		foreach ( self::sources() as $id => $label ) {
			$out[ self::ID_PREFIX . $id ] = array(
				'label' => $label,
				'kind'  => self::KIND,
			);
		}

		return $out;
	}

	/**
	 * @return array<string,string> source id => label
	 */
	public static function sources(): array {
		return array(
			'page_url'     => __( 'Page URL', 'clicksyncr-for-mailerlite' ),

			'form_name'    => __( 'Form name', 'clicksyncr-for-mailerlite' ),
			'domain'       => __( 'Site domain', 'clicksyncr-for-mailerlite' ),
			'submitted_at' => __( 'Submitted at', 'clicksyncr-for-mailerlite' ),
			'ip'           => __( 'Signup IP', 'clicksyncr-for-mailerlite' ),

			'user_agent'   => __( 'Browser (user agent)', 'clicksyncr-for-mailerlite' ),
		);
	}

	public static function is_source( string $field_id ): bool {
		return strncmp( $field_id, self::ID_PREFIX, strlen( self::ID_PREFIX ) ) === 0 && isset( self::sources()[ substr( $field_id, strlen( self::ID_PREFIX ) ) ] );
	}

	public static function value( string $source, ?string $builder = null, int $form_id = 0 ): string {
		switch ( $source ) {
			case 'page_url':
				return self::page_url();
			case 'form_name':
				return null === $builder ? '' : self::form_name( $builder, $form_id );
			case 'domain':
				return self::domain();
			case 'submitted_at':
				return Val::str( wp_date( 'Y-m-d H:i' ) );
			case 'ip':
				return self::client_ip();
			case 'user_agent':
				return self::user_agent();
		}

		return '';
	}

	public static function page_url(): string {
		$ref = wp_get_referer();
		if ( ! is_string( $ref ) || '' === $ref ) {
			$raw = wp_get_raw_referer();
			$ref = is_string( $raw ) ? wp_validate_redirect( $raw, '' ) : '';
		}
		if ( is_string( $ref ) && 0 === strpos( $ref, '/' ) ) {
			$home   = Val::arr( wp_parse_url( home_url() ) );
			$origin = Val::str( $home['scheme'] ?? '' ) . '://' . Val::str( $home['host'] ?? '' );
			$port   = Val::int( $home['port'] ?? 0 );
			$ref    = $origin . ( $port > 0 ? ':' . $port : '' ) . $ref;
		}

		return is_string( $ref ) && '' !== $ref ? esc_url_raw( $ref ) : '';
	}

	public static function domain(): string {
		$host = Val::str( wp_parse_url( home_url(), PHP_URL_HOST ) );

		return (string) preg_replace( '/^www\./i', '', strtolower( $host ) );
	}

	public static function client_ip(): string {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip     = apply_filters( 'clicksyncr_client_ip', $remote, $remote );

		return is_string( $ip ) && false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	public static function user_agent(): string {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) && is_string( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		return mb_substr( $ua, 0, 255 );
	}


	public static function form_name( string $builder, int $form_id ): string {
		if ( $form_id <= 0 ) {
			return '';
		}
		$name = '';
		try {
			switch ( $builder ) {
				case Builder::Gravity:
					$form = class_exists( '\\GFAPI' ) ? \GFAPI::get_form( $form_id ) : null;
					$name = is_array( $form ) ? Val::str( $form['title'] ?? '' ) : '';
					break;
				case Builder::NinjaForms:
					if ( function_exists( 'Ninja_Forms' ) ) {
						$model = Ninja_Forms()->form( $form_id )->get();
						$name  = is_object( $model ) && method_exists( $model, 'get_setting' ) ? Val::str( $model->get_setting( 'title' ) ) : '';
					}
					break;
				case Builder::FluentForms:
					if ( function_exists( 'wpFluent' ) ) {
						$row  = wpFluent()->table( 'fluentform_forms' )->where( 'id', $form_id )->first();
						$name = is_object( $row ) ? Val::str( $row->title ?? '' ) : '';
					}
					break;
				case Builder::Formidable:
					$form = class_exists( '\\FrmForm' ) ? \FrmForm::getOne( $form_id ) : null;
					$name = is_object( $form ) ? Val::str( $form->name ?? '' ) : '';
					break;
				default:
					$post = get_post( $form_id );
					$name = $post instanceof \WP_Post ? Val::str( $post->post_title ) : '';
			}
		} catch ( \Throwable $e ) {
			$name = '';
		}

		/* translators: %d: form id */
		return '' !== $name ? $name : sprintf( __( 'Form #%d', 'clicksyncr-for-mailerlite' ), $form_id );
	}



	/**
	 * @param mixed $push
	 * @param mixed $builder
	 * @param mixed $form_id
	 * @return mixed
	 */
	public static function fill_push( $push, $builder = null, $form_id = 0 ) {
		if ( ! is_array( $push ) || ! ( is_string( $builder ) && in_array( $builder, Builder::cases(), true ) ) ) {
			return $push;
		}
		$form_id    = Val::int( $form_id );
		$subscriber = Val::arr( $push['subscriber'] ?? null );
		$class      = Builder::adapter( $builder );
		if ( $form_id <= 0 || ! class_exists( $class ) ) {
			return $push;
		}
		/**
		 * @var \ClickSyncr\MailerLite\Builders\Adapter $adapter
		 */
		$adapter = new $class();
		$map     = self::map( Val::arr( $adapter->values( $form_id )['field_map'] ?? null ) );

		foreach ( $map as $provider_field => $form_field ) {
			if ( ! self::is_source( $form_field ) ) {
				continue;
			}
			$source = (string) substr( $form_field, strlen( self::ID_PREFIX ) );
			$value  = self::value( $source, $builder, $form_id );
			if ( '' !== $value ) {
				$subscriber[ $provider_field ] = $value;
			}
		}

		$subscriber = self::split_name( $subscriber, $map );

		$key = $adapter->key( $form_id );
		if ( '' !== $key && ! DeliveryPolicy::blocked( Val::str( $push['status'] ?? '' ), $builder, $form_id ) ) {
			$subscriber = self::normalise_dates( $subscriber, Val::arr( Catalog::field_types( $key, Val::str( $push['group_id'] ?? '' ) ) ) );
		}

		$push['subscriber'] = $subscriber;

		return $push;
	}

	/**
	 * @param array<mixed> $rows
	 * @return array<string,string> provider field => form field
	 */
	private static function map( array $rows ): array {
		$out = array();
		foreach ( $rows as $row ) {
			$row      = Val::arr( $row );
			$provider = Val::str( $row['provider'] ?? '' );
			$form     = Val::str( $row['form'] ?? '' );
			if ( '' !== $provider && '' !== $form ) {
				$out[ $provider ] = $form;
			}
		}

		return $out;
	}

	/**
	 * @param array<array-key,mixed>  $subscriber
	 * @param array<string,string> $map
	 * @return array<array-key,mixed>
	 */
	public static function split_name( array $subscriber, array $map ): array {
		$first = Provider::name_first();
		$last  = Provider::name_last();
		if ( '' === $first || '' === $last ) {
			return $subscriber;
		}
		$full = trim( Val::str( $subscriber[ $first ] ?? '' ) );
		if ( '' === $full || 1 !== preg_match( '/\s/', $full ) ) {
			return $subscriber;
		}
		$same_field = isset( $map[ $first ], $map[ $last ] ) && $map[ $first ] === $map[ $last ];
		$last_value = trim( Val::str( $subscriber[ $last ] ?? '' ) );
		if ( '' !== $last_value && ! $same_field ) {
			return $subscriber;
		}
		$parts = preg_split( '/\s+/', $full, 2 );
		if ( false === $parts ) {
			return $subscriber;
		}
		$subscriber[ $first ] = $parts[0];
		$subscriber[ $last ]  = $parts[1] ?? '';

		return $subscriber;
	}

	/**
	 * @param array<array-key,mixed>  $subscriber
	 * @param array<array-key,mixed>  $types provider field => type
	 * @return array<array-key,mixed>
	 */
	public static function normalise_dates( array $subscriber, array $types ): array {
		foreach ( $subscriber as $field => $value ) {
			$type = strtolower( Val::str( $types[ $field ] ?? '' ) );
			if ( ! in_array( $type, self::DATE_TYPES, true ) || ! is_string( $value ) || '' === trim( $value ) ) {
				continue;
			}
			$normal = self::iso_date( trim( $value ) );
			if ( '' !== $normal ) {
				$subscriber[ $field ] = $normal;
			}
		}

		return $subscriber;
	}

	public static function iso_date( string $value ): string {
		if ( 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return $value;
		}
		$ts = strtotime( $value );
		if ( false === $ts || $ts < 0 ) {
			return '';
		}

		return gmdate( 'Y-m-d', $ts );
	}




	public static function email_enabled(): bool {
		$stored = get_option( self::OPTION_EMAIL, null );

		return null === $stored || false === $stored || (bool) $stored;
	}

	public static function set_email_enabled( bool $on ): void {
		update_option( self::OPTION_EMAIL, $on ? 1 : 0, true );
	}

	/**
	 * @param array{page_url?:string,user_agent?:string,submitted_at?:int} $context
	 */
	public static function block( string $builder, int $form_id, bool $html, array $context = array() ): string {

		$page  = isset( $context['page_url'] ) ? esc_url_raw( wp_validate_redirect( $context['page_url'], '' ) ) : self::page_url();
		$ua    = isset( $context['user_agent'] ) ? mb_substr( sanitize_text_field( $context['user_agent'] ), 0, 255 ) : self::user_agent();
		$time  = isset( $context['submitted_at'] ) && $context['submitted_at'] > 0 ? $context['submitted_at'] : null;
		$lines = array(
			array( __( 'URL', 'clicksyncr-for-mailerlite' ), $page ),
			array( __( 'Form', 'clicksyncr-for-mailerlite' ), self::form_name( $builder, $form_id ) . ' (#' . $form_id . ')' ),
			array( __( 'Time', 'clicksyncr-for-mailerlite' ), Val::str( wp_date( Val::str_or( get_option( 'time_format' ), 'H:i' ), $time ) ) ),
			array( __( 'User agent', 'clicksyncr-for-mailerlite' ), $ua ),
		);

		if ( $html ) {
			$out = "\n<!-- " . self::MARK . " -->\n<p style=\"margin-top:1.5em;font-size:12px;color:#555\">\n";
			foreach ( $lines as list( $label, $value ) ) {
				if ( '' === $value ) {
					continue;
				}
				$shown = esc_html( $value );
				$out  .= '<strong>' . esc_html( $label ) . ':</strong> ' . $shown . '<br>' . "\n";
			}

			return $out . '</p>';
		}

		$out = "\n\n-- \n";
		foreach ( $lines as list( $label, $value ) ) {
			if ( '' !== $value ) {
				$out .= $label . ': ' . $value . "\n";
			}
		}

		return $out;
	}

	private static function has_block( string $message ): bool {
		return false !== strpos( $message, self::MARK )
			|| ( false !== strpos( $message, "\n" . __( 'URL', 'clicksyncr-for-mailerlite' ) . ':' ) && false !== strpos( $message, "\n" . __( 'User agent', 'clicksyncr-for-mailerlite' ) . ':' ) );
	}

	public static function hooks(): void {
		if ( ! self::email_enabled() ) {
			return;
		}
		add_filter( 'wpcf7_mail_components', array( self::class, 'cf7_mail' ), 20, 3 );
		add_filter( 'wpforms_emails_notifications_message', array( self::class, 'wpforms_mail' ), 20, 3 );
		add_filter( 'gform_notification', array( self::class, 'gravity_mail' ), 20, 3 );
		add_filter( 'ninja_forms_action_email_message', array( self::class, 'ninja_mail' ), 20, 3 );
		add_filter( 'fluentform/email_body', array( self::class, 'fluent_mail' ), 20, 4 );
		add_filter( 'frm_email_message', array( self::class, 'formidable_mail' ), 20, 2 );
		add_filter( 'forminator_custom_form_mail_admin_message', array( self::class, 'forminator_mail' ), 20, 2 );
	}

	/**
	 * @param mixed $components @param mixed $form @param mixed $mail @return mixed
	 * @param mixed $form
	 * @param mixed $mail
	 * @return mixed
	 */
	public static function cf7_mail( $components, $form = null, $mail = null ) {
		if ( ! is_array( $components ) || ! is_object( $form ) || ! method_exists( $form, 'id' ) ) {
			return $components;
		}
		if ( is_object( $mail ) && method_exists( $mail, 'name' ) && 'mail' !== $mail->name() ) {
			return $components;
		}
		$body = Val::str( $components['body'] ?? '' );
		if ( self::has_block( $body ) ) {
			return $components;
		}
		$template           = method_exists( $form, 'prop' ) ? Val::arr( $form->prop( 'mail' ) ) : array();
		$components['body'] = $body . self::block( Builder::CF7, (int) $form->id(), ! empty( $template['use_html'] ) );

		return $components;
	}

	/**
	 * @param mixed $message @param mixed $template @param mixed $notifications @return mixed
	 * @param mixed $template
	 * @param mixed $notifications
	 * @return mixed
	 */
	public static function wpforms_mail( $message, $template = '', $notifications = null ) {
		if ( ! is_string( $message ) || ! is_object( $notifications ) || self::has_block( $message ) ) {
			return $message;
		}
		$form_data = Val::arr( $notifications->form_data ?? null );
		$form_id   = Val::int( $form_data['id'] ?? 0 );
		$id        = Val::str( $notifications->notification_id ?? '' );
		$to        = Val::str( Val::arr( Val::arr( Val::arr( $form_data['settings'] ?? null )['notifications'] ?? null )[ $id ] ?? null )['email'] ?? '' );
		if ( strpos( $to, '{field_id=' ) !== false ) {
			return $message;
		}
		$plain = class_exists( '\\WPForms\\Emails\\Helpers' ) && \WPForms\Emails\Helpers::is_plain_text_template( Val::str( $template ) );

		return $message . self::block( Builder::WPForms, $form_id, ! $plain );
	}

	/**
	 * @param mixed $notification @param mixed $form @param mixed $entry @return mixed
	 * @param mixed $form
	 * @param mixed $entry
	 * @return mixed
	 */
	public static function gravity_mail( $notification, $form = null, $entry = null ) {
		$entry = Val::arr( $entry );

		if ( ! is_array( $notification ) || 'field' === Val::str( $notification['toType'] ?? '' ) ) {
			return $notification;
		}
		$message = Val::str( $notification['message'] ?? '' );
		if ( self::has_block( $message ) ) {
			return $notification;
		}
		$context = array();
		if ( $entry ) {
			$context = array(
				'page_url'     => Val::str( $entry['source_url'] ?? '' ),
				'user_agent'   => Val::str( $entry['user_agent'] ?? '' ),
				'submitted_at' => (int) strtotime( Val::str( $entry['date_created'] ?? '' ) . ' UTC' ),
			);
		}
		$notification['message'] = $message . self::block( Builder::Gravity, Val::int( Val::arr( $form )['id'] ?? 0 ), 'text' !== Val::str( $notification['message_format'] ?? '' ), $context );

		return $notification;
	}

	/**
	 * @param mixed $message @param mixed $data @param mixed $settings @return mixed
	 * @param mixed $data
	 * @param mixed $settings
	 * @return mixed
	 */
	public static function ninja_mail( $message, $data = null, $settings = null ) {
		$settings = Val::arr( $settings );
		if ( ! is_string( $message ) || self::has_block( $message ) || strpos( Val::str( $settings['to'] ?? '' ), '{field:' ) !== false ) {
			return $message;
		}

		return $message . self::block( Builder::NinjaForms, Val::int( Val::arr( $data )['form_id'] ?? 0 ), 'plain' !== Val::str( $settings['email_format'] ?? 'html' ) );
	}

	/**
	 * @param mixed $body @param mixed $notification @param mixed $data @param mixed $form @return mixed
	 * @param mixed $notification
	 * @param mixed $data
	 * @param mixed $form
	 * @return mixed
	 */
	public static function fluent_mail( $body, $notification = null, $data = null, $form = null ) {
		unset( $data );
		$notification = Val::arr( $notification );
		if ( ! is_string( $body ) || self::has_block( $body ) || 'field' === Val::str( Val::arr( $notification['sendTo'] ?? null )['type'] ?? '' ) ) {
			return $body;
		}

		return $body . self::block( Builder::FluentForms, is_object( $form ) ? Val::int( $form->id ?? 0 ) : 0, true );
	}

	/**
	 * @param mixed $message @param mixed $atts @return mixed
	 * @param mixed $atts
	 * @return mixed
	 */
	public static function formidable_mail( $message, $atts = null ) {
		$atts = Val::arr( $atts );
		if ( ! is_string( $message ) || self::has_block( $message ) ) {
			return $message;
		}

		$entry  = $atts['entry'] ?? null;
		$values = is_object( $entry ) && isset( $entry->metas ) && is_array( $entry->metas ) ? array_map( static fn ( $v ): string => strtolower( trim( Val::flat( $v ) ) ), $entry->metas ) : array();
		foreach ( Val::str_list( $atts['to_email'] ?? null ) as $to ) {
			if ( in_array( strtolower( trim( $to ) ), $values, true ) ) {
				return $message;
			}
		}
		$form = $atts['form'] ?? null;

		return $message . self::block( Builder::Formidable, is_object( $form ) ? Val::int( $form->id ?? 0 ) : 0, empty( $atts['plain_text'] ) );
	}

	/**
	 * @param mixed $message @param mixed $form @return mixed
	 * @param mixed $form
	 * @return mixed
	 */
	public static function forminator_mail( $message, $form = null ) {
		if ( ! is_string( $message ) || self::has_block( $message ) ) {
			return $message;
		}

		return $message . self::block( Builder::Forminator, is_object( $form ) ? Val::int( $form->id ?? 0 ) : 0, true );
	}
}
