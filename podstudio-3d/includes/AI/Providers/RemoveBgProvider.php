<?php
/**
 * remove.bg background removal. Not verified against the live API in this repository.
 *
 * @package PODStudio
 */

namespace PODStudio\AI\Providers;

use PODStudio\AI\AiSettings;
use PODStudio\AI\Http;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class RemoveBgProvider implements ProviderInterface {

	public function id(): string {
		return 'removebg';
	}

	public function label(): string {
		return 'remove.bg';
	}

	public function operations(): array {
		return array( 'remove_bg', 'photo_bg' );
	}

	public function is_configured(): bool {
		return '' !== AiSettings::key( 'removebg' );
	}

	public function test() {
		$r = Http::request( 'GET', 'https://api.remove.bg/v1.0/account', array( 'headers' => array( 'X-Api-Key' => AiSettings::key( 'removebg' ) ), 'timeout' => 15 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return 200 === $r[0] ? true : Http::error( 'removebg', $r[0], $r[1] );
	}

	public function run( string $op, array $input ) {
		if ( ! in_array( $op, $this->operations(), true ) ) {
			return new WP_Error( 'podstudio_ai_unsupported', __( 'Operation not supported by this provider.', 'podstudio-3d' ) );
		}
		$mp = Http::multipart(
			array(
				'size'   => 'auto',
				'format' => 'png',
			),
			array( 'image_file' => array( 'path' => $input['image'], 'name' => basename( $input['image'] ), 'mime' => 'image/png' ) ) // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		);
		$r  = Http::request(
			'POST',
			'https://api.remove.bg/v1.0/removebg',
			array(
				'headers' => array(
					'X-Api-Key'    => AiSettings::key( 'removebg' ),
					'Content-Type' => $mp['content_type'],
					'Accept'       => 'image/png',
				),
				'body'    => $mp['body'],
			)
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return 200 === $r[0] ? array( 'status' => 'done', 'bytes' => $r[1], 'mime' => 'image/png' ) : Http::error( 'removebg', $r[0], $r[1] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
	}

	public function poll( string $op, string $ref ) {
		unset( $op, $ref );
		return new WP_Error( 'podstudio_ai_unsupported', __( 'Operation not supported by this provider.', 'podstudio-3d' ) );
	}
}
