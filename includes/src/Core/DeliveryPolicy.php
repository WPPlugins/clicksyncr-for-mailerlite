<?php
/** @package clicksyncr-for-mailerlite */
declare(strict_types=1);

namespace ClickSyncr\MailerLite\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DeliveryPolicy {
	public static function blocked( ?string $status, ?string $builder, int $form_id ): bool {
		if ( SubscriberStatus::Unconfirmed !== $status || null === $builder || $form_id <= 0 ) {
			return false;
		}
		$case = Builder::tryFrom( $builder );
		if ( null === $case ) {
			return false;
		}
		$class = Builder::adapter( $case );
		if ( ! class_exists( $class ) ) {
			return false;
		}
		$adapter = new $class();
		$values = $adapter->values( $form_id );
		return '' !== Val::str( $values['consent_field'] ?? '' );
	}
}
