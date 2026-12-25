<?php
/**
 * Per-product customization configuration (print zones, fees, 3D model, colours).
 *
 * Stored as product meta on the parent product through the WC_Product CRUD API.
 *
 * @package PODStudio
 */

namespace PODStudio\Products;

use PODStudio\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class ProductConfig {

	public const META = '_podstudio_config';

	/**
	 * Where a print area faces on the product. Drives the 3D projection direction:
	 * front/back/left/right/top project along that axis, *_sleeve target the built-in shirt sleeves,
	 * wrap is a cylindrical print (mugs, bottles).
	 */
	public const PLACEMENTS = array( 'front', 'back', 'left', 'right', 'top', 'left_sleeve', 'right_sleeve', 'wrap', 'none' );

	/**
	 * Returns the config of a product (or of a variation's parent) when customization is enabled.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function enabled_for( int $product_id ): ?array {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return null;
		}
		if ( $product->is_type( 'variation' ) ) {
			$product = wc_get_product( $product->get_parent_id() );
			if ( ! $product ) {
				return null;
			}
		}
		$config = self::sanitize( (array) $product->get_meta( self::META, true ) );
		return ( $config['enabled'] && $config['zones'] ) ? $config : null;
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function for_product( \WC_Product $product ): array {
		return self::sanitize( (array) $product->get_meta( self::META, true ) );
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $input ): array {
		$zones = array();
		$seen  = array();
		foreach ( (array) ( $input['zones'] ?? array() ) as $zone ) {
			if ( ! is_array( $zone ) ) {
				continue;
			}
			$id = strtolower( preg_replace( '/[^a-z0-9_-]/i', '', (string) ( $zone['id'] ?? '' ) ) );
			$id = substr( $id, 0, 32 );
			if ( '' === $id || isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$placement   = (string) ( $zone['placement'] ?? 'none' );
			$area        = (array) ( $zone['area'] ?? array() );
			$ax          = self::num( $area['x'] ?? 0.2, 0, 0.95 );
			$ay          = self::num( $area['y'] ?? 0.15, 0, 0.95 );
			$zones[]     = array(
				'id'        => $id,
				'name'      => substr( sanitize_text_field( (string) ( $zone['name'] ?? $id ) ), 0, 60 ),
				'width_mm'  => self::num( $zone['width_mm'] ?? 0, 10, 2000 ),
				'height_mm' => self::num( $zone['height_mm'] ?? 0, 10, 2000 ),
				'min_dpi'   => (int) self::num( $zone['min_dpi'] ?? 150, 50, 1200 ),
				'print_dpi' => (int) self::num( $zone['print_dpi'] ?? Settings::get( 'default_print_dpi' ), 72, 1200 ),
				'fee'       => self::money( $zone['fee'] ?? 0 ),
				'placement' => in_array( $placement, self::PLACEMENTS, true ) ? $placement : 'none',
				'mesh'      => substr( preg_replace( '/[^A-Za-z0-9_.-]/', '', (string) ( $zone['mesh'] ?? '' ) ), 0, 64 ),
				// Real product photo for this view, and where the print area sits on it (fractions of the photo).
				'photo_id'  => max( 0, (int) ( $zone['photo_id'] ?? 0 ) ),
				'area'      => array(
					'x' => $ax,
					'y' => $ay,
					'w' => self::num( $area['w'] ?? 0.6, 0.02, 1 - $ax ),
					'h' => self::num( $area['h'] ?? 0.7, 0.02, 1 - $ay ),
				),
			);
			if ( count( $zones ) >= 12 ) {
				break;
			}
		}

		$colors = array();
		foreach ( (array) ( $input['colors'] ?? array() ) as $value => $hex ) {
			$hex = sanitize_hex_color( (string) $hex );
			$key = sanitize_title( (string) $value );
			if ( $hex && '' !== $key ) {
				$colors[ $key ] = $hex;
			}
		}

		$default_color = sanitize_hex_color( (string) ( $input['default_color'] ?? '' ) );

		$type = (string) ( $input['product_type'] ?? 'tshirt' );

		return array(
			'enabled'         => ! empty( $input['enabled'] ),
			'require_design'  => ! empty( $input['require_design'] ),
			'base_fee'        => self::money( $input['base_fee'] ?? 0 ),
			'product_type'    => isset( self::types()[ $type ] ) ? $type : 'other',
			// Photos of a white/light product are tinted with the variant colour; disable for coloured photos.
			'tint_photos'     => ! array_key_exists( 'tint_photos', $input ) || ! empty( $input['tint_photos'] ),
			'model_id'        => max( 0, (int) ( $input['model_id'] ?? 0 ) ),
			// Real photos taken all around the product, in turning order starting from the front.
			'spin_ids'        => self::spin_ids( $input['spin_ids'] ?? array() ),
			// What drives the 3D/360° view: see VIEW_SOURCES.
			'view_source'     => in_array( $input['view_source'] ?? '', self::VIEW_SOURCES, true ) ? $input['view_source'] : 'auto',
			// Decoration techniques offered (ids from the catalogue, in display order) and the default one.
			'techniques'      => array_values( array_unique( array_filter( array_map( static fn( $id ) => substr( strtolower( preg_replace( '/[^a-z0-9_-]/i', '', (string) $id ) ), 0, 32 ), (array) ( $input['techniques'] ?? array() ) ) ) ) ),
			'default_technique' => substr( strtolower( preg_replace( '/[^a-z0-9_-]/i', '', (string) ( $input['default_technique'] ?? '' ) ) ), 0, 32 ),
			'color_attribute' => sanitize_title( (string) ( $input['color_attribute'] ?? 'pa_color' ) ),
			'colors'          => $colors,
			'default_color'   => $default_color ? $default_color : '#f4f4f5',
			'zones'           => $zones,
		);
	}

	public const MAX_SPIN_FRAMES = 72;

	/**
	 * Source of the 3D/360° view. "auto" uses the best one available (3D model, then photo sequence,
	 * then the view photos); the others force one, keeping the unused assets for later.
	 */
	public const VIEW_SOURCES = array( 'auto', 'photos', 'spin', 'model' );

	/**
	 * The 3D model and 360° sequence the storefront should use, after applying the view source.
	 *
	 * @param array<string, mixed> $config
	 * @return array{model_id:int, spin_ids:int[]}
	 */
	public static function view_assets( array $config ): array {
		$source = $config['view_source'] ?? 'auto';
		return array(
			'model_id' => in_array( $source, array( 'auto', 'model' ), true ) ? (int) $config['model_id'] : 0,
			'spin_ids' => in_array( $source, array( 'auto', 'spin' ), true ) ? (array) $config['spin_ids'] : array(),
		);
	}

	/**
	 * Attachment ids of a 360° photo sequence (array or comma-separated list), deduplicated and capped.
	 *
	 * @param mixed $value
	 * @return int[]
	 */
	public static function spin_ids( $value ): array {
		$list = is_array( $value ) ? $value : explode( ',', (string) $value );
		$ids  = array();
		foreach ( $list as $id ) {
			$id = (int) $id;
			if ( $id > 0 && ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
		}
		return array_slice( $ids, 0, self::MAX_SPIN_FRAMES );
	}

	/**
	 * @param array<string, mixed> $config
	 * @return array<string, array<string, mixed>> zone id => zone
	 */
	public static function zones_by_id( array $config ): array {
		$out = array();
		foreach ( $config['zones'] as $zone ) {
			$out[ $zone['id'] ] = $zone;
		}
		return $out;
	}

	/**
	 * Print pixel size for a zone: physical size × print DPI.
	 *
	 * @param array<string, mixed> $zone
	 * @return array{0:int,1:int}
	 */
	public static function print_pixels( array $zone ): array {
		return array(
			(int) round( $zone['width_mm'] / 25.4 * $zone['print_dpi'] ),
			(int) round( $zone['height_mm'] / 25.4 * $zone['print_dpi'] ),
		);
	}

	/**
	 * @return array<string, string> product type => label
	 */
	public static function types(): array {
		return array(
			'tshirt'    => __( 'T-shirt', 'podstudio-3d' ),
			'hoodie'    => __( 'Hoodie / sweatshirt', 'podstudio-3d' ),
			'cap'       => __( 'Cap', 'podstudio-3d' ),
			'mug'       => __( 'Mug', 'podstudio-3d' ),
			'tote'      => __( 'Tote bag', 'podstudio-3d' ),
			'poster'    => __( 'Poster / canvas', 'podstudio-3d' ),
			'phonecase' => __( 'Phone case', 'podstudio-3d' ),
			'other'     => __( 'Other product', 'podstudio-3d' ),
		);
	}

	/**
	 * Starting print areas per product type. Sizes are common DTG/DTF/sublimation limits, not a provider
	 * contract: adjust them to what your print provider accepts. `area` is where the print area sits on
	 * the product photo of that view; merchants can widen it to the whole product for all-over printing.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function preset( string $type ): array {
		$z = static fn( string $id, string $name, float $w, float $h, float $fee, string $placement, array $area ) => array(
			'id'        => $id,
			'name'      => $name,
			'width_mm'  => $w,
			'height_mm' => $h,
			'min_dpi'   => 150,
			'print_dpi' => 300,
			'fee'       => $fee,
			'placement' => $placement,
			'area'      => array_combine( array( 'x', 'y', 'w', 'h' ), $area ),
		);
		switch ( $type ) {
			case 'hoodie':
				return array(
					$z( 'front', __( 'Front', 'podstudio-3d' ), 300, 300, 0, 'front', array( 0.3, 0.3, 0.4, 0.4 ) ),
					$z( 'back', __( 'Back', 'podstudio-3d' ), 350, 420, 5, 'back', array( 0.27, 0.22, 0.46, 0.55 ) ),
					$z( 'left_sleeve', __( 'Left sleeve', 'podstudio-3d' ), 90, 300, 3, 'left_sleeve', array( 0.4, 0.25, 0.2, 0.55 ) ),
					$z( 'right_sleeve', __( 'Right sleeve', 'podstudio-3d' ), 90, 300, 3, 'right_sleeve', array( 0.4, 0.25, 0.2, 0.55 ) ),
				);
			case 'cap':
				return array(
					$z( 'front', __( 'Front', 'podstudio-3d' ), 110, 55, 0, 'front', array( 0.3, 0.32, 0.4, 0.22 ) ),
					$z( 'left', __( 'Left side', 'podstudio-3d' ), 80, 40, 3, 'left', array( 0.3, 0.4, 0.35, 0.2 ) ),
					$z( 'right', __( 'Right side', 'podstudio-3d' ), 80, 40, 3, 'right', array( 0.35, 0.4, 0.35, 0.2 ) ),
					$z( 'back', __( 'Back', 'podstudio-3d' ), 80, 30, 3, 'back', array( 0.33, 0.45, 0.34, 0.15 ) ),
				);
			case 'mug':
				return array( $z( 'wrap', __( 'All around', 'podstudio-3d' ), 230, 95, 0, 'wrap', array( 0.1, 0.2, 0.8, 0.6 ) ) );
			case 'tote':
				return array(
					$z( 'front', __( 'Front', 'podstudio-3d' ), 330, 330, 0, 'front', array( 0.18, 0.35, 0.64, 0.55 ) ),
					$z( 'back', __( 'Back', 'podstudio-3d' ), 330, 330, 5, 'back', array( 0.18, 0.35, 0.64, 0.55 ) ),
				);
			case 'poster':
				return array( $z( 'front', __( 'Print', 'podstudio-3d' ), 297, 420, 0, 'front', array( 0, 0, 1, 1 ) ) );
			case 'phonecase':
				return array( $z( 'back', __( 'Back', 'podstudio-3d' ), 75, 155, 0, 'back', array( 0.1, 0.03, 0.8, 0.94 ) ) );
			case 'tshirt':
			default:
				return array(
					$z( 'front', __( 'Front', 'podstudio-3d' ), 300, 400, 0, 'front', array( 0.3, 0.22, 0.4, 0.5 ) ),
					$z( 'back', __( 'Back', 'podstudio-3d' ), 300, 400, 5, 'back', array( 0.3, 0.2, 0.4, 0.52 ) ),
					$z( 'left_sleeve', __( 'Left sleeve', 'podstudio-3d' ), 90, 90, 3, 'left_sleeve', array( 0.4, 0.25, 0.2, 0.2 ) ),
					$z( 'right_sleeve', __( 'Right sleeve', 'podstudio-3d' ), 90, 90, 3, 'right_sleeve', array( 0.4, 0.25, 0.2, 0.2 ) ),
				);
		}
	}

	/**
	 * @param mixed $v
	 */
	private static function num( $v, float $min, float $max ): float {
		$f = is_numeric( $v ) ? (float) $v : $min;
		return round( max( $min, min( $max, $f ) ), 2 );
	}

	/**
	 * @param mixed $v
	 */
	private static function money( $v ): float {
		$f = is_numeric( $v ) ? (float) $v : 0.0;
		return round( max( 0.0, min( 100000.0, $f ) ), 4 );
	}
}
