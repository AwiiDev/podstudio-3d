<?php
/**
 * Stability AI (platform.stability.ai): background removal, ×4 upscale, image generation and
 * Stable Fast 3D (single image → textured GLB). Endpoints of the v2beta REST API.
 * Not verified against the live API in this repository: use "Test connection" in the settings and
 * run each operation once before enabling it for customers.
 *
 * @package PODStudio
 */

namespace PODStudio\AI\Providers;

use PODStudio\AI\AiSettings;
use PODStudio\AI\Http;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class StabilityProvider implements ProviderInterface {

	private const BASE = 'https://api.stability.ai';

	public function id(): string {
		return 'stability';
	}

	public function label(): string {
		return 'Stability AI';
	}

	public function operations(): array {
		return array( 'remove_bg', 'photo_bg', 'upscale', 'generate', 'model3d' );
	}

	public function is_configured(): bool {
		return '' !== AiSettings::key( 'stability' );
	}

	public function test() {
		$r = Http::request( 'GET', self::BASE . '/v1/user/balance', array( 'headers' => $this->headers( 'application/json' ), 'timeout' => 15 ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return 200 === $r[0] ? true : Http::error( 'stability', $r[0], $r[1] );
	}

	public function run( string $op, array $input ) {
		switch ( $op ) {
			case 'remove_bg':
			case 'photo_bg':
				return $this->image_call( '/v2beta/stable-image/edit/remove-background', $input['image'], array( 'output_format' => 'png' ), 'image/*' );
			case 'upscale':
				return $this->image_call( '/v2beta/stable-image/upscale/fast', $input['image'], array( 'output_format' => 'png' ), 'image/*' );
			case 'generate':
				$mp = Http::multipart(
					array(
						'prompt'        => (string) $input['prompt'],
						'aspect_ratio'  => '1:1',
						'output_format' => 'png',
					),
					array()
				);
				return $this->send( '/v2beta/stable-image/generate/core', $mp, 'image/*' );
			case 'model3d':
				return $this->image_call(
					'/v2beta/3d/stable-fast-3d',
					$input['images'][0],
					array(
						'texture_resolution' => '1024',
						'foreground_ratio'   => '0.85',
					),
					'*/*'
				);
		}
		return new WP_Error( 'podstudio_ai_unsupported', __( 'Operation not supported by this provider.', 'podstudio-3d' ) );
	}

	public function poll( string $op, string $ref ) {
		unset( $op, $ref );
		return new WP_Error( 'podstudio_ai_unsupported', __( 'Operation not supported by this provider.', 'podstudio-3d' ) );
	}

	/**
	 * @param array<string, string> $fields
	 * @return array<string, mixed>|WP_Error
	 */
	private function image_call( string $path, string $image, array $fields, string $accept ) {
		$mime = (string) wp_check_filetype( $image )['type'];
		$mp   = Http::multipart( $fields, array( 'image' => array( 'path' => $image, 'name' => basename( $image ), 'mime' => $mime ? $mime : 'image/png' ) ) );
		return $this->send( $path, $mp, $accept );
	}

	/**
	 * @param array{body:string, content_type:string} $mp
	 * @return array<string, mixed>|WP_Error
	 */
	private function send( string $path, array $mp, string $accept ) {
		$headers                 = $this->headers( $accept );
		$headers['Content-Type'] = $mp['content_type'];
		$r                       = Http::request( 'POST', self::BASE . $path, array( 'headers' => $headers, 'body' => $mp['body'], 'timeout' => 120 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		[ $status, $body, $type ] = $r;
		if ( 200 !== $status ) {
			return Http::error( 'stability', $status, $body );
		}
		return array(
			'status' => 'done',
			'bytes'  => $body,
			'mime'   => strtok( $type, ';' ),
		);
	}

	/**
	 * @return array<string, string>
	 */
	private function headers( string $accept ): array {
		return array(
			'Authorization' => 'Bearer ' . AiSettings::key( 'stability' ),
			'Accept'        => $accept,
		);
	}
}
