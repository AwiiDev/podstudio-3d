<?php
/**
 * REST API: namespace podstudio/v1.
 *
 * Authorization model:
 * - Logged-in customers use WordPress cookie auth (X-WP-Nonce). The nonce only prevents CSRF; ownership
 *   is always checked against the record.
 * - Guests are identified by the HttpOnly SameSite=Lax owner cookie (see Ownership).
 * - Every state-changing route also requires the X-PODStudio-Request header, which a cross-site form
 *   cannot send and which forces a CORS preflight for cross-origin scripts.
 *
 * @package PODStudio
 */

namespace PODStudio\Rest;

use PODStudio\Designs\DesignRepository;
use PODStudio\Designs\DesignService;
use PODStudio\License\LicenseManager;
use PODStudio\Products\ProductConfig;
use PODStudio\Security\Ownership;
use PODStudio\Security\RateLimiter;
use PODStudio\Storage\FileStore;
use PODStudio\Support\Settings;
use RuntimeException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

final class RestRoutes {

	public const NS = 'podstudio/v1';

	private const UUID = '(?P<id>[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12})';

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function routes(): void {
		register_rest_route(
			self::NS,
			'/designs',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'create_design' ),
				'permission_callback' => array( $this, 'can_mutate' ),
				'args'                => array(
					'product_id'   => array( 'type' => 'integer', 'required' => true, 'minimum' => 1 ),
					'variation_id' => array( 'type' => 'integer', 'default' => 0, 'minimum' => 0 ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/designs/' . self::UUID,
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_design' ),
					'permission_callback' => '__return_true', // Ownership is checked in the callback.
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'save_design' ),
					'permission_callback' => array( $this, 'can_mutate' ),
					'args'                => array(
						'revision'     => array( 'type' => 'integer', 'required' => true, 'minimum' => 0 ),
						'variation_id' => array( 'type' => 'integer', 'default' => 0, 'minimum' => 0 ),
						'document'     => array( 'type' => 'object', 'required' => true ),
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/designs/' . self::UUID . '/renders',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'upload_render' ),
				'permission_callback' => array( $this, 'can_mutate' ),
				'args'                => array(
					'revision' => array( 'type' => 'integer', 'required' => true, 'minimum' => 0 ),
					'kind'     => array( 'type' => 'string', 'required' => true, 'enum' => array( FileStore::KIND_PRINT, FileStore::KIND_PREVIEW ) ),
					'zone'     => array( 'type' => 'string', 'default' => '', 'pattern' => '^[a-z0-9_-]{0,32}$' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/designs/' . self::UUID . '/cart',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'add_to_cart' ),
				'permission_callback' => array( $this, 'can_mutate' ),
				'args'                => array(
					'revision'     => array( 'type' => 'integer', 'required' => true, 'minimum' => 0 ),
					'variation_id' => array( 'type' => 'integer', 'default' => 0, 'minimum' => 0 ),
					'quantity'     => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'maximum' => 999 ),
					'attributes'   => array( 'type' => 'object', 'default' => array() ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/uploads',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'upload_image' ),
				'permission_callback' => array( $this, 'can_mutate' ),
			)
		);
		register_rest_route(
			self::NS,
			'/files/' . self::UUID,
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'serve_file' ),
				'permission_callback' => '__return_true', // Ownership is checked in the callback.
			)
		);
	}

	/**
	 * @return true|WP_Error
	 */
	public function can_mutate( WP_REST_Request $request ) {
		if ( '1' !== $request->get_header( 'x_podstudio_request' ) ) {
			return new WP_Error( 'podstudio_forbidden', __( 'Invalid request.', 'podstudio-3d' ), array( 'status' => 403 ) );
		}
		if ( ! LicenseManager::instance()->studio_enabled() ) {
			return new WP_Error( 'podstudio_unavailable', __( 'Product customization is temporarily unavailable.', 'podstudio-3d' ), array( 'status' => 503 ) );
		}
		return true;
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_design( WP_REST_Request $request ) {
		$product_id = (int) $request['product_id'];
		$product    = wc_get_product( $product_id );
		if ( ! $product || 'publish' !== $product->get_status() || ! ProductConfig::enabled_for( $product_id ) || $product->is_type( 'variation' ) ) {
			return new WP_Error( 'podstudio_product_unavailable', __( 'Customization is not available for this product.', 'podstudio-3d' ), array( 'status' => 404 ) );
		}
		if ( ! RateLimiter::hit( 'design_create', (int) Settings::get( 'designs_per_hour' ) ) ) {
			return self::too_many();
		}
		$owner = Ownership::for_new_record();
		if ( ! $owner ) {
			return new WP_Error( 'podstudio_login_required', __( 'Please log in to create a design.', 'podstudio-3d' ), array( 'status' => 401 ) );
		}
		$variation_id = DesignService::valid_variation( $product_id, (int) $request['variation_id'] );
		$design       = DesignRepository::create_draft( $product_id, $variation_id, $owner );
		return new WP_REST_Response( DesignRepository::to_public( $design ), 201 );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_design( WP_REST_Request $request ) {
		$design = DesignService::load_accessible( (string) $request['id'] );
		if ( is_wp_error( $design ) ) {
			return $design;
		}
		$public = DesignRepository::to_public( $design );
		// Image metadata the studio needs to redraw the document.
		$files          = DesignService::accessible_uploads( $design, \PODStudio\Designs\DesignDocument::referenced_files( $design['document'] ) );
		$public['assets'] = array_map( array( self::class, 'file_public' ), array_values( $files ) );
		return self::no_store( new WP_REST_Response( $public ) );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_design( WP_REST_Request $request ) {
		$design = DesignService::load_accessible( (string) $request['id'] );
		if ( is_wp_error( $design ) ) {
			return $design;
		}
		$result = DesignService::save( $design, (int) $request['revision'], (int) $request['variation_id'], $request->get_param( 'document' ) );
		return is_wp_error( $result ) ? $result : self::no_store( new WP_REST_Response( $result ) );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function upload_render( WP_REST_Request $request ) {
		$design = DesignService::load_accessible( (string) $request['id'] );
		if ( is_wp_error( $design ) ) {
			return $design;
		}
		if ( ! RateLimiter::hit( 'render_upload', 200 ) ) {
			return self::too_many();
		}
		$tmp = self::uploaded_tmp_path( $request );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}
		$result = DesignService::attach_render( $design, (int) $request['revision'], (string) $request['kind'], (string) $request['zone'], $tmp );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 201 );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function add_to_cart( WP_REST_Request $request ) {
		$design = DesignService::load_accessible( (string) $request['id'] );
		if ( is_wp_error( $design ) ) {
			return $design;
		}
		$attributes = array();
		foreach ( (array) $request['attributes'] as $key => $value ) {
			$key = sanitize_title( (string) $key );
			if ( 0 === strpos( $key, 'attribute_' ) && is_scalar( $value ) ) {
				$attributes[ $key ] = (string) $value;
			}
		}
		$result = DesignService::add_to_cart( $design, (int) $request['revision'], (int) $request['variation_id'], (int) $request['quantity'], $attributes );
		return is_wp_error( $result ) ? $result : self::no_store( new WP_REST_Response( $result ) );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function upload_image( WP_REST_Request $request ) {
		if ( ! RateLimiter::hit( 'image_upload', (int) Settings::get( 'uploads_per_hour' ) ) ) {
			return self::too_many();
		}
		$owner = Ownership::for_new_record();
		if ( ! $owner ) {
			return new WP_Error( 'podstudio_login_required', __( 'Please log in to upload images.', 'podstudio-3d' ), array( 'status' => 401 ) );
		}
		$tmp = self::uploaded_tmp_path( $request );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}
		try {
			$row = FileStore::store_customer_image( $tmp, $owner );
		} catch ( RuntimeException $e ) {
			return new WP_Error( 'podstudio_upload_failed', $e->getMessage(), array( 'status' => 400 ) );
		} finally {
			if ( is_file( $tmp ) ) {
				wp_delete_file( $tmp );
			}
		}
		return new WP_REST_Response( self::file_public( $row ), 201 );
	}

	/**
	 * Streams a private file after an ownership check. Never returns on success.
	 *
	 * @return WP_Error
	 */
	public function serve_file( WP_REST_Request $request ) {
		$row = FileStore::find_by_uuid( (string) $request['id'] );
		if ( ! $row || ! Ownership::can_access( $row ) ) {
			return new WP_Error( 'podstudio_not_found', __( 'File not found.', 'podstudio-3d' ), array( 'status' => 404 ) );
		}
		FileStore::stream( $row, '1' === $request->get_param( 'download' ) );
		return new WP_Error( 'podstudio_unreachable', '', array( 'status' => 500 ) );
	}

	/**
	 * Builds the URL the browser uses to fetch a private file. Adds a REST nonce for logged-in users,
	 * because <img> requests cannot send the X-WP-Nonce header.
	 */
	public static function file_url( string $uuid ): string {
		$url = rest_url( self::NS . '/files/' . $uuid );
		if ( is_user_logged_in() ) {
			$url = add_query_arg( '_wpnonce', wp_create_nonce( 'wp_rest' ), $url );
		}
		return $url;
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	public static function file_public( array $row ): array {
		return array(
			'id'     => $row['uuid'],
			'kind'   => $row['kind'],
			'width'  => (int) $row['width'],
			'height' => (int) $row['height'],
			'mime'   => $row['mime'],
			'url'    => self::file_url( (string) $row['uuid'] ),
		);
	}

	/**
	 * @return string|WP_Error
	 */
	private static function uploaded_tmp_path( WP_REST_Request $request ) {
		$files = $request->get_file_params();
		$file  = $files['file'] ?? null;
		if ( ! is_array( $file ) || UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) || ! is_uploaded_file( (string) $file['tmp_name'] ) ) {
			return new WP_Error( 'podstudio_no_file', __( 'No valid file was received. It may be larger than the server allows.', 'podstudio-3d' ), array( 'status' => 400 ) );
		}
		return (string) $file['tmp_name'];
	}

	private static function too_many(): WP_Error {
		return new WP_Error( 'podstudio_rate_limited', __( 'Too many requests. Please wait a moment and try again.', 'podstudio-3d' ), array( 'status' => 429 ) );
	}

	private static function no_store( WP_REST_Response $response ): WP_REST_Response {
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}
}
