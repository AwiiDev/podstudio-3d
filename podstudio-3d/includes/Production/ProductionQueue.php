<?php
/**
 * Prepares the production package of paid orders asynchronously (Action Scheduler), never during checkout.
 *
 * Preparation is idempotent: it verifies every print file against its recorded SHA-256 and writes a
 * manifest on each order line. Sending to a print provider is a separate, explicit step (see
 * Providers\ProviderInterface) so a retry here can never create a duplicate paid order upstream.
 *
 * @package PODStudio
 */

namespace PODStudio\Production;

use PODStudio\Designs\DesignDocument;
use PODStudio\Products\ProductConfig;
use PODStudio\Storage\FileStore;
use PODStudio\Support\Settings;
use PODStudio\Woo\OrderIntegration;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

final class ProductionQueue {

	public const HOOK  = 'podstudio_prepare_production';
	public const GROUP = 'podstudio';

	public const STATUS_READY     = 'ready';
	public const STATUS_ERROR     = 'error';
	public const STATUS_CANCELLED = 'cancelled';

	public function register(): void {
		add_action( 'woocommerce_order_status_processing', array( $this, 'schedule' ) );
		add_action( 'woocommerce_order_status_completed', array( $this, 'schedule' ) );
		add_action( 'woocommerce_order_status_cancelled', array( $this, 'cancel' ) );
		add_action( 'woocommerce_order_status_refunded', array( $this, 'cancel' ) );
		add_action( self::HOOK, array( self::class, 'prepare' ) );
	}

	public function schedule( $order_id ): void {
		if ( ! Settings::get( 'auto_prepare_production' ) ) {
			return;
		}
		self::enqueue( (int) $order_id );
	}

	public static function enqueue( int $order_id ): void {
		$args = array( 'order_id' => $order_id );
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::HOOK, $args, self::GROUP, true );
		} else {
			self::prepare( $order_id );
		}
	}

	public function cancel( $order_id ): void {
		$order = wc_get_order( (int) $order_id );
		if ( ! $order ) {
			return;
		}
		foreach ( OrderIntegration::design_items( $order ) as $entry ) {
			$state           = (array) $entry['item']->get_meta( OrderIntegration::META_PRODUCTION );
			$state['status'] = self::STATUS_CANCELLED;
			$state['at']     = gmdate( 'c' );
			$entry['item']->update_meta_data( OrderIntegration::META_PRODUCTION, $state );
			$entry['item']->save();
		}
	}

	/**
	 * Action Scheduler callback.
	 */
	public static function prepare( $order_id ): void {
		$order = wc_get_order( (int) $order_id );
		if ( ! $order || in_array( $order->get_status(), array( 'cancelled', 'refunded', 'failed' ), true ) ) {
			return;
		}
		$summary = array();
		foreach ( OrderIntegration::design_items( $order ) as $entry ) {
			$item   = $entry['item'];
			$design = $entry['design'];
			$state  = self::build_manifest( $order, $item, $design );
			$item->update_meta_data( OrderIntegration::META_PRODUCTION, $state );
			$item->save();
			$summary[] = $item->get_name() . ': ' . $state['status'];
		}
		if ( $summary ) {
			$order->add_order_note( 'PODStudio — ' . __( 'production files checked', 'podstudio-3d' ) . "\n" . implode( "\n", $summary ) );
		}
	}

	/**
	 * @param array<string, mixed> $design
	 * @return array<string, mixed>
	 */
	public static function build_manifest( \WC_Order $order, \WC_Order_Item_Product $item, array $design ): array {
		$errors = array();
		$files  = array();
		$prints = FileStore::renders_for( (int) $design['id'], (int) $design['revision'], FileStore::KIND_PRINT );
		// The raw config is used on purpose: the merchant may have disabled customization since the order.
		$parent = wc_get_product( (int) $design['product_id'] );
		$zones  = $parent ? ProductConfig::zones_by_id( ProductConfig::for_product( $parent ) ) : array();

		foreach ( DesignDocument::used_zones( $design['document'] ) as $zone_id ) {
			$row = $prints[ $zone_id ] ?? null;
			if ( ! $row ) {
				/* translators: %s: print area id */
				$errors[] = sprintf( __( 'Missing print file for "%s".', 'podstudio-3d' ), $zone_id );
				continue;
			}
			try {
				$path = FileStore::absolute( (string) $row['path'] );
			} catch ( RuntimeException $e ) {
				$errors[] = $e->getMessage();
				continue;
			}
			if ( ! is_file( $path ) || ! hash_equals( (string) $row['sha256'], (string) hash_file( 'sha256', $path ) ) ) {
				/* translators: %s: print area id */
				$errors[] = sprintf( __( 'Print file for "%s" is missing on disk or corrupted.', 'podstudio-3d' ), $zone_id );
				continue;
			}
			$zone    = $zones[ $zone_id ] ?? null;
			$files[] = array(
				'zone'      => $zone_id,
				'zoneName'  => $zone['name'] ?? $zone_id,
				'file'      => $row['uuid'],
				'width_px'  => (int) $row['width'],
				'height_px' => (int) $row['height'],
				'width_mm'  => $zone['width_mm'] ?? null,
				'height_mm' => $zone['height_mm'] ?? null,
				'dpi'       => $zone ? (int) round( $row['width'] / ( $zone['width_mm'] / 25.4 ) ) : null,
				'sha256'    => $row['sha256'],
			);
		}

		$product = $item->get_product();
		return array(
			'status'     => $errors ? self::STATUS_ERROR : self::STATUS_READY,
			'at'         => gmdate( 'c' ),
			'order'      => $order->get_order_number(),
			'design'     => $design['uuid'],
			'quantity'   => $item->get_quantity(),
			'sku'        => $product ? $product->get_sku() : '',
			'variation'  => $item->get_variation_id() ? wc_get_product_variation_attributes( $item->get_variation_id() ) : array(),
			'files'      => $files,
			'errors'     => $errors,
			'validation' => $design['validation'],
		);
	}
}
