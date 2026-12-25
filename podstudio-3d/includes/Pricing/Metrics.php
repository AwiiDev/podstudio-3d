<?php
/**
 * What a print area's design is made of, as used for pricing and production limits: printed size,
 * colours, estimated embroidery stitches, element counts. Mirrored in studio/src/pricing.ts; both are
 * checked against tests/fixtures/pricing-cases.json.
 *
 * @package PODStudio
 */

namespace PODStudio\Pricing;

use PODStudio\Designs\DesignDocument;

defined( 'ABSPATH' ) || exit;

final class Metrics {

	/** Share of an element's box actually covered by thread, per type. */
	public const COVERAGE = array(
		'text'     => 0.35,
		'image'    => 0.8,
		'icon'     => 0.4,
		'qr'       => 0.5,
		'line'     => 0.3,
		'arrow'    => 0.3,
		'drawing'  => 0.2,
		'shape'    => 0.85,
		'outline'  => 0.15,
	);

	/**
	 * @param array<int, array<string, mixed>> $objects Normalized objects of one zone.
	 * @param array<string, mixed>             $zone    Zone config (width_mm, height_mm).
	 * @return array{width_mm:float, height_mm:float, area_cm2:float, colors:string[], photos:int, gradients:bool, stitches:int, texts:int, images:int, graphics:int}
	 */
	public static function measure( array $objects, array $zone, float $stitch_density = 2.8 ): array {
		$w        = (float) $zone['width_mm'];
		$h        = (float) $zone['height_mm'];
		$box      = null;
		$colors   = array();
		$photos   = 0;
		$gradient = false;
		$stitches = 0.0;
		$counts   = array( 'texts' => 0, 'images' => 0, 'graphics' => 0 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$add      = static function ( $c ) use ( &$colors ) {
			if ( is_string( $c ) && '' !== $c ) {
				$colors[ strtolower( $c ) ] = true;
			}
		};

		foreach ( $objects as $o ) {
			if ( empty( $o['visible'] ) ) {
				continue;
			}
			$b     = DesignDocument::bounds( $o );
			$left  = max( 0.0, $b['left'] );
			$top   = max( 0.0, $b['top'] );
			$right = min( $w, $b['right'] );
			$bot   = min( $h, $b['bottom'] );
			if ( $right <= $left || $bot <= $top ) {
				continue; // Entirely outside: not printed.
			}
			$box = $box
				? array( min( $box[0], $left ), min( $box[1], $top ), max( $box[2], $right ), max( $box[3], $bot ) )
				: array( $left, $top, $right, $bot );

			$type    = (string) $o['type'];
			$stroked = ! empty( $o['stroke'] ) && (float) ( $o['strokeWidth'] ?? 0 ) > 0;
			switch ( $type ) {
				case 'text':
					++$counts['texts'];
					$add( $o['fill'] ?? '' );
					if ( $stroked ) {
						$add( $o['stroke'] );
					}
					if ( ( $o['effect'] ?? 'none' ) !== 'none' ) {
						$add( $o['effectColor'] ?? '' );
						if ( in_array( $o['effect'], array( 'glow', 'neon', 'shadow', 'longShadow' ), true ) ) {
							$gradient = true; // Soft, semi-transparent edges.
						}
					}
					if ( ! empty( $o['gradientTo'] ) ) {
						$add( $o['gradientTo'] );
						$gradient = true;
					}
					$key = 'text';
					break;
				case 'image':
					++$counts['images'];
					++$photos;
					$key = 'image';
					break;
				case 'icon':
					++$counts['graphics'];
					$add( $o['fill'] ?? '' );
					$key = 'icon';
					break;
				case 'emoji':
					// Full-colour artwork, priced and limited like a picture.
					++$counts['graphics'];
					++$photos;
					$key = 'icon';
					break;
				case 'qr':
					++$counts['graphics'];
					$add( $o['fill'] ?? '' );
					$add( $o['background'] ?? '' );
					$key = 'qr';
					break;
				case 'line':
				case 'arrow':
				case 'drawing':
					++$counts['graphics'];
					$add( $o['stroke'] ?? '' );
					$key = $type;
					break;
				default:
					++$counts['graphics'];
					$add( $o['fill'] ?? '' );
					if ( $stroked ) {
						$add( $o['stroke'] );
					}
					$key = ! empty( $o['fill'] ) ? 'shape' : 'outline';
			}
			$stitches += ( $right - $left ) * ( $bot - $top ) * self::COVERAGE[ $key ] * $stitch_density;
		}

		$bw = $box ? $box[2] - $box[0] : 0.0;
		$bh = $box ? $box[3] - $box[1] : 0.0;
		return array(
			'width_mm'  => round( $bw, 2 ),
			'height_mm' => round( $bh, 2 ),
			'area_cm2'  => round( $bw * $bh / 100, 2 ),
			'colors'    => array_keys( $colors ),
			'photos'    => $photos,
			'gradients' => $gradient,
			// Rounded to the hundred, as embroiderers quote.
			'stitches'  => (int) ( round( $stitches / 100 ) * 100 ),
			'texts'     => $counts['texts'],
			'images'    => $counts['images'],
			'graphics'  => $counts['graphics'],
		);
	}

	/** Colours a technique has to reproduce: solid colours, plus a fixed count for photos. */
	public static function color_count( array $m, array $technique ): int {
		return count( $m['colors'] ) + ( $m['photos'] ? (int) $technique['photo_colors'] : 0 );
	}
}
