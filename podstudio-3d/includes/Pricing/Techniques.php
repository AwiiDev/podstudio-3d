<?php
/**
 * Decoration techniques (DTF, embroidery, screen printing…) with the merchant's price rules and the
 * production constraints of each one.
 *
 * @package PODStudio
 */

namespace PODStudio\Pricing;

defined( 'ABSPATH' ) || exit;

final class Techniques {

	public const OPTION = 'podstudio_techniques';
	public const MAX    = 24;

	/** Numeric price rules: name => [min, max]. Money in the store currency. */
	public const PRICE_FIELDS = array(
		'flat'              => array( 0, 100000 ),
		'per_cm2'           => array( 0, 1000 ),
		'per_color'         => array( 0, 100000 ),
		'per_1000_stitches' => array( 0, 100000 ),
		'per_text'          => array( 0, 100000 ),
		'per_image'         => array( 0, 100000 ),
		'per_graphic'       => array( 0, 100000 ),
		'setup'             => array( 0, 100000 ),
		'setup_per_color'   => array( 0, 100000 ),
		'min'               => array( 0, 100000 ),
	);

	/** Production constraints: name => [min, max] (0 = no limit). */
	public const LIMIT_FIELDS = array(
		'max_colors'     => array( 0, 64 ),
		'max_width_mm'   => array( 0, 5000 ),
		'max_height_mm'  => array( 0, 5000 ),
		'photo_colors'   => array( 1, 64 ),
		'stitch_density' => array( 0.5, 10 ),
	);

