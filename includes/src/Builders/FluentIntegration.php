<?php
/**
 * @package   clicksyncr-for-mailerlite
 * @author    clicksyncr
 * @copyright 2026 ClickSyncr
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace ClickSyncr\MailerLite\Builders;

use ClickSyncr\MailerLite\Core\Builder;
use ClickSyncr\MailerLite\Core\Brand;
use ClickSyncr\MailerLite\Core\Catalog;
use ClickSyncr\MailerLite\Core\Dispatch;
use ClickSyncr\MailerLite\Core\Credentials;
use ClickSyncr\MailerLite\Core\Edition;
use ClickSyncr\MailerLite\Core\Panel;
use ClickSyncr\MailerLite\Core\Provider;
use ClickSyncr\MailerLite\Core\StatusPreference;
use ClickSyncr\MailerLite\Core\StatusResolver;
use ClickSyncr\MailerLite\Core\SubscriberSync;
use ClickSyncr\MailerLite\Core\Val;
use FluentForm\App\Http\Controllers\IntegrationManagerController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'FluentForm\\App\\Http\\Controllers\\IntegrationManagerController' ) ) {
	return;
}


final class FluentIntegration extends IntegrationManagerController {

	/**
	 * @param mixed $application
	 */
	public function __construct( $application = null ) {
		parent::__construct(
			$application,
			'ClickSyncr for MailerLite',
			FluentForms::INTEGRATION,
			FluentForms::OPTION,
			FluentForms::FEEDS,
			12
		);

		/* translators: 1: provider name, 2: plural destination noun */
		$this->description = sprintf( __( 'Sync Fluent Forms submissions to %1$s %2$s with ClickSyncr.', 'clicksyncr-for-mailerlite' ), Provider::label(), Provider::destination( true ) );
		$this->logo        = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 40"><rect width="40" height="40" rx="8" fill="#2563eb"/><text x="20" y="27" font-size="17" fill="#fff" text-anchor="middle" font-family="Arial, sans-serif">' . esc_html( strtoupper( 'ml' ) ) . '</text></svg>' );

		$this->hasGlobalMenu = false; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Fluent Forms property contract.
		$this->registerAdminHooks();

		add_filter( 'fluentform/save_integration_value_' . FluentForms::INTEGRATION, array( $this, 'sanitizeSettings' ), 10, 3 );
	}



	/**
	 * @return bool
	 */
	public function isConfigured() {
		return true;
	}

	/**
	 * @return array<array-key,mixed>
	 * @param mixed $integrations
	 * @param mixed $formId
	 */
	public function pushIntegration( $integrations, $formId ): array { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- Fluent Forms named-parameter contract.
		unset( $formId ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- Fluent Forms named-parameter contract.
		$integrations = Val::arr( $integrations );

		$integrations[ FluentForms::INTEGRATION ] = array(
			'title'                 => __( 'ClickSyncr for MailerLite', 'clicksyncr-for-mailerlite' ),
			'logo'                  => $this->logo,
			'is_active'             => $this->isConfigured(),
			'configure_title'       => __( 'Configuration required!', 'clicksyncr-for-mailerlite' ),
			'global_configure_url'  => admin_url( 'admin.php?page=fluent_forms_settings#general-' . FluentForms::INTEGRATION . '-settings' ),
			/* translators: %s: provider name */
			'configure_message'     => sprintf( __( '%s is not configured yet. Please add your API key first.', 'clicksyncr-for-mailerlite' ), Provider::label() ),
			/* translators: %s: provider name */
			'configure_button_text' => sprintf( __( 'Set %s API', 'clicksyncr-for-mailerlite' ), Provider::label() ),
		);

		return $integrations;
	}

	/**
	 * @param array<array-key,mixed> $values
	 * @return list<array<array-key,mixed>>
	 */
	public static function describe( int $form_id, array $values ): array {
		$adapter = new FluentForms();
		$key     = $adapter->key( $form_id );

		return Panel::describe(
			'' !== $key ? Catalog::group_options( $key ) : array(),
			$adapter->fields( $form_id ),
			$values,
			$form_id,
			'fluentforms',
			$adapter->consent_kinds(),
			Panel::rule_targets_for( $key )
		);
	}

	public static function ff_key( string $key ): string {
		return str_replace( ':', '__', $key );
	}

	/**
	 * @return array<array-key,mixed>
	 * @param mixed $settings
	 * @param mixed $formId
	 */
	public function getIntegrationDefaults( $settings, $formId ): array { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- Fluent Forms named-parameter contract.
		unset( $settings );
		$form_id  = Val::int( $formId ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- Fluent Forms named-parameter contract.
		$defaults = array(
			'name'              => '',
			'list_id'           => '',
			'list_name'         => '',
			'fieldEmailAddress' => self::first_email_smartcode( $form_id ),
			'merge_fields'      => (object) array(),
			'status_preference' => StatusPreference::FALLBACK,
			'consent_field'     => '',
			'enabled'           => true,
			'conditionals'      => array(
				'conditions' => array(),
				'status'     => false,
				'type'       => 'all',
			),
		);
		foreach ( self::describe( $form_id, array() ) as $section ) {
			foreach ( Val::arr( $section['rows'] ?? null ) as $row ) {
				$row = Val::arr( $row );
				$key = Val::str( $row['key'] ?? '' );
				if ( strncmp( $key, 'pro:', strlen( 'pro:' ) ) !== 0 ) {
					continue;
				}
				$value = $row['value'] ?? ( $row['default'] ?? '' );
				switch ( Val::str( $row['control'] ?? '' ) ) {
					case 'checkbox':
						$defaults[ self::ff_key( $key ) ] = '1' === Val::str( $value );
						break;
					case 'checklist':
						$chosen = Val::str_list( $value );
						foreach ( array_keys( Val::arr( $row['options'] ?? null ) ) as $option_value ) {
							$defaults[ self::ff_key( $key ) . '__' . (string) $option_value ] = in_array( (string) $option_value, $chosen, true );
						}
						break;
					case 'pair':
						$pair                                        = Val::arr( $value );
						$defaults[ self::ff_key( $key ) . '__mode' ] = Val::str( $pair['mode'] ?? '' );
						$defaults[ self::ff_key( $key ) . '__value' ] = Val::str( $pair['value'] ?? '' );
						break;
					case 'html':
						break;
					default:
						$defaults[ self::ff_key( $key ) ] = Val::str( $value );
				}
			}
		}

		return $defaults;
	}

	/**
	 * @return array<array-key,mixed>
	 * @param mixed $settings
	 * @param mixed $formId
	 */
	public function getSettingsFields( $settings, $formId ): array { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- Fluent Forms named-parameter contract.
		unset( $settings );
		$form_id = Val::int( $formId ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- Fluent Forms named-parameter contract.
		$values  = ( new FluentForms() )->values( $form_id );
		$pro     = Edition::pro_active();

		$fields = array(
			array(
				'key'         => 'name',
				'label'       => __( 'Feed Name', 'clicksyncr-for-mailerlite' ),
				'required'    => true,
				'placeholder' => __( 'Your Feed Name', 'clicksyncr-for-mailerlite' ),
				'component'   => 'text',
			),
		);
		$fields[] = array(
			'key' => 'syncr_panel',
			'label' => '',
			'require_list' => false,
			'component' => 'html_info',
			'html_info' => \ClickSyncr\MailerLite\Core\BuilderPanel::render( new FluentForms(), $form_id, $values ),
		);

		$fields[] = array(
			'require_list' => false,
			'key'          => 'conditionals',
			'label'        => __( 'Conditional Logic', 'clicksyncr-for-mailerlite' ),
			'tips'         => __( 'Send to this feed only when the submission matches.', 'clicksyncr-for-mailerlite' ),
			'component'    => 'conditional_block',
		);
		$fields[] = array(
			'require_list'   => false,
			'key'            => 'enabled',
			'label'          => __( 'Status', 'clicksyncr-for-mailerlite' ),
			'component'      => 'checkbox-single',
			'checkbox_label' => __( 'Enable This feed', 'clicksyncr-for-mailerlite' ),
		);

		return array(
			'fields'              => $fields,
			'button_require_list' => false,
			'integration_title'   => __( 'ClickSyncr for MailerLite', 'clicksyncr-for-mailerlite' ),
		);
	}

	/**
	 * @return mixed[]|false
	 * @param mixed $list
	 * @param mixed $listId
	 * @param mixed $formId
	 */
	public function getMergeFields( $list, $listId, $formId ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- Fluent Forms named-parameter contract.
		unset( $list, $listId ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- Fluent Forms named-parameter contract.

		if ( ! $this->isConfigured() ) {
			return false;
		}

		$fields = array();
		foreach ( Catalog::mappable_fields_typed( ( new FluentForms() )->key( Val::int( $formId ) ) ) as $key => $row ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- Fluent Forms named-parameter contract.
			$row            = Val::arr( $row );
			$fields[ $key ] = Catalog::label_with_type( Val::str( $row['label'] ?? (string) $key ), Val::str( $row['type'] ?? '' ) );
		}

		return $fields;
	}

	private static function first_email_smartcode( int $form_id ): string {
		foreach ( ( new FluentForms() )->fields( $form_id ) as $name => $field ) {
			if ( 'input_email' === Val::str( $field['kind'] ?? '' ) ) {
				return FluentForms::smartcode( (string) $name );
			}
		}

		return '';
	}

	/**
	 * @return mixed
	 * @param mixed $integration
	 * @param mixed $integrationId
	 * @param mixed $formId
	 */
	public function sanitizeSettings( $integration, $integrationId, $formId ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- Fluent Forms named-parameter contract.
		unset( $integrationId ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- Fluent Forms named-parameter contract.
		$form_id = Val::int( $formId ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- Fluent Forms named-parameter contract.
		\ClickSyncr\MailerLite\Core\Access::require_form( 'fluentforms', $form_id );

		if ( is_array( $integration ) && function_exists( 'fluentform_backend_sanitizer' ) && ! ( function_exists( 'fluentformCanUnfilteredHTML' ) && fluentformCanUnfilteredHTML() ) ) {
			$integration = fluentform_backend_sanitizer(
				$integration,
				array(
					'name'              => 'sanitize_text_field',
					'list_id'           => 'sanitize_text_field',
					'list_name'         => 'sanitize_text_field',
					'fieldEmailAddress' => 'sanitize_text_field',
					'status_preference' => 'sanitize_text_field',
					'consent_field'     => 'sanitize_text_field',
					'enabled'           => 'rest_sanitize_boolean',
				)
			);
		}
		if ( is_array( $integration ) && $form_id > 0 ) {
			$enabled = ! in_array( $integration['enabled'] ?? true, array( false, 0, '0', 'false', '' ), true );
			$email   = FluentForms::field_name( Val::str( $integration['fieldEmailAddress'] ?? '' ) );
			$fields  = ( new FluentForms() )->fields( $form_id );
			if ( $enabled && ( '' === $email || 'input_email' !== ( $fields[ $email ]['kind'] ?? '' ) ) ) {
				$message = __( 'Select a valid email field before enabling this feed.', 'clicksyncr-for-mailerlite' );
				wp_send_json_error(
					array(
						'message' => $message,
						'errors'  => array( 'fieldEmailAddress' => array( $message ) ),
					),
					423
				);
			}
			if ( null !== \ClickSyncr\MailerLite\Core\ConsentField::keep( 'fluentforms', $form_id, Val::str( $integration['consent_field'] ?? '' ) ) ) {
				$message = \ClickSyncr\MailerLite\Core\ConsentField::refused();
				wp_send_json_error(
					array(
						'message' => $message,
						'errors'  => array( 'consent_field' => array( $message ) ),
					),
					423
				);
			}
			$this->hand_pro( $form_id, $integration );
		}

		return $integration;
	}

	/**
	 * @param array<array-key,mixed> $feed
	 */
	public function hand_pro( int $form_id, array $feed ): void {
		$own      = FluentForms::values_from( $feed );
		$sections = self::describe( $form_id, $own );
		$incoming = $own;
		foreach ( $sections as $section ) {
			foreach ( Val::arr( $section['rows'] ?? null ) as $row ) {
				$row = Val::arr( $row );
				$key = Val::str( $row['key'] ?? '' );
				if ( strncmp( $key, 'pro:', strlen( 'pro:' ) ) !== 0 ) {
					continue;
				}

				$incoming[ $key ] = $row['value'] ?? ( $row['default'] ?? '' );
				$native_name = self::ff_key( $key );
				$control = Val::str( $row['control'] ?? '' );
				if ( 'checklist' === $control ) {
					$present = false;
					foreach ( array_keys( Val::arr( $row['options'] ?? null ) ) as $option_value ) {
						$present = $present || array_key_exists( $native_name . '__' . (string) $option_value, $feed );
					}
					if ( ! $present ) {
						continue;
					}
				} elseif ( 'pair' === $control && ! array_key_exists( $native_name . '__mode', $feed ) && ! array_key_exists( $native_name . '__value', $feed ) ) {
					continue;
				} elseif ( 'rules' === $control && ! is_array( $feed[ $native_name ] ?? null ) ) {
					continue;
				}
				$ff = self::ff_key( $key );
				switch ( Val::str( $row['control'] ?? '' ) ) {
					case 'checklist':
						$chosen = array();
						foreach ( array_keys( Val::arr( $row['options'] ?? null ) ) as $option_value ) {
							if ( ! empty( $feed[ $ff . '__' . (string) $option_value ] ) ) {
								$chosen[] = (string) $option_value;
							}
						}
						$incoming[ $key ] = $chosen;
						break;
					case 'checkbox':
						if ( array_key_exists( $ff, $feed ) ) {
							$incoming[ $key ] = ! empty( $feed[ $ff ] ) && 'false' !== $feed[ $ff ] ? '1' : '';
						}
						break;
					case 'pair':
						$incoming[ $key ] = array(
							'mode'  => Val::str( $feed[ $ff . '__mode' ] ?? '' ),
							'value' => Val::str( $feed[ $ff . '__value' ] ?? '' ),
						);
						break;
					case 'html':
						if ( is_array( $feed[ $ff ] ?? null ) ) {
							$incoming[ $key ] = $feed[ $ff ];
						} else {
							unset( $incoming[ $key ] );
						}
						break;
					default:
						if ( array_key_exists( $ff, $feed ) ) {
							$incoming[ $key ] = $feed[ $ff ];
						}
				}
			}
		}
		$split = Panel::split( $sections, $incoming );

		do_action( 'clicksyncr_ml_pro_panel_save', $form_id, 'fluentforms', $split['pro'], $split['own'] );
	}

	/**
	 * @param mixed $feed
	 * @param mixed $formData
	 * @param mixed $entry
	 * @param mixed $form
	 */
	public function notify( $feed, $formData, $entry, $form ): void { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- Fluent Forms named-parameter contract.
		unset( $entry );

		$feed_data = Val::arr( Val::arr( $feed )['processedValues'] ?? null );
		$form_data = Val::arr( $formData ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- Fluent Forms named-parameter contract.

		$email = Val::str( $feed_data['fieldEmailAddress'] ?? '' );
		if ( ! is_email( $email ) ) {
			$email = Val::str( $form_data[ $email ] ?? '' );
		}

		Dispatch::later(
			array( self::class, 'deliver' ),
			array(
				( new FluentForms() )->key( Val::int( is_object( $form ) ? ( $form->id ?? 0 ) : ( Val::arr( $form )['id'] ?? 0 ) ) ),
				Val::str( $feed_data['list_id'] ?? '' ),
				array( 'email' => $email ) + Val::str_map( $feed_data['merge_fields'] ?? null ),
				StatusResolver::resolve(
					StatusPreference::from_setting( $feed_data['status_preference'] ?? '' ),
					Val::str( $feed_data['consent_field'] ?? '' ),
					$form_data,
					StatusResolver::kind( ( new FluentForms() )->fields( Val::int( is_object( $form ) ? ( $form->id ?? 0 ) : ( Val::arr( $form )['id'] ?? 0 ) ) ), Val::str( $feed_data['consent_field'] ?? '' ) )
				),
				is_object( $form ) ? Val::int( $form->id ?? 0 ) : 0,
				$form_data,
				$feed,
			)
		);
	}

	/**
	 * @param array<string,string>   $subscriber_data
	 * @param array<array-key,mixed> $form_data
	 * @param mixed                  $feed
	 */
	public static function deliver( string $api_key, string $group_id, array $subscriber_data, ?string $status, int $form_id, array $form_data, $feed ): void {
		$result = SubscriberSync::push( $api_key, $group_id, $subscriber_data, $status, Builder::FluentForms, $form_id, $form_data );

		if ( ! empty( $result['skipped'] ) ) {
			return;
		}

		$succeeded = ! empty( $result['success'] );
		$message   = $succeeded
			/* translators: %s: provider name */
			? sprintf( __( 'Added to %s by ClickSyncr', 'clicksyncr-for-mailerlite' ), Provider::label() )
			/* translators: %s: provider name */
			: Val::str_or( Val::str( $result['message'] ?? '' ), sprintf( __( '%s feed failed', 'clicksyncr-for-mailerlite' ), Provider::label() ) );

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Fluent Forms' own feed-result hook.
		do_action( 'fluentform/integration_action_result', $feed, $succeeded ? 'success' : 'error', $message );
	}
}
