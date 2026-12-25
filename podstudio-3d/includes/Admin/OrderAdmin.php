<?php
/**
 * Design preview, production status and downloads on the order edit screen (HPOS and legacy).
 *
 * @package PODStudio
 */

namespace PODStudio\Admin;

use PODStudio\Designs\DesignRepository;
use PODStudio\Designs\DesignService;
use PODStudio\Rest\RestRoutes;
use PODStudio\Security\Capabilities;
use PODStudio\Storage\FileStore;
use PODStudio\Woo\OrderIntegration;

defined( 'ABSPATH' ) || exit;

final class OrderAdmin {

	public function register(): void {
		add_action( 'woocommerce_after_order_itemmeta', array( $this, 'item' ), 10, 3 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	public function assets(): void {
		$screen = get_current_screen();
		if ( $screen && in_array( $screen->id, array( 'shop_order', 'woocommerce_page_wc-orders' ), true ) ) {
			wp_enqueue_style( 'podstudio-admin', PODSTUDIO_URL . 'admin/admin.css', array(), PODSTUDIO_VERSION );
		}
	}

	/**
	 * @param int            $item_id
	 * @param \WC_Order_Item $item
	 */
	public function item( $item_id, $item, $product ): void {
		unset( $item_id, $product );
		if ( ! Capabilities::current_user_can_manage() || ! $item instanceof \WC_Order_Item_Product ) {
			return;
		}
		$uuid = (string) $item->get_meta( OrderIntegration::META_DESIGN );
		if ( '' === $uuid ) {
			return;
		}
		$design = DesignRepository::find_by_uuid( $uuid );
		echo '<div class="podstudio-order-item">';
		if ( ! $design ) {
			echo '<p class="podstudio-error">' . esc_html__( 'The design linked to this line no longer exists.', 'podstudio-3d' ) . '</p></div>';
			return;
		}
		$preview = FileStore::renders_for( (int) $design['id'], (int) $design['revision'], FileStore::KIND_PREVIEW )[ DesignService::PREVIEW_ZONE ] ?? null;
		if ( $preview ) {
			printf( '<img src="%s" alt="" width="96" height="96" />', esc_url( RestRoutes::file_url( $preview['uuid'] ) ) );
		}
		$state  = $item->get_meta( OrderIntegration::META_PRODUCTION );
		$status = is_array( $state ) ? (string) ( $state['status'] ?? '' ) : '';
		$labels = array(
			''          => __( 'Not prepared yet', 'podstudio-3d' ),
			'ready'     => __( 'Print files ready', 'podstudio-3d' ),
			'error'     => __( 'Production error', 'podstudio-3d' ),
			'cancelled' => __( 'Cancelled', 'podstudio-3d' ),
		);
		$order_id = $item->get_order_id();
		echo '<div>';
		printf(
			'<strong><a href="%s">%s</a></strong> <span class="podstudio-badge is-%s">%s</span><br/>',
			esc_url( admin_url( 'admin.php?page=' . AdminMenu::SLUG . '-designs&design=' . $design['uuid'] ) ),
			esc_html( sprintf( /* translators: %s: short id */ __( 'Design #%s', 'podstudio-3d' ), strtoupper( substr( $uuid, 0, 8 ) ) ) ),
			esc_attr( '' === $status ? 'pending' : $status ),
			esc_html( $labels[ $status ] ?? $status )
		);
		if ( 'error' === $status ) {
			echo '<span class="podstudio-error">' . esc_html( implode( ' ', (array) ( $state['errors'] ?? array() ) ) ) . '</span><br/>';
		}
		printf( '<a class="button button-small" href="%s">%s</a> ', esc_url( Downloads::order_url( $order_id ) ), esc_html__( 'Download print files (ZIP)', 'podstudio-3d' ) );
		printf( '<a class="button button-small" href="%s">%s</a>', esc_url( Downloads::prepare_url( $order_id ) ), esc_html__( 'Re-check files', 'podstudio-3d' ) );
		echo '</div></div>';
	}
}
