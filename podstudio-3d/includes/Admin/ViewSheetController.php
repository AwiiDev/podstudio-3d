<?php
/**
 * Merchant REST routes to turn a multi-view mockup sheet into product views.
 *
 * @package PODStudio
 */

namespace PODStudio\Admin;

use PODStudio\Products\ViewSheet;
use PODStudio\Rest\RestRoutes;
use PODStudio\Security\Capabilities;
use PODStudio\Support\AuditLog;
use RuntimeException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

final class ViewSheetController {

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function routes(): void {
		$common = array(
			'methods'             => 'POST',
			'permission_callback' => array( Capabilities::class, 'current_user_can_manage' ),
			'args'                => array(
				'attachment' => array( 'type' => 'integer', 'required' => true, 'minimum' => 1 ),
				'product'    => array( 'type' => 'integer', 'default' => 0, 'minimum' => 0 ),
			),
		);
		register_rest_route( RestRoutes::NS, '/admin/views/split', array( 'callback' => array( $this, 'split' ) ) + $common );
		register_rest_route( RestRoutes::NS, '/admin/views/mirror', array( 'callback' => array( $this, 'mirror' ) ) + $common );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function split( WP_REST_Request $request ) {
		$file = $this->image_file( (int) $request['attachment'] );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		// Large mockups (8K) need more memory than a normal admin request while GD holds the original.
		wp_raise_memory_limit( 'image' );
		if ( wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) ) < 768 * MB_IN_BYTES ) {
			@ini_set( 'memory_limit', '768M' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.IniSet.memory_limit_Disallowed
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		try {
			$views = ViewSheet::split( $file );
		} catch ( RuntimeException $e ) {
			return new WP_Error( 'podstudio_sheet', $e->getMessage(), array( 'status' => 422 ) );
		}
		$base = pathinfo( $file, PATHINFO_FILENAME );
		$out  = array();
		$wide = 0;
		foreach ( $views as $i => $view ) {
			$id = $this->sideload( $view['path'], $base . '-view-' . ( $i + 1 ) . '.png', (int) $request['product'] );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			// Narrow silhouettes are side views; wide ones are front then back, in reading order.
			$guess = $view['aspect'] < 0.7 ? 'right_sleeve' : ( 0 === $wide++ ? 'front' : 'back' );
			$out[] = array(
				'attachment' => $id,
				'url'        => wp_get_attachment_image_url( $id, 'large' ),
				'aspect'     => round( $view['aspect'], 3 ),
				'guess'      => $guess,
			);
		}
		AuditLog::record( 'view_sheet_split', 'attachment', (string) $request['attachment'], array( 'views' => count( $out ) ) );
		return new WP_REST_Response( array( 'views' => $out ) );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function mirror( WP_REST_Request $request ) {
		$file = $this->image_file( (int) $request['attachment'] );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		if ( 'image/png' !== wp_check_filetype( $file )['type'] ) {
			return new WP_Error( 'podstudio_sheet', __( 'Only cut-out PNG views can be mirrored.', 'podstudio-3d' ), array( 'status' => 400 ) );
		}
		$id = $this->sideload( ViewSheet::mirror( $file ), pathinfo( $file, PATHINFO_FILENAME ) . '-mirrored.png', (int) $request['product'] );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return new WP_REST_Response(
			array(
				'attachment' => $id,
				'url'        => wp_get_attachment_image_url( $id, 'large' ),
			)
		);
	}

	/**
	 * @return string|WP_Error
	 */
	private function image_file( int $attachment ) {
		// WordPress swaps big uploads for a "-scaled" 2560 px copy: always work from the full-resolution original.
		$file = function_exists( 'wp_get_original_image_path' ) ? (string) wp_get_original_image_path( $attachment ) : '';
		if ( '' === $file || ! is_file( $file ) ) {
			$file = (string) get_attached_file( $attachment );
		}
		if ( ! wp_attachment_is_image( $attachment ) || ! is_file( $file ) ) {
			return new WP_Error( 'podstudio_sheet', __( 'Choose an image from the media library.', 'podstudio-3d' ), array( 'status' => 400 ) );
		}
		return $file;
	}

	/**
	 * @return int|WP_Error
	 */
	private function sideload( string $tmp, string $name, int $parent ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$id = media_handle_sideload(
			array(
				'name'     => sanitize_file_name( $name ),
				'tmp_name' => $tmp,
			),
			$parent
		);
		if ( is_wp_error( $id ) && is_file( $tmp ) ) {
			wp_delete_file( $tmp );
		}
		return $id;
	}
}
