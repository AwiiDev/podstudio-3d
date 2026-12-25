<?php
/**
 * OpenAI image generation (gpt-image-1), with transparent background support.
 * Not verified against the live API in this repository.
 *
 * @package PODStudio
 */

namespace PODStudio\AI\Providers;

use PODStudio\AI\AiSettings;
use PODStudio\AI\Http;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class OpenAIProvider implements ProviderInterface {

	public function id(): string {
		return 'openai';
	}

	public function label(): string {
		return 'OpenAI';
	}

	public function operations(): array {
		return array( 'generate' );
	}

	public function is_configured(): bool {
		return '' !== AiSettings::key( 'openai' );
	}

	public function test() {
		$r = Http::request( 'GET', 'https://api.openai.com/v1/models', array( 'headers' => $this->headers(), 'timeout' => 15 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return 200 === $r[0] ? true : Http::error( 'openai', $r[0], $r[1] );
	}

	public function run( string $op, array $input ) {
		if ( 'generate' !== $op ) {
			return new WP_Error( 'podstudio_ai_unsupported', __( 'Operation not supported by this provider.', 'podstudio-3d' ) );
		}
		$headers                 = $this->headers();
		$headers['Content-Type'] = 'application/json';
		$r                       = Http::request(
			'POST',
			'https://api.openai.com/v1/images/generations',
			array(
				'headers' => $headers,
				'timeout' => 180,
				'body'    => wp_json_encode(
					array(
						'model'         => 'gpt-image-1',
						'prompt'        => (string) $input['prompt'],
						'size'          => '1024x1024',
						'n'             => 1,
						'background'    => ! empty( $input['transparent'] ) ? 'transparent' : 'auto',
						'output_format' => 'png',
					)
				),
			)
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( 200 !== $r[0] ) {
			return Http::error( 'openai', $r[0], $r[1] );
		}
		$data  = json_decode( $r[1], true );
		$bytes = base64_decode( (string) ( $data['data'][0]['b64_json'] ?? '' ), true );
		if ( ! $bytes ) {
			return new WP_Error( 'podstudio_ai_empty', __( 'The AI provider returned no image.', 'podstudio-3d' ) );
		}
		return array(
			'status' => 'done',
			'bytes'  => $bytes,
			'mime'   => 'image/png',
		);
	}

	public function poll( string $op, string $ref ) {
		unset( $op, $ref );
		return new WP_Error( 'podstudio_ai_unsupported', __( 'Operation not supported by this provider.', 'podstudio-3d' ) );
	}

	/**
	 * @return array<string, string>
	 */
	private function headers(): array {
		return array( 'Authorization' => 'Bearer ' . AiSettings::key( 'openai' ) );
	}
}
