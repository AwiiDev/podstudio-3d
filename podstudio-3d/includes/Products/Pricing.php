<?php
/**
 * Server-side customization pricing. Prices sent by the browser are never used.
 *
 * Per unit: base fee + for each used print area its fee and, when the product offers decoration
 * techniques, the technique's price for that design (size, colours, stitches, elements, minimum,
 * quantity discount) plus its one-off setup costs shared across the quantity ordered.
 * Mirrored in studio/src/pricing.ts.
 *
 * @package PODStudio
 */

namespace PODStudio\Products;

use PODStudio\Designs\DesignDocument;
use PODStudio\Pricing\Metrics;
use PODStudio\Pricing\Techniques;

defined( 'ABSPATH' ) || exit;

final class Pricing {

	/**
	 * Customization surcharge per unit.
	 *
	 * @param array<string, mixed> $config   Sanitized product config.
	 * @param array<string, mixed> $document Normalized design document.
	 * @param int                  $quantity Units ordered (setup costs are shared, discounts apply).
	 * @return array{base_fee:float, zones:array<string,float>, lines:array<string,array<string,mixed>>, total:float}
	 */
	public static function surcharge( array $config, array $document, int $quantity = 1 ): array {
		$quantity = max( 1, $quantity );
		$zones    = ProductConfig::zones_by_id( $config );
		$offered  = Techniques::for_product( $config );
		$amounts  = array();
		$lines    = array();
		foreach ( DesignDocument::used_zones( $document ) as $zone_id ) {
			if ( ! isset( $zones[ $zone_id ] ) ) {
				continue;
			}
			$zone      = $zones[ $zone_id ];
			$technique = Techniques::resolve( $offered, (string) ( $document['zones'][ $zone_id ]['technique'] ?? '' ), (string) ( $config['default_technique'] ?? '' ) );
			$line      = self::zone_line( $zone, (array) $document['zones'][ $zone_id ]['objects'], $technique, $quantity );
			$lines[ $zone_id ]   = $line;
			$amounts[ $zone_id ] = $line['total'];
		}
		$base = (float) $config['base_fee'];
		return array(
			'base_fee' => $base,
			'zones'    => $amounts,
			'lines'    => $lines,
			'total'    => round( $base + array_sum( $amounts ), 2 ),
		);
	}

	/**
	 * Price of one print area, per unit.
	 *
	 * @param array<string, mixed>             $zone
	 * @param array<int, array<string, mixed>> $objects
	 * @param array<string, mixed>|null        $t Technique, or null for area fees only.
	 * @return array<string, mixed>
	 */
	public static function zone_line( array $zone, array $objects, ?array $t, int $quantity ): array {
		$fee = (float) $zone['fee'];
		if ( ! $t ) {
			return array(
				'technique' => '',
				'fee'       => $fee,
				'unit'      => 0.0,
				'setup'     => 0.0,
				'discount'  => 0.0,
				'total'     => round( $fee, 4 ),
			);
		}
		$m      = Metrics::measure( $objects, $zone, (float) $t['stitch_density'] );
		$colors = Metrics::color_count( $m, $t );

		$size = $m['area_cm2'] * $t['per_cm2'];
		if ( $t['tiers'] ) {
			// Size tiers replace the per-cm² rate: the first tier the design fits in, else the largest.
			$tier = end( $t['tiers'] );
			foreach ( $t['tiers'] as $row ) {
				if ( $m['area_cm2'] <= $row['max_cm2'] ) {
					$tier = $row;
					break;
				}
			}
			$size = $tier['price'];
		}
		$unit = $t['flat'] + $size
			+ $colors * $t['per_color']
			+ $m['stitches'] / 1000 * $t['per_1000_stitches']
			+ $m['texts'] * $t['per_text'] + $m['images'] * $t['per_image'] + $m['graphics'] * $t['per_graphic'];
		$unit = max( (float) $t['min'], $unit );

		$discount = 0.0;
		foreach ( $t['discounts'] as $row ) {
			if ( $quantity >= $row['min_qty'] ) {
				$discount = (float) $row['percent'];
			}
		}
		$unit  = $unit * ( 1 - $discount / 100 );
		$setup = $t['setup'] + $colors * $t['setup_per_color'];

		return array(
			'technique' => $t['id'],
			'fee'       => $fee,
			'unit'      => round( $unit, 4 ),
			'setup'     => round( $setup, 4 ),
			'discount'  => $discount,
			'metrics'   => array(
				'width_mm'  => $m['width_mm'],
				'height_mm' => $m['height_mm'],
				'area_cm2'  => $m['area_cm2'],
				'colors'    => $colors,
				'stitches'  => $m['stitches'],
			),
			'total'     => round( $fee + $unit + $setup / $quantity, 4 ),
		);
	}

	/**
	 * Production limits of the chosen techniques. Errors block the add to cart.
	 *
	 * @param array<string, mixed> $config
	 * @param array<string, mixed> $document
	 * @return array<int, array<string, mixed>>
	 */
	public static function technique_issues( array $config, array $document ): array {
		$zones   = ProductConfig::zones_by_id( $config );
		$offered = Techniques::for_product( $config );
		$issues  = array();
		foreach ( DesignDocument::used_zones( $document ) as $zone_id ) {
			$t = isset( $zones[ $zone_id ] ) ? Techniques::resolve( $offered, (string) ( $document['zones'][ $zone_id ]['technique'] ?? '' ), (string) ( $config['default_technique'] ?? '' ) ) : null;
			if ( ! $t ) {
				continue;
			}
			$m     = Metrics::measure( (array) $document['zones'][ $zone_id ]['objects'], $zones[ $zone_id ], (float) $t['stitch_density'] );
			$issue = static fn( string $code, string $message ) => array(
				'code'     => $code,
				'zone'     => (string) $zone_id,
				'objectId' => '',
				'message'  => $message,
				'data'     => (object) array( 'technique' => $t['id'] ),
			);
			if ( ! $t['allow_photos'] && $m['photos'] ) {
				/* translators: %s: technique name */
				$issues[] = $issue( 'technique_photos', sprintf( __( '%s cannot reproduce photos. Choose another technique or remove the images.', 'podstudio-3d' ), $t['name'] ) );
			}
			if ( ! $t['allow_gradients'] && $m['gradients'] ) {
				/* translators: %s: technique name */
				$issues[] = $issue( 'technique_gradients', sprintf( __( '%s only prints solid colours: remove gradients, glows and soft shadows.', 'podstudio-3d' ), $t['name'] ) );
			}
			$colors = Metrics::color_count( $m, $t );
			if ( $t['max_colors'] > 0 && $colors > $t['max_colors'] ) {
				/* translators: 1: technique name, 2: maximum colours, 3: colours used */
				$issues[] = $issue( 'technique_colors', sprintf( __( '%1$s allows %2$d colours at most; this design uses %3$d.', 'podstudio-3d' ), $t['name'], (int) $t['max_colors'], $colors ) );
			}
			if ( ( $t['max_width_mm'] > 0 && $m['width_mm'] > $t['max_width_mm'] + 0.5 ) || ( $t['max_height_mm'] > 0 && $m['height_mm'] > $t['max_height_mm'] + 0.5 ) ) {
				/* translators: 1: technique name, 2: max width, 3: max height */
				$issues[] = $issue( 'technique_size', sprintf( __( '%1$s is limited to %2$d × %3$d mm.', 'podstudio-3d' ), $t['name'], (int) $t['max_width_mm'], (int) $t['max_height_mm'] ) );
			}
		}
		return $issues;
	}
}