	/**
	 * Default catalogue. Prices are starting points for the merchant to adjust, not market data.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function defaults(): array {
		$discounts = array(
			array( 'min_qty' => 10, 'percent' => 5 ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			array( 'min_qty' => 25, 'percent' => 10 ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			array( 'min_qty' => 50, 'percent' => 15 ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			array( 'min_qty' => 100, 'percent' => 20 ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		);
		$t = static fn( string $id, string $name, string $desc, string $icon, array $price, array $limits = array(), array $flags = array() ) => self::sanitize_one(
			array_merge(
				array(
					'id'          => $id,
					'name'        => $name,
					'description' => $desc,
					'icon'        => $icon,
					'enabled'     => true,
					'discounts'   => $discounts,
				),
				$price,
				$limits,
				$flags
			)
		);
		return array(
			$t( 'dtf', __( 'DTF transfer', 'podstudio-3d' ), __( 'Full colour, photos and gradients, on any fabric. Soft, durable finish.', 'podstudio-3d' ), 'layers', array( 'per_cm2' => 0.03, 'min' => 4 ) ),
			$t( 'dtg', __( 'Direct to garment (DTG)', 'podstudio-3d' ), __( 'Ink printed straight into the cotton: very soft, ideal for photos.', 'podstudio-3d' ), 'shirt', array( 'per_cm2' => 0.035, 'min' => 5 ) ),
			$t( 'screen', __( 'Screen printing', 'podstudio-3d' ), __( 'Solid colours, very bright and long-lasting. One screen per colour: best for large runs.', 'podstudio-3d' ), 'grid', array( 'per_color' => 0.9, 'setup_per_color' => 25, 'min' => 2 ), array( 'max_colors' => 6 ), array( 'allow_photos' => false, 'allow_gradients' => false ) ),
			$t( 'embroidery', __( 'Embroidery', 'podstudio-3d' ), __( 'Stitched thread, premium look. Price by number of stitches, plus a one-off digitising fee.', 'podstudio-3d' ), 'sparkle', array( 'per_1000_stitches' => 0.9, 'setup' => 15, 'min' => 6 ), array( 'max_colors' => 12, 'max_width_mm' => 300, 'max_height_mm' => 300, 'stitch_density' => 2.8 ), array( 'allow_photos' => false, 'allow_gradients' => false ) ),
			$t( 'vinyl', __( 'Flex / vinyl', 'podstudio-3d' ), __( 'Cut vinyl in solid colours: sharp text and numbers (sports kits).', 'podstudio-3d' ), 'text', array( 'per_cm2' => 0.02, 'per_color' => 1.5, 'min' => 4 ), array( 'max_colors' => 3 ), array( 'allow_photos' => false, 'allow_gradients' => false ) ),
			$t( 'sublimation', __( 'Sublimation', 'podstudio-3d' ), __( 'Ink inside the fibres, no feel at all. White or light polyester only.', 'podstudio-3d' ), 'wand', array( 'per_cm2' => 0.02, 'min' => 3 ) ),
			$t( 'patch', __( 'Sewn patch', 'podstudio-3d' ), __( 'Embroidered or woven badge sewn onto the garment.', 'podstudio-3d' ), 'shapes', array( 'flat' => 8, 'setup' => 20 ), array( 'max_width_mm' => 100, 'max_height_mm' => 100 ) ),
			$t( 'engraving', __( 'Laser engraving', 'podstudio-3d' ), __( 'Engraved into wood, metal or leather. One tone.', 'podstudio-3d' ), 'magic', array( 'per_cm2' => 0.05, 'min' => 6 ), array( 'max_colors' => 1 ), array( 'allow_gradients' => false ) ),
			$t( 'uv', __( 'UV printing', 'podstudio-3d' ), __( 'Printed on hard objects (cases, mugs, signs), raised feel possible.', 'podstudio-3d' ), 'cube', array( 'per_cm2' => 0.04, 'min' => 5 ) ),
		);
	}

	/**
	 * The merchant's catalogue (defaults until it has been saved once).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, null );
		return is_array( $stored ) ? self::sanitize( $stored ) : self::defaults();
	}

	/**
	 * @param array<int, mixed> $list
	 * @return array<int, array<string, mixed>>
	 */
	public static function sanitize( array $list ): array {
		$out  = array();
		$seen = array();
		foreach ( $list as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$t = self::sanitize_one( $item );
			if ( '' === $t['id'] || isset( $seen[ $t['id'] ] ) ) {
				continue;
			}
			$seen[ $t['id'] ] = true;
			$out[]            = $t;
			if ( count( $out ) >= self::MAX ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * @param array<string, mixed> $in
	 * @return array<string, mixed>
	 */
	public static function sanitize_one( array $in ): array {
		$id   = substr( strtolower( preg_replace( '/[^a-z0-9_-]/i', '', (string) ( $in['id'] ?? '' ) ) ), 0, 32 );
		$name = substr( sanitize_text_field( (string) ( $in['name'] ?? $id ) ), 0, 60 );
		$t    = array(
			'id'              => $id,
			'name'            => '' !== $name ? $name : $id,
			'description'     => substr( sanitize_text_field( (string) ( $in['description'] ?? '' ) ), 0, 240 ),
			'icon'            => preg_match( '/^[a-zA-Z0-9]{1,24}$/', (string) ( $in['icon'] ?? '' ) ) ? (string) $in['icon'] : 'layers',
			'enabled'         => ! array_key_exists( 'enabled', $in ) || ! empty( $in['enabled'] ),
			'allow_photos'    => ! array_key_exists( 'allow_photos', $in ) || ! empty( $in['allow_photos'] ),
			'allow_gradients' => ! array_key_exists( 'allow_gradients', $in ) || ! empty( $in['allow_gradients'] ),
		);
		foreach ( self::PRICE_FIELDS + self::LIMIT_FIELDS as $field => [ $min, $max ] ) {
			$default     = array( 'photo_colors' => 4, 'stitch_density' => 2.8 )[ $field ] ?? 0;
			$v           = is_numeric( $in[ $field ] ?? null ) ? (float) $in[ $field ] : $default;
			$t[ $field ] = round( max( $min, min( $max, $v ) ), 4 );
		}
		$t['tiers']     = self::pairs( $in['tiers'] ?? array(), 'max_cm2', 'price', 100000, 100000 );
		$t['discounts'] = self::pairs( $in['discounts'] ?? array(), 'min_qty', 'percent', 1000000, 90 );
		return $t;
	}

	/**
	 * A list of {key: number, value: number} rows sorted by key, from an array or "a = b" lines.
	 *
	 * @param mixed $value
	 * @return array<int, array<string, float>>
	 */
	private static function pairs( $value, string $key, string $val, float $max_key, float $max_val ): array {
		$rows = array();
		if ( is_string( $value ) ) {
			foreach ( preg_split( '/[\r\n,;]+/', $value ) as $line ) {
				if ( preg_match( '/^\s*([0-9.]+)\s*[=:]\s*([0-9.]+)\s*$/', $line, $m ) ) {
					$rows[] = array( $key => $m[1], $val => $m[2] );
				}
			}
		} elseif ( is_array( $value ) ) {
			$rows = $value;
		}
		$out = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! is_numeric( $row[ $key ] ?? null ) || ! is_numeric( $row[ $val ] ?? null ) ) {
				continue;
			}
			$out[ (string) (float) $row[ $key ] ] = array(
				$key => round( max( 0, min( $max_key, (float) $row[ $key ] ) ), 2 ),
				$val => round( max( 0, min( $max_val, (float) $row[ $val ] ) ), 4 ),
			);
			if ( count( $out ) >= 20 ) {
				break;
			}
		}
		$out = array_values( $out );
		usort( $out, static fn( $a, $b ) => $a[ $key ] <=> $b[ $key ] );
		return $out;
	}

	/**
	 * Techniques offered for a product, keyed by id, in the product's order. A product without any keeps
	 * the simple pricing (base fee and print area fees), so existing products do not change price.
	 *
	 * @param array<string, mixed> $config Sanitized product config.
	 * @return array<string, array<string, mixed>>
	 */
	public static function for_product( array $config ): array {
		$catalogue = array();
		foreach ( self::all() as $t ) {
			if ( $t['enabled'] ) {
				$catalogue[ $t['id'] ] = $t;
			}
		}
		$out = array();
		foreach ( (array) ( $config['techniques'] ?? array() ) as $id ) {
			if ( isset( $catalogue[ $id ] ) ) {
				$out[ $id ] = $catalogue[ $id ];
			}
		}
		return $out;
	}

	/**
	 * Technique applied to a zone: the customer's choice when offered, else the product default, else
	 * the first offered one (null when the product offers none: zone fees only).
	 *
	 * @param array<string, array<string, mixed>> $offered
	 * @return array<string, mixed>|null
	 */
	public static function resolve( array $offered, string $chosen, string $default ): ?array {
		if ( '' !== $chosen && isset( $offered[ $chosen ] ) ) {
			return $offered[ $chosen ];
		}
		if ( '' !== $default && isset( $offered[ $default ] ) ) {
			return $offered[ $default ];
		}
		return $offered ? reset( $offered ) : null;
	}
}
