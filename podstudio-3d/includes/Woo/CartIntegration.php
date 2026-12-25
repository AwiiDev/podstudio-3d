<?php
/**
 * Cart integration: design-bound cart lines, server-side price, preview thumbnails.
 *
 * @package PODStudio
 */

namespace PODStudio\Woo;

use PODStudio\Designs\DesignRepository;
use PODStudio\Designs\DesignService;
use PODStudio\Products\Pricing;
use PODStudio\Products\ProductConfig;
use PODStudio\Rest\RestRoutes;
use PODStudio\Storage\FileStore;

defined( 'ABSPATH' ) || exit;

final class CartIntegration {

	public const ITEM_KEY = 'podstudio';

	/** @var array<string, array<string, mixed>|null> Per-request snapshot cache. */
	private array $snapshots = array();

	public function register(): void {
		add_filter( 'woocommerce_add_cart_item_data', array( $this, 'drop_untrusted_item_data' ), 1, 3 );
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'require_design' ), 10, 3 );
		add_filter( 'woocommerce_get_cart_item_from_session', array( $this, 'restore_from_session' ), 10, 2 );
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'apply_prices' ), 20 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'display_item_data' ), 10, 2 );
		add_filter( 'woocommerce_cart_item_thumbnail', array( $this, 'thumbnail' ), 10, 2 );
	}

	/**
	 * Design data may only be attached by DesignService (which passes it as the 5th add_to_cart
	 * argument). Anything resembling it in a request is dropped here.
	 *
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 */
	public function drop_untrusted_item_data( $data, $product_id, $variation_id ) {
		unset( $product_id, $variation_id );
		if ( isset( $data[ self::ITEM_KEY ] ) && ! $this->is_valid_item( $data[ self::ITEM_KEY ] ) ) {
			unset( $data[ self::ITEM_KEY ] );
		}
		return $data;
	}

	/**
	 * Blocks the regular add-to-cart button when the merchant requires a design. This filter runs for
	 * the classic form handler and the Store API; DesignService calls WC_Cart::add_to_cart() directly.
	 */
	public function require_design( $passed, $product_id, $quantity ) {
		unset( $quantity );
		$config = ProductConfig::enabled_for( (int) $product_id );
		if ( $passed && $config && $config['require_design'] ) {
			wc_add_notice( __( 'Please personalise this product before adding it to your cart.', 'podstudio-3d' ), 'error' );
			return false;
		}
		return $passed;
	}

	/**
	 * Drops cart lines whose design no longer exists or is no longer accessible to this customer.
	 *
	 * @param array<string, mixed> $item
	 * @param array<string, mixed> $session_values
	 * @return array<string, mixed>|false
	 */
	public function restore_from_session( $item, $session_values ) {
		if ( ! isset( $session_values[ self::ITEM_KEY ] ) ) {
			return $item;
		}
		if ( ! $this->is_valid_item( $session_values[ self::ITEM_KEY ] ) ) {
			return false;
		}
		$item[ self::ITEM_KEY ] = $session_values[ self::ITEM_KEY ];
		return $item;
	}

	/**
	 * Product price + customization surcharge, recomputed from the stored snapshot on every calculation.
	 * The base price is read from a fresh product object so repeated calls never compound.
	 */
	public function apply_prices( $cart ): void {
		if ( ! $cart || ( is_admin() && ! wp_doing_ajax() ) ) {
			return;
		}
		foreach ( $cart->get_cart() as $item ) {
			if ( empty( $item[ self::ITEM_KEY ]['design'] ) ) {
				continue;
			}
			$snapshot = $this->snapshot( (string) $item[ self::ITEM_KEY ]['design'] );
			$config   = $snapshot ? ProductConfig::enabled_for( (int) $snapshot['product_id'] ) : null;
			if ( ! $snapshot || ! $config ) {
				continue;
			}
			$fresh = wc_get_product( $item['data']->get_id() );
			if ( ! $fresh ) {
				continue;
			}
			$surcharge = Pricing::surcharge( $config, $snapshot['document'], (int) $item['quantity'] );
			$item['data']->set_price( (float) $fresh->get_price( 'edit' ) + $surcharge['total'] );
		}
	}

	/**
	 * @param array<int, array<string, mixed>> $data
	 * @param array<string, mixed>             $item
	 * @return array<int, array<string, mixed>>
	 */
	public function display_item_data( $data, $item ) {
		if ( empty( $item[ self::ITEM_KEY ]['design'] ) ) {
			return $data;
		}
		$snapshot = $this->snapshot( (string) $item[ self::ITEM_KEY ]['design'] );
		if ( ! $snapshot ) {
			return $data;
		}
		$config = ProductConfig::enabled_for( (int) $snapshot['product_id'] );
		$zones  = $config ? ProductConfig::zones_by_id( $config ) : array();
		$names  = array();
		foreach ( \PODStudio\Designs\DesignDocument::used_zones( $snapshot['document'] ) as $zone_id ) {
			$names[] = $zones[ $zone_id ]['name'] ?? $zone_id;
		}
		$data[] = array(
			'key'     => __( 'Custom design', 'podstudio-3d' ),
			'value'   => implode( ', ', $names ),
			'display' => esc_html( implode( ', ', $names ) . ' · #' . strtoupper( substr( (string) $snapshot['uuid'], 0, 8 ) ) ),
		);
		if ( $config ) {
			$surcharge = Pricing::surcharge( $config, $snapshot['document'], (int) ( $item['quantity'] ?? 1 ) );
			if ( $surcharge['total'] > 0 ) {
				$data[] = array(
					'key'     => __( 'Personalisation', 'podstudio-3d' ),
					'value'   => wp_strip_all_tags( wc_price( $surcharge['total'] ) ),
					'display' => wc_price( $surcharge['total'] ),
				);
			}
		}
		return $data;
	}

	/**
	 * @param string               $thumbnail
	 * @param array<string, mixed> $item
	 */
	public function thumbnail( $thumbnail, $item ) {
		if ( empty( $item[ self::ITEM_KEY ]['design'] ) ) {
			return $thumbnail;
		}
		$snapshot = $this->snapshot( (string) $item[ self::ITEM_KEY ]['design'] );
		if ( ! $snapshot ) {
			return $thumbnail;
		}
		$previews = FileStore::renders_for( (int) $snapshot['id'], (int) $snapshot['revision'], FileStore::KIND_PREVIEW );
		if ( ! isset( $previews[ DesignService::PREVIEW_ZONE ] ) ) {
			return $thumbnail;
		}
		return sprintf(
			'<img src="%s" alt="%s" class="podstudio-cart-preview" width="300" height="300" loading="lazy" />',
			esc_url( RestRoutes::file_url( (string) $previews[ DesignService::PREVIEW_ZONE ]['uuid'] ) ),
			esc_attr__( 'Your custom design', 'podstudio-3d' )
		);
	}

	/**
	 * @param mixed $data
	 */
	private function is_valid_item( $data ): bool {
		if ( ! is_array( $data ) || empty( $data['design'] ) || ! is_string( $data['design'] ) ) {
			return false;
		}
		$snapshot = $this->snapshot( $data['design'] );
		return null !== $snapshot;
	}

	/**
	 * Snapshot accessible to the current visitor, or null.
	 *
	 * @return array<string, mixed>|null
	 */
	private function snapshot( string $uuid ): ?array {
		if ( ! array_key_exists( $uuid, $this->snapshots ) ) {
			$design = DesignRepository::find_by_uuid( $uuid );
			$ok     = $design
				&& in_array( $design['status'], array( DesignRepository::STATUS_SNAPSHOT, DesignRepository::STATUS_ORDERED ), true )
				&& \PODStudio\Security\Ownership::can_access( $design );
			$this->snapshots[ $uuid ] = $ok ? $design : null;
		}
		return $this->snapshots[ $uuid ];
	}
}
