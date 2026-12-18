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

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


interface Adapter {


	public function builder(): string;

	public function register(): void;

	/**
	 * @return array<array-key,mixed>
	 */
	public function values( int $form_id ): array;

	/**
	 * @param array<array-key,mixed> $own
	 */
	public function save( int $form_id, array $own ): void;

	/**
	 * @return array<string,array{label:string,kind:string}>
	 */
	public function fields( int $form_id ): array;

	public function key( int $form_id ): string;

	public function own_key( int $form_id ): string;

	/**
	 * @return list<int>
	 */
	public function configured_forms(): array;

	public function hook(): string;

	public function store_key( int $form_id, string $key ): bool;

	/**
	 * @return list<string>
	 */
	public function consent_kinds(): array;
}
