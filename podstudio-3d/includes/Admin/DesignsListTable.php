<?php
/**
 * Paginated designs list (Designs admin screen).
 *
 * @package PODStudio
 */

namespace PODStudio\Admin;

use PODStudio\Designs\DesignDocument;
use PODStudio\Support\Db;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

final class DesignsListTable extends \WP_List_Table {

	private const STATUSES = array( 'ordered', 'snapshot', 'draft', 'archived' );

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'design',
				'plural'   => 'designs',
				'ajax'     => false,
			)
		);
	}

	/**
	 * @return array<string, string>
	 */
	public function get_columns() {
		return array(
			'design'  => __( 'Design', 'podstudio-3d' ),
			'product' => __( 'Product', 'podstudio-3d' ),
			'status'  => __( 'Status', 'podstudio-3d' ),
			'zones'   => __( 'Print areas', 'podstudio-3d' ),
			'owner'   => __( 'Customer', 'podstudio-3d' ),
			'order'   => __( 'Order', 'podstudio-3d' ),
			'updated' => __( 'Updated', 'podstudio-3d' ),
		);
	}

	/**
	 * @return array<string, string>
	 */
	protected function get_views() {
		global $wpdb;
		$table   = Db::designs();
		$counts  = (array) $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM {$table} GROUP BY status", OBJECT_K ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$current = $this->current_status();
		$base    = admin_url( 'admin.php?page=' . AdminMenu::SLUG . '-designs' );
		$labels  = array(
			'ordered'  => __( 'Ordered', 'podstudio-3d' ),
			'snapshot' => __( 'In cart', 'podstudio-3d' ),
			'draft'    => __( 'Drafts', 'podstudio-3d' ),
			'archived' => __( 'Archived', 'podstudio-3d' ),
		);
		$views   = array(
			'all' => sprintf( '<a href="%s" class="%s">%s</a>', esc_url( $base ), '' === $current ? 'current' : '', esc_html__( 'All (excl. archived)', 'podstudio-3d' ) ),
		);
		foreach ( $labels as $status => $label ) {
			$n                = isset( $counts[ $status ] ) ? (int) $counts[ $status ]->n : 0;
			$views[ $status ] = sprintf( '<a href="%s" class="%s">%s <span class="count">(%d)</span></a>', esc_url( add_query_arg( 'status', $status, $base ) ), $current === $status ? 'current' : '', esc_html( $label ), $n );
		}
		return $views;
	}

	public function prepare_items(): void {
		global $wpdb;
		$table    = Db::designs();
		$per_page = 20;
		$paged    = max( 1, $this->get_pagenum() );
		$where    = array( '1=1' );
		$args     = array();

		$status = $this->current_status();
		if ( '' !== $status ) {
			$where[] = 'status = %s';
			$args[]  = $status;
		} else {
			$where[] = "status <> 'archived'";
		}
		$search = isset( $_REQUEST['s'] ) ? strtolower( sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search = preg_replace( '/[^a-f0-9-]/', '', $search );
		if ( '' !== $search ) {
			$where[] = 'uuid LIKE %s';
			$args[]  = $wpdb->esc_like( $search ) . '%';
		}
		$where_sql = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$total = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}", $args ) ) : $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}" ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, uuid, product_id, variation_id, owner_user_id, status, document, order_id, updated_at FROM {$table} WHERE {$where_sql} ORDER BY updated_at DESC LIMIT %d OFFSET %d", array_merge( $args, array( $per_page, ( $paged - 1 ) * $per_page ) ) ), ARRAY_A );
		// phpcs:enable

		$this->items           = (array) $rows;
		$this->_column_headers = array( $this->get_columns(), array(), array() );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);
	}

	private function current_status(): string {
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return in_array( $status, self::STATUSES, true ) ? $status : '';
	}

	/**
	 * @param array<string, mixed> $item
	 */
	protected function column_design( $item ): string {
		$url = admin_url( 'admin.php?page=' . AdminMenu::SLUG . '-designs&design=' . $item['uuid'] );
		return sprintf( '<strong><a href="%s">#%s</a></strong>', esc_url( $url ), esc_html( strtoupper( substr( (string) $item['uuid'], 0, 8 ) ) ) );
	}

	/**
	 * @param array<string, mixed> $item
	 */
	protected function column_product( $item ): string {
		$product = wc_get_product( (int) ( $item['variation_id'] ? $item['variation_id'] : $item['product_id'] ) );
		return $product ? esc_html( $product->get_name() ) : '—';
	}

	/**
	 * @param array<string, mixed> $item
	 */
	protected function column_status( $item ): string {
		return '<span class="podstudio-badge is-' . esc_attr( (string) $item['status'] ) . '">' . esc_html( (string) $item['status'] ) . '</span>';
	}

	/**
	 * @param array<string, mixed> $item
	 */
	protected function column_zones( $item ): string {
		$doc = json_decode( (string) $item['document'], true );
		return esc_html( implode( ', ', is_array( $doc ) ? DesignDocument::used_zones( $doc ) : array() ) );
	}

	/**
	 * @param array<string, mixed> $item
	 */
	protected function column_owner( $item ): string {
		if ( (int) $item['owner_user_id'] > 0 ) {
			$user = get_userdata( (int) $item['owner_user_id'] );
			return $user ? esc_html( $user->display_name ) : '—';
		}
		return esc_html__( 'Guest', 'podstudio-3d' );
	}

	/**
	 * @param array<string, mixed> $item
	 */
	protected function column_order( $item ): string {
		if ( ! (int) $item['order_id'] ) {
			return '—';
		}
		$order = wc_get_order( (int) $item['order_id'] );
		return $order ? sprintf( '<a href="%s">#%s</a>', esc_url( $order->get_edit_order_url() ), esc_html( $order->get_order_number() ) ) : '#' . (int) $item['order_id'];
	}

	/**
	 * @param array<string, mixed> $item
	 */
	protected function column_updated( $item ): string {
		return esc_html( wp_date( 'Y-m-d H:i', strtotime( $item['updated_at'] . ' UTC' ) ) );
	}

	public function no_items(): void {
		esc_html_e( 'No designs yet.', 'podstudio-3d' );
	}
}
