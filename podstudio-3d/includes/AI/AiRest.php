<?php
/**
 * REST routes for AI features (namespace podstudio/v1).
 *
 * @package PODStudio
 */

namespace PODStudio\AI;

use PODStudio\Products\ProductConfig;
use PODStudio\Rest\RestRoutes;
use PODStudio\Security\Capabilities;
use PODStudio\Security\Ownership;
use PODStudio\Storage\FileStore;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

final class AiRest {

	private const UUID = '(?P<id>[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12})';

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function routes(): void {
		$rest = new RestRoutes();
		register_rest_route(
			RestRoutes::NS,
			'/ai',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'status' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			RestRoutes::NS,
			'/ai/jobs',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'create' ),
				'permission_callback' => array( $rest, 'can_mutate' ),
				'args'                => array(
					'op'          => array( 'type' => 'string', 'required' => true, 'enum' => array( 'remove_bg', 'upscale', 'generate' ) ),
					'file'        => array( 'type' => 'string', 'default' => '' ),
					'prompt'      => array( 'type' => 'string', 'default' => '' ),
					'transparent' => array( 'type' => 'boolean', 'default' => true ),
				),
			)
		);
		register_rest_route(
			RestRoutes::NS,
			'/ai/jobs/' . self::UUID,
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get' ),
				'permission_callback' => '__return_true', // Ownership checked in the callback.
			)
		);
		register_rest_route(
			RestRoutes::NS,
			'/admin/ai/jobs',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'create_merchant' ),
				'permission_callback' => array( Capabilities::class, 'current_user_can_manage' ),
				'args'                => array(
					'op'         => array( 'type' => 'string', 'required' => true, 'enum' => array( 'photo_bg', 'model3d' ) ),
					'product'    => array( 'type' => 'integer', 'required' => true, 'minimum' => 1 ),
					'attachment' => array( 'type' => 'integer', 'default' => 0, 'minimum' => 0 ),
					'provider'   => array( 'type' => 'string', 'default' => '', 'pattern' => '^[a-z0-9_-]{0,32}$' ),
				),
			)
		);
		// 3D providers from the product page: which are ready, and saving/testing a key without leaving it.
		register_rest_route(
			RestRoutes::NS,
			'/admin/ai/model3d',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'model3d_providers' ),
					'permission_callback' => array( Capabilities::class, 'current_user_can_manage' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'save_model3d_key' ),
					'permission_callback' => array( Capabilities::class, 'current_user_can_manage' ),
					'args'                => array(
						'provider' => array( 'type' => 'string', 'required' => true, 'pattern' => '^[a-z0-9_-]{1,32}$' ),
						'key'      => array( 'type' => 'string', 'default' => '' ),
						'test'     => array( 'type' => 'boolean', 'default' => true ),
					),
				),
			)
		);
	}

	/**
	 * Providers able to build a 3D model, whether each has a key, and the one used by default.
	 *
	 * @return array<string, mixed>
	 */
	public static function model3d_status(): array {
		$list = array();
		foreach ( Providers\Registry::ids_for( 'model3d' ) as $id ) {
			if ( 'mock' === $id ) {
				continue;
			}
			$provider = Providers\Registry::get( $id );
			$list[]   = array(
				'id'         => $id,
				'label'      => $provider->label(),
				'configured' => $provider->is_configured(),
				'constant'   => AiSettings::key_from_constant( $id ),
				'cost'       => AiSettings::cost( $id, 'model3d' ),
			);
		}
		return array(
			'providers' => $list,
			'default'   => AiSettings::provider_for( 'model3d' ),
		);
	}

	public function model3d_providers(): WP_REST_Response {
		return new WP_REST_Response( self::model3d_status() );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_model3d_key( WP_REST_Request $request ) {
		$id       = (string) $request['provider'];
		$provider = Providers\Registry::get( $id );
		if ( ! $provider || 'mock' === $id || ! in_array( 'model3d', $provider->operations(), true ) ) {
			return new WP_Error( 'podstudio_ai_unsupported', __( 'This provider cannot build 3D models.', 'podstudio-3d' ), array( 'status' => 400 ) );
		}
		$key = trim( (string) $request['key'] );
		if ( '' !== $key && ! AiSettings::save_key( $id, $key, array( 'model3d' ) ) ) {
			return new WP_Error( 'podstudio_ai_key', __( 'This API key does not look valid (8 to 300 characters, no spaces).', 'podstudio-3d' ), array( 'status' => 400 ) );
		}
		if ( ! $provider->is_configured() ) {
			return new WP_Error( 'podstudio_ai_key', __( 'Enter the API key first.', 'podstudio-3d' ), array( 'status' => 400 ) );
		}
		$result = $request['test'] ? $provider->test() : true;
		$out    = self::model3d_status();
		$out['ok'] = true === $result;
		/* translators: %s: provider name */
		$out['message'] = true === $result ? sprintf( __( '%s: key saved, connection OK.', 'podstudio-3d' ), $provider->label() ) : sprintf( __( '%1$s: key saved, but the test failed: %2$s', 'podstudio-3d' ), $provider->label(), $result->get_error_message() );
		return new WP_REST_Response( $out );
	}

	public function status(): WP_REST_Response {
		$owner = Ownership::current();
		$res   = new WP_REST_Response(
			array(
				'ops'   => AiSettings::customer_ops(),
				'quota' => AiService::remaining_quota( $owner ),
			)
		);
		$res->header( 'Cache-Control', 'no-store, private' );
		return $res;
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function create( WP_REST_Request $request ) {
		$job = AiService::create_customer_job( $request->get_params() );
		return is_wp_error( $job ) ? $job : new WP_REST_Response( self::public_job( $job ), 202 );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_merchant( WP_REST_Request $request ) {
		$product = wc_get_product( (int) $request['product'] );
		if ( ! $product ) {
			return new WP_Error( 'podstudio_not_found', __( 'Product not found.', 'podstudio-3d' ), array( 'status' => 404 ) );
		}
		$config = ProductConfig::for_product( $product );
		if ( 'model3d' === $request['op'] ) {
			// Front first: single-image providers use the first photo.
			$order  = array( 'front', 'back', 'left', 'right', 'left_sleeve', 'right_sleeve', 'top', 'wrap', 'none' );
			$zones  = $config['zones'];
			usort( $zones, static fn( $a, $b ) => array_search( $a['placement'], $order, true ) <=> array_search( $b['placement'], $order, true ) );
			$photos = array_values( array_unique( array_filter( array_map( static fn( $z ) => (int) $z['photo_id'], $zones ) ) ) );
			if ( ! $photos ) {
				return new WP_Error( 'podstudio_ai_no_photos', __( 'Add product photos to the views first.', 'podstudio-3d' ), array( 'status' => 400 ) );
			}
			$job = AiService::create_merchant_job( 'model3d', array( 'product' => $product->get_id(), 'attachments' => $photos ), (string) $request['provider'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		} else {
			$attachment = (int) $request['attachment'];
			$known      = array_map( static fn( $z ) => (int) $z['photo_id'], $config['zones'] );
			if ( ! $attachment || ! in_array( $attachment, $known, true ) ) {
				return new WP_Error( 'podstudio_ai_no_photos', __( 'This photo is not used by the product views.', 'podstudio-3d' ), array( 'status' => 400 ) );
			}
			$job = AiService::create_merchant_job( 'photo_bg', array( 'product' => $product->get_id(), 'attachment' => $attachment ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		}
		return is_wp_error( $job ) ? $job : new WP_REST_Response( self::public_job( $job ), 202 );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function get( WP_REST_Request $request ) {
		$job     = AiService::find_by_uuid( (string) $request['id'] );
		$allowed = $job && ( 'merchant' === $job['scope'] ? Capabilities::current_user_can_manage() : Ownership::can_access( $job ) );
		if ( ! $allowed ) {
			return new WP_Error( 'podstudio_not_found', __( 'Not found.', 'podstudio-3d' ), array( 'status' => 404 ) );
		}
		$res = new WP_REST_Response( self::public_job( AiService::nudge( $job ) ) );
		$res->header( 'Cache-Control', 'no-store, private' );
		return $res;
	}

	/**
	 * @param array<string, mixed> $job
	 * @return array<string, mixed>
	 */
	private static function public_job( array $job ): array {
		$output = (array) json_decode( (string) $job['output'], true );
		$out    = array(
			'id'       => $job['uuid'],
			'op'       => $job['op'],
			'status'   => $job['status'],
			'error'    => 'failed' === $job['status'] ? $job['error'] : '',
			'progress' => (int) ( $output['progress'] ?? 0 ),
		);
		if ( 'done' === $job['status'] && ! empty( $output['file'] ) ) {
			$row = FileStore::find_by_uuid( (string) $output['file'] );
			if ( $row ) {
				$out['asset'] = RestRoutes::file_public( $row );
			}
		}
		if ( 'done' === $job['status'] && ! empty( $output['attachment'] ) ) {
			$out['attachment'] = (int) $output['attachment'];
			$out['url']        = (string) ( $output['url'] ?? '' );
		}
		return $out;
	}
}
