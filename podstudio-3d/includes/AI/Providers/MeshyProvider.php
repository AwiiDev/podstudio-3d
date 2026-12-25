<?php
/**
 * Meshy multi-image to 3D: builds a textured GLB from up to 4 product photos (front, back, sides).
 * Asynchronous: run() starts a task, poll() checks it and downloads the GLB when ready.
 * Not verified against the live API in this repository.
 *
 * @package PODStudio
 */

namespace PODStudio\AI\Providers;

use PODStudio\AI\AiSettings;
use PODStudio\AI\Http;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class MeshyProvider implements ProviderInterface {

	private const BASE = 'https://api.meshy.ai/openapi/v1';

	public function id(): string {
		return 'meshy';
	}

	public function label(): string {
		return 'Meshy';
	}

	public function operations(): array {
		return array( 'model3d' );
	}

	public function is_configured(): bool {
		return '' !== AiSettings::key( 'meshy' );
	}

	public function test() {
		$r = Http::request( 'GET', self::BASE . '/balance', array( 'headers' => $this->headers(), 'timeout' => 15 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return 200 === $r[0] ? true : Http::error( 'meshy', $r[0], $r[1] );
	}

	public function run( string $op, array $input ) {
		if ( 'model3d' !== $op ) {
			return new WP_Error( 'podstudio_ai_unsupported', __( 'Operation not supported by this provider.', 'podstudio-3d' ) );
		}
		// Photos are sent inline (data URIs) so private media never has to be made public.
		$images = array();
		foreach ( array_slice( (array) $input['images'], 0, 4 ) as $path ) {
			$mime     = (string) wp_check_filetype( $path )['type'];
			$images[] = 'data:' . ( $mime ? $mime : 'image/png' ) . ';base64,' . base64_encode( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		}
		$headers                 = $this->headers();
		$headers['Content-Type'] = 'application/json';
		$r                       = Http::request(
			'POST',
			self::BASE . '/multi-image-to-3d',
			array(
				'headers' => $headers,
				'body'    => wp_json_encode(
					array(
						'image_urls'     => $images,
						'should_remesh'  => true,
						'should_texture' => true,
					)
				),
			)
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( $r[0] < 200 || $r[0] > 202 ) {
			return Http::error( 'meshy', $r[0], $r[1] );
		}
		$id = (string) ( json_decode( $r[1], true )['result'] ?? '' );
		if ( ! preg_match( '/^[A-Za-z0-9_-]{6,100}$/', $id ) ) {
			return new WP_Error( 'podstudio_ai_empty', __( 'The AI provider did not start the task.', 'podstudio-3d' ) );
		}
		return array(
			'status' => 'pending',
			'ref'    => $id,
		);
	}

	public function poll( string $op, string $ref ) {
		unset( $op );
		$r = Http::request( 'GET', self::BASE . '/multi-image-to-3d/' . rawurlencode( $ref ), array( 'headers' => $this->headers(), 'timeout' => 20 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( 200 !== $r[0] ) {
			return Http::error( 'meshy', $r[0], $r[1] );
		}
		$task   = json_decode( $r[1], true );
		$status = (string) ( $task['status'] ?? '' );
		if ( in_array( $status, array( 'FAILED', 'CANCELED', 'EXPIRED' ), true ) ) {
			return new WP_Error( 'podstudio_ai_failed', __( 'The 3D generation failed at the AI provider. Try clearer photos on a plain background.', 'podstudio-3d' ) );
		}
		if ( 'SUCCEEDED' !== $status ) {
			return array(
				'status'   => 'pending',
				'ref'      => $ref,
				'progress' => (int) ( $task['progress'] ?? 0 ),
			);
		}
		$bytes = Http::download( (string) ( $task['model_urls']['glb'] ?? '' ), 150 * MB_IN_BYTES );
		if ( is_wp_error( $bytes ) ) {
			return $bytes;
		}
		return array(
			'status' => 'done',
			'bytes'  => $bytes,
			'mime'   => 'model/gltf-binary',
		);
	}

	/**
	 * @return array<string, string>
	 */
	private function headers(): array {
		return array( 'Authorization' => 'Bearer ' . AiSettings::key( 'meshy' ) );
	}
}
