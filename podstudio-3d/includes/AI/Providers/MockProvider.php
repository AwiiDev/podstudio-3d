<?php
/**
 * Local stand-in for every AI operation, available only on local development sites (see Registry).
 * Lets the whole AI pipeline (jobs, quotas, polling, storage, 3D attachment) be tested without paid keys.
 * Results are deliberately simple: they are not AI.
 *
 * @package PODStudio
 */

namespace PODStudio\AI\Providers;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class MockProvider implements ProviderInterface {

	public function id(): string {
		return 'mock';
	}

	public function label(): string {
		return __( 'Simulation (local development only)', 'podstudio-3d' );
	}

	public function operations(): array {
		return array( 'remove_bg', 'photo_bg', 'upscale', 'generate', 'model3d' );
	}

	public function is_configured(): bool {
		return true;
	}

	public function test() {
		return true;
	}

	public function run( string $op, array $input ) {
		switch ( $op ) {
			case 'remove_bg':
			case 'photo_bg':
				return $this->png( $this->remove_background( (string) $input['image'] ) );
			case 'upscale':
				$src = $this->load( (string) $input['image'] );
				$dst = imagecreatetruecolor( imagesx( $src ) * 2, imagesy( $src ) * 2 );
				imagealphablending( $dst, false );
				imagesavealpha( $dst, true );
				imagecopyresampled( $dst, $src, 0, 0, 0, 0, imagesx( $dst ), imagesy( $dst ), imagesx( $src ), imagesy( $src ) );
				return $this->png( $dst );
			case 'generate':
				return $this->png( $this->generated( (string) $input['prompt'], ! empty( $input['transparent'] ) ) );
			case 'model3d':
				// Asynchronous like real 3D providers: the GLB is produced on the first poll.
				return array(
					'status' => 'pending',
					'ref'    => 'mock-' . wp_generate_password( 8, false ),
				);
		}
		return new WP_Error( 'podstudio_ai_unsupported', __( 'Operation not supported by this provider.', 'podstudio-3d' ) );
	}

	public function poll( string $op, string $ref ) {
		unset( $ref );
		if ( 'model3d' !== $op ) {
			return new WP_Error( 'podstudio_ai_unsupported', __( 'Operation not supported by this provider.', 'podstudio-3d' ) );
		}
		return array(
			'status' => 'done',
			'bytes'  => \PODStudio\AI\GlbWriter::torso(),
			'mime'   => 'model/gltf-binary',
		);
	}

	/**
	 * @return \GdImage
	 */
	private function load( string $path ) {
		$img = imagecreatefromstring( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! $img ) {
			$img = imagecreatetruecolor( 8, 8 );
		}
		imagepalettetotruecolor( $img );
		imagealphablending( $img, false );
		imagesavealpha( $img, true );
		return $img;
	}

	/**
	 * Flood fill from the borders with the corner colour (good enough for plain backgrounds).
	 *
	 * @return \GdImage
	 */
	private function remove_background( string $path ) {
		$img   = $this->load( $path );
		$w     = imagesx( $img );
		$h     = imagesy( $img );
		$ref   = imagecolorsforindex( $img, imagecolorat( $img, 0, 0 ) );
		$clear = imagecolorallocatealpha( $img, 0, 0, 0, 127 );
		$seen  = array();
		$stack = array( array( 0, 0 ), array( $w - 1, 0 ), array( 0, $h - 1 ), array( $w - 1, $h - 1 ) );
		while ( $stack ) {
			[ $x, $y ] = array_pop( $stack );
			$k         = $y * $w + $x;
			if ( $x < 0 || $y < 0 || $x >= $w || $y >= $h || isset( $seen[ $k ] ) ) {
				continue;
			}
			$seen[ $k ] = true;
			$c          = imagecolorsforindex( $img, imagecolorat( $img, $x, $y ) );
			if ( abs( $c['red'] - $ref['red'] ) + abs( $c['green'] - $ref['green'] ) + abs( $c['blue'] - $ref['blue'] ) > 60 ) {
				continue;
			}
			imagesetpixel( $img, $x, $y, $clear );
			array_push( $stack, array( $x + 1, $y ), array( $x - 1, $y ), array( $x, $y + 1 ), array( $x, $y - 1 ) );
		}
		return $img;
	}

	/**
	 * @return \GdImage
	 */
	private function generated( string $prompt, bool $transparent ) {
		$size = 1024;
		$img  = imagecreatetruecolor( $size, $size );
		imagealphablending( $img, true );
		imagesavealpha( $img, true );
		imagefill( $img, 0, 0, imagecolorallocatealpha( $img, 255, 255, 255, $transparent ? 127 : 0 ) );
		$seed = crc32( $prompt );
		for ( $i = 0; $i < 9; $i++ ) {
			$r = 380 - $i * 38;
			$c = imagecolorallocatealpha( $img, ( $seed >> ( $i % 3 * 8 ) ) & 255, 40 + $i * 20, 235 - $i * 15, 10 );
			imagefilledellipse( $img, 512, 512, $r * 2, $r * 2, $c );
		}
		imagestring( $img, 5, 40, 970, substr( 'AI demo: ' . $prompt, 0, 110 ), imagecolorallocate( $img, 20, 20, 20 ) );
		return $img;
	}

	/**
	 * @param \GdImage $img
	 * @return array<string, mixed>
	 */
	private function png( $img ): array {
		ob_start();
		imagepng( $img );
		$bytes = (string) ob_get_clean();
		imagedestroy( $img );
		return array(
			'status' => 'done',
			'bytes'  => $bytes,
			'mime'   => 'image/png',
		);
	}
}
