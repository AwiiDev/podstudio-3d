<?php
/**
 * Order integration: copies the design reference onto order lines and links snapshots to orders.
 * Uses the WC_Order / WC_Order_Item CRUD API only, so it works with HPOS and legacy storage.
 *
 * @package PODStudio
 */

namespace PODStudio\Woo;

use PODStudio\Designs\DesignRepository;
use PODStudio\Designs\DesignService;
use PODStudio\Rest\RestRoutes;
use PODStudio\Storage\FileStore;
use PODStudio\Support\AuditLog;

defined( 'ABSPATH' ) || exit;

final class OrderIntegration {

	public const META_DESIGN     = '_podstudio_design';
	public const META_SURCHARGE  = '_podstudio_surcharge';
	public const META_PRODUCTION = '_podstudio_production';

	public function register(): void {
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'add_line_item_meta' ), 10, 4 );
		add_action( 'woocommerce_checkout_order_created', array( $this, 'link_designs' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'link_designs' ) );
		add_action( 'woocommerce_order_item_meta_end', array( $this, 'customer_item_display' ), 10, 4 );
	}

	/**
	 * Fires for both the classic checkout and the Store API (block checkout).
	 *
	 * @param \WC_Order_Item_Product $item
	 * @param string                $cart_item_key
	 * @param array<string, mixed>  $values
	 * @param \WC_Order             $order
	 */
	public function add_line_item_meta( $item, $cart_item_key, $values, $order ): void {
		unset( $cart_item_key, $order );
		if ( empty( $values[ CartIntegration::ITEM_KEY ]['design'] ) ) {
			return;
		}
		$snapshot = DesignRepository::find_by_uuid( (string) $values[ CartIntegration::ITEM_KEY ]['design'] );
		if ( ! $snapshot ) {
			return;
		}
		$item->update_meta_data( self::META_DESIGN, $snapshot['uuid'] );
		if ( is_array( $snapshot['pricing'] ) ) {
			$item->update_meta_data( self::META_SURCHARGE, $snapshot['pricing'] );
		}
	}

	/**
	 * @param \WC_Order $order
	 */
	public function link_designs( $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		foreach ( self::design_items( $order ) as $entry ) {
			if ( (int) $entry['design']['order_id'] !== $order->get_id() ) {
				DesignRepository::mark_ordered( (int) $entry['design']['id'], $order->get_id() );
				AuditLog::record( 'design_ordered', 'design', (string) $entry['design']['uuid'], array( 'order' => $order->get_id() ) );
			}
		}
	}

	/**
	 * Customer-facing order views (thank-you page, My Account, emails).
	 *
	 * @param int                   $item_id
	 * @param \WC_Order_Item        $item
	 * @param \WC_Order             $order
	 * @param bool                  $plain_text
	 */
	public function customer_item_display( $item_id, $item, $order, $plain_text = false ): void {
		unset( $item_id, $order );
		$uuid = (string) $item->get_meta( self::META_DESIGN );
		if ( '' === $uuid ) {
			return;
		}
		$label = __( 'Custom design', 'podstudio-3d' ) . ' #' . strtoupper( substr( $uuid, 0, 8 ) );
		if ( $plain_text ) {
			echo "\n" . esc_html( $label );
			return;
		}
		echo '<div class="podstudio-order-design"><small>' . esc_html( $label ) . '</small>';
		// Emails are read outside the site session, where private preview URLs cannot be authorized.
		if ( ! did_action( 'woocommerce_email_header' ) ) {
			$design = DesignService::load_accessible( $uuid );
			if ( ! is_wp_error( $design ) ) {
				$previews = FileStore::renders_for( (int) $design['id'], (int) $design['revision'], FileStore::KIND_PREVIEW );
				if ( isset( $previews[ DesignService::PREVIEW_ZONE ] ) ) {
					printf( '<br><img src="%s" alt="" width="120" height="120" style="border-radius:8px;margin-top:6px" loading="lazy" />', esc_url( RestRoutes::file_url( (string) $previews[ DesignService::PREVIEW_ZONE ]['uuid'] ) ) );
				}
			}
		}
		echo '</div>';
	}

	/**
	 * Order lines that carry a design, with their snapshot.
	 *
	 * @return array<int, array{item:\WC_Order_Item_Product, design:array<string,mixed>}>
	 */
	public static function design_items( \WC_Order $order ): array {
		$out = array();
		foreach ( $order->get_items() as $item ) {
			$uuid = (string) $item->get_meta( self::META_DESIGN );
			if ( '' === $uuid ) {
				continue;
			}
			$design = DesignRepository::find_by_uuid( $uuid );
			if ( $design ) {
				$out[] = array(
					'item'   => $item,
					'design' => $design,
				);
			}
		}
		return $out;
	}
}
