<?php
/**
 * Contract for print-on-demand provider connectors (Printful, Printify, …).
 *
 * Not used by the MVP, which ships manual export only. Connectors must:
 * - keep API credentials server-side;
 * - send an idempotency key derived from (order id, order item id, design uuid) so a retried submission
 *   can never create a second paid order at the provider;
 * - report capabilities honestly: a connector is only marked supported after a real test against the
 *   provider's sandbox or an authorised account.
 *
 * @package PODStudio
 */

namespace PODStudio\Production\Providers;

defined( 'ABSPATH' ) || exit;

interface ProviderInterface {

	public function id(): string;

	public function label(): string;

	/**
	 * @return array{file_formats:string[], supports_sandbox:bool, supports_status_sync:bool}
	 */
	public function capabilities(): array;

	public function is_configured(): bool;

	/**
	 * Submits one order line. Must be safe to call twice with the same idempotency key.
	 *
	 * @param array<string, mixed> $manifest Output of ProductionQueue::build_manifest().
	 * @return array{status:string, external_id?:string, message?:string}
	 */
	public function submit( \WC_Order $order, \WC_Order_Item_Product $item, array $manifest, string $idempotency_key ): array;
}
