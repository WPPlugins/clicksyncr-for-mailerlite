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
use ClickSyncr\MailerLite\Core\Provider;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


final class PanelHeader {

	/**
	 * @param string $api_key     This form's stored key. Only its emptiness is read.
	 * @param string $destination This form's chosen destination at the provider.
	 * @return array{0:string,1:string}
	 */
	private static function connection( string $api_key, string $destination ): array {
		if ( '' === $api_key ) {
			/* translators: %s: the email platform name. */
			return array( 'neutral', sprintf( __( '%s not connected', 'clicksyncr-for-mailerlite' ), Brand::provider() ) );
		}
		$texts = self::connected_texts();
		if ( '' === $destination ) {
			return array( 'pending', $texts['pending'] );
		}
		return array( 'connected', $texts['connected'] );
	}

	/** @return array{pending:string,connected:string} */
	public static function connected_texts(): array {
		return array(
			/* translators: 1: email platform name, 2: list noun. */
			'pending'   => sprintf( __( '%1$s connected, no %2$s saved', 'clicksyncr-for-mailerlite' ), Brand::provider(), Provider::destination() ),
			/* translators: %s: the email platform name. */
			'connected' => sprintf( __( '%s connected', 'clicksyncr-for-mailerlite' ), Brand::provider() ),
		);
	}

	/**
	 * @param string $api_key     This form's stored key. Only its emptiness is read.
	 * @param string $destination This form's chosen destination at the provider.
	 */
	public static function output( string $api_key, string $destination ): void {
		$version              = Brand::version();
		$is_pro               = Edition::pro_active();
		list( $dot, $status ) = self::connection( $api_key, $destination );
		?>
		<header class="syncr-header">
			<div class="syncr-header__inner">
				<div class="syncr-header__brand">
					<span class="syncr-header__title"><?php echo esc_html( Brand::name() ); ?></span>
					<span class="syncr-header__badge syncr-header__badge--<?php echo esc_attr( $is_pro ? 'pro' : 'lite' ); ?>">
						<?php echo esc_html( $is_pro ? __( 'PRO', 'clicksyncr-for-mailerlite' ) : __( 'Lite', 'clicksyncr-for-mailerlite' ) ); ?>
					</span>
					<?php if ( '' !== $version ) : ?>
						<span class="syncr-header__version">v<?php echo esc_html( $version ); ?></span>
					<?php endif; ?>
				</div>
				<div class="syncr-header__context">
					<div class="syncr-header__status" role="status" aria-live="polite">
						<span class="syncr-header__status-dot syncr-header__status-dot--<?php echo esc_attr( $dot ); ?>"></span>
						<span class="syncr-header__status-text"><?php echo esc_html( $status ); ?></span>
					</div>
					<div class="syncr-header__actions">
						<?php if ( $is_pro ) : ?>
							<a class="syncr-header__support" href="<?php echo esc_url( Brand::campaign( Brand::support_url(), 'panel-header', 'support' ) ); ?>" target="_blank" rel="noopener noreferrer">
								<?php esc_html_e( 'Support', 'clicksyncr-for-mailerlite' ); ?>
							</a>
						<?php endif; ?>
						<a class="syncr-header__review" href="<?php echo esc_url( Brand::review_url() ); ?>" target="_blank" rel="noopener noreferrer">
							<?php
							/* translators: %s: the plugin name. */
							printf( esc_html__( 'Loving %s? Leave a review', 'clicksyncr-for-mailerlite' ), esc_html( Brand::name() ) );
							?>
							<span class="syncr-sparkles" aria-label="<?php esc_attr_e( 'Five stars', 'clicksyncr-for-mailerlite' ); ?>"></span>
						</a>
					</div>
				</div>
			</div>
		</header>
		<?php
	}
}
