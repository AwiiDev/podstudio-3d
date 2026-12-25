<?php
/**
 * Authorized admin downloads: single print files and per-order production ZIPs.
 *
 * @package PODStudio
 */

namespace PODStudio\Admin;

use PODStudio\Production\ProductionQueue;
use PODStudio\Security\Capabilities;
use PODStudio\Storage\FileStore;
use PODStudio\Support\AuditLog;
use PODStudio\Woo\OrderIntegration;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

final class Downloads {

	public function register(): void {
		add_action( 'admin_post_podstudio_download_file', array( $this, 'file' ) );
		add_action( 'admin_post_podstudio_download_order', array( $this, 'order' ) );
		add_action( 'admin_post_podstudio_prepare_order', array( $this, 'prepare' ) );
	}

	public static function file_url( string $uuid ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=podstudio_download_file&file=' . $uuid ), 'podstudio_download_' . $uuid );
	}

	public static function order_url( int $order_id ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=podstudio_download_order&order=' . $order_id ), 'podstudio_order_' . $order_id );
	}

	public static function prepare_url( int $order_id ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=podstudio_prepare_order&order=' . $order_id ), 'podstudio_prepare_' . $order_id );
	}

	public function file(): void {
		$uuid = isset( $_GET['file'] ) ? sanitize_text_field( wp_unslash( $_GET['file'] ) ) : '';
		$this->guard( 'podstudio_download_' . $uuid );
		$row = FileStore::find_by_uuid( $uuid );
		if ( ! $row ) {
			wp_die( esc_html__( 'File not found.', 'podstudio-3d' ), 404 );
		}
		AuditLog::record( 'file_downloaded', 'file', $uuid );
		FileStore::stream( $row, true );
	}

	public function prepare(): void {
		$order_id = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;
		$this->guard( 'podstudio_prepare_' . $order_id );
		ProductionQueue::prepare( $order_id );
		$order = wc_get_order( $order_id );
		wp_safe_redirect( $order ? $order->get_edit_order_url() : admin_url() );
		exit;
	}

	public function order(): void {
		$order_id = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;
		$this->guard( 'podstudio_order_' . $order_id );
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_die( esc_html__( 'Order not found.', 'podstudio-3d' ), 404 );
		}
		if ( ! class_exists( 'ZipArchive' ) ) {
			wp_die( esc_html__( 'ZipArchive is not available on this server. Download the files individually from the design screen.', 'podstudio-3d' ) );
		}

		$tmp = wp_tempnam( 'podstudio-order-' . $order_id . '.zip' );
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $tmp, \ZipArchive::OVERWRITE ) ) {
			wp_die( esc_html__( 'Could not create the archive.', 'podstudio-3d' ) );
		}
		$manifest = array(
			'order'     => $order->get_order_number(),
			'generated' => gmdate( 'c' ),
			'items'     => array(),
		);
		foreach ( OrderIntegration::design_items( $order ) as $entry ) {
			$state  = ProductionQueue::build_manifest( $order, $entry['item'], $entry['design'] );
			$folder = sprintf( 'item-%d-%s', $entry['item']->get_id(), substr( (string) $entry['design']['uuid'], 0, 8 ) );
			foreach ( $state['files'] as $i => $file ) {
				$row = FileStore::find_by_uuid( $file['file'] );
				try {
					$path = $row ? FileStore::absolute( (string) $row['path'] ) : '';
				} catch ( RuntimeException $e ) {
					$path = '';
				}
				if ( $path && is_file( $path ) ) {
					$name = $folder . '/' . sanitize_file_name( $file['zone'] ) . '.png';
					$zip->addFile( $path, $name );
					$state['files'][ $i ]['path'] = $name;
				}
			}
			$state['product']    = $entry['item']->get_name();
			$manifest['items'][] = $state;
		}
		$zip->addFromString( 'manifest.json', (string) wp_json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
		$zip->close();

		AuditLog::record( 'order_files_downloaded', 'order', (string) $order_id );
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="podstudio-order-' . rawurlencode( (string) $order->get_order_number() ) . '.zip"' );
		header( 'Content-Length: ' . filesize( $tmp ) );
		readfile( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		wp_delete_file( $tmp );
		exit;
	}

	private function guard( string $nonce_action ): void {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'podstudio-3d' ), 403 );
		}
		check_admin_referer( $nonce_action );
	}
}
