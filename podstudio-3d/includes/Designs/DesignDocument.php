<?php
/**
 * Design document schema: normalization of untrusted input and production validation.
 *
 * Units: every geometric value is in millimetres in the zone's coordinate space.
 * (x, y) is the CENTRE of the object, measured from the zone's top-left corner; rotation is in degrees
 * around that centre. Keeping physical units in the document makes DPI checks independent of the screen.
 *
 * @package PODStudio
 */

namespace PODStudio\Designs;

use InvalidArgumentException;
use PODStudio\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class DesignDocument {

	public const SCHEMA_VERSION       = 1;
	public const MAX_OBJECTS_PER_ZONE = 150;
	public const MAX_JSON_BYTES       = 524288;

	public const TYPES = array( 'text', 'image', 'rect', 'ellipse', 'triangle', 'star', 'line', 'arrow', 'icon', 'qr', 'drawing', 'emoji' );

	/** Size of a 3D emoji picture (the flat style is vector). */
	public const EMOJI_3D_PX = 256;

	public const MAX_DRAWING_POINTS = 4000;

	public const FILTERS = array( 'none', 'grayscale', 'sepia', 'invert', 'duotone' );
	public const MASKS   = array( 'none', 'circle', 'rounded', 'heart', 'star', 'hexagon', 'arch' );

	public const CURVES  = array( 'none', 'arc', 'circle', 'wave' );
	public const EFFECTS = array( 'none', 'shadow', 'extrude', 'longShadow', 'glow', 'neon', 'outline2' );

	public static function empty_document(): array {
		return array(
			'schemaVersion' => self::SCHEMA_VERSION,
			'zones'         => new \stdClass(),
		);
	}

	/**
	 * Builds a canonical document from untrusted input, keeping only whitelisted fields.
	 *
	 * @param mixed                               $input
	 * @param array<string, array<string, mixed>> $zones Zone configs keyed by id.
	 * @return array<string, mixed>
	 * @throws InvalidArgumentException With a developer-facing reason.
	 */
	public static function normalize( $input, array $zones ): array {
		if ( ! is_array( $input ) ) {
			throw new InvalidArgumentException( 'Document must be an object.' );
		}
		if ( (int) ( $input['schemaVersion'] ?? 0 ) !== self::SCHEMA_VERSION ) {
			throw new InvalidArgumentException( 'Unsupported schema version.' );
		}
		$out = array();
		foreach ( (array) ( $input['zones'] ?? array() ) as $zone_id => $zone ) {
			$zone_id = (string) $zone_id;
			if ( ! isset( $zones[ $zone_id ] ) ) {
				throw new InvalidArgumentException( 'Unknown print zone.' );
			}
			$objects = (array) ( $zone['objects'] ?? array() );
			if ( count( $objects ) > self::MAX_OBJECTS_PER_ZONE ) {
				throw new InvalidArgumentException( 'Too many objects in a zone.' );
			}
			$ids = array();
			$list = array();
			foreach ( $objects as $object ) {
				$normalized = self::normalize_object( $object );
				if ( isset( $ids[ $normalized['id'] ] ) ) {
					throw new InvalidArgumentException( 'Duplicate object id.' );
				}
				$ids[ $normalized['id'] ] = true;
				$list[]                   = $normalized;
			}
			$out[ $zone_id ] = array( 'objects' => $list );
			// Decoration technique chosen by the customer; checked against the product's offer when pricing.
			$technique = (string) ( $zone['technique'] ?? '' );
			if ( '' !== $technique ) {
				if ( ! preg_match( '/^[a-z0-9_-]{1,32}$/', $technique ) ) {
					throw new InvalidArgumentException( 'Invalid technique.' );
				}
				$out[ $zone_id ]['technique'] = $technique;
			}
		}
		return array(
			'schemaVersion' => self::SCHEMA_VERSION,
			'zones'         => $out,
		);
	}

	/**
	 * @param mixed $o
	 * @return array<string, mixed>
	 */
	private static function normalize_object( $o ): array {
		if ( ! is_array( $o ) ) {
			throw new InvalidArgumentException( 'Object must be an object.' );
		}
		$type = (string) ( $o['type'] ?? '' );
		if ( ! in_array( $type, self::TYPES, true ) ) {
			throw new InvalidArgumentException( 'Unknown object type.' );
		}
		$id = (string) ( $o['id'] ?? '' );
		if ( ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $id ) ) {
			throw new InvalidArgumentException( 'Invalid object id.' );
		}

		$base = array(
			'id'       => $id,
			'type'     => $type,
			'name'     => self::text_line( $o['name'] ?? '', 100 ),
			'x'        => self::num( $o['x'] ?? 0, -10000, 10000 ),
			'y'        => self::num( $o['y'] ?? 0, -10000, 10000 ),
			'width'    => self::num( $o['width'] ?? 1, 0.1, 10000 ),
			'height'   => self::num( $o['height'] ?? 1, 0.1, 10000 ),
			'rotation' => self::num( fmod( (float) ( $o['rotation'] ?? 0 ), 360 ), -360, 360 ),
			'opacity'  => self::num( $o['opacity'] ?? 1, 0, 1 ),
			'visible'  => ! array_key_exists( 'visible', $o ) || (bool) $o['visible'],
			'locked'   => ! empty( $o['locked'] ),
			'flipX'    => ! empty( $o['flipX'] ),
			'flipY'    => ! empty( $o['flipY'] ),
		);
		$group = (string) ( $o['groupId'] ?? '' );
		if ( '' !== $group ) {
			if ( ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $group ) ) {
				throw new InvalidArgumentException( 'Invalid group id.' );
			}
			$base['groupId'] = $group;
		}

		switch ( $type ) {
			case 'text':
				$family = (string) ( $o['fontFamily'] ?? '' );
				if ( ! in_array( $family, \PODStudio\Fonts\Fonts::allowed(), true ) ) {
					throw new InvalidArgumentException( 'Font not allowed.' );
				}
				$style = (string) ( $o['fontStyle'] ?? 'normal' );
				$align = (string) ( $o['align'] ?? 'center' );
				return $base + array(
					'text'          => self::multiline_text( $o['text'] ?? '', 2000 ),
					'fontFamily'    => $family,
					'fontSize'      => self::num( $o['fontSize'] ?? 10, 1, 1000 ),
					'fontStyle'     => in_array( $style, array( 'normal', 'bold', 'italic', 'italic bold' ), true ) ? $style : 'normal',
					'align'         => in_array( $align, array( 'left', 'center', 'right' ), true ) ? $align : 'center',
					'letterSpacing' => self::num( $o['letterSpacing'] ?? 0, -20, 50 ),
					'lineHeight'    => self::num( $o['lineHeight'] ?? 1.2, 0.5, 3 ),
					'fill'          => self::color( $o['fill'] ?? '#000000', false ),
					'stroke'        => self::color( $o['stroke'] ?? '', true ),
					'strokeWidth'   => self::num( $o['strokeWidth'] ?? 0, 0, 20 ),
					'curveStyle'    => self::choice( $o['curveStyle'] ?? 'none', self::CURVES ),
					'curve'         => self::num( $o['curve'] ?? 0, -100, 100 ),
					'effect'        => self::choice( $o['effect'] ?? 'none', self::EFFECTS ),
					'effectColor'   => self::color( $o['effectColor'] ?? '', true ),
					'effectSize'    => self::num( $o['effectSize'] ?? 0, 0, 30 ),
					'effectAngle'   => self::num( $o['effectAngle'] ?? 45, -180, 180 ),
					'gradientTo'    => self::color( $o['gradientTo'] ?? '', true ),
					'gradientAngle' => self::num( $o['gradientAngle'] ?? 90, 0, 360 ),
				);
			case 'image':
				$file_id = (string) ( $o['fileId'] ?? '' );
				if ( ! self::is_uuid( $file_id ) ) {
					throw new InvalidArgumentException( 'Invalid image reference.' );
				}
				$crop = null;
				if ( isset( $o['crop'] ) && is_array( $o['crop'] ) ) {
					$cx   = self::num( $o['crop']['x'] ?? 0, 0, 1 );
					$cy   = self::num( $o['crop']['y'] ?? 0, 0, 1 );
					$crop = array(
						'x'      => $cx,
						'y'      => $cy,
						'width'  => self::num( $o['crop']['width'] ?? 1, 0.01, 1 - $cx ),
						'height' => self::num( $o['crop']['height'] ?? 1, 0.01, 1 - $cy ),
					);
				}
				return $base + array(
					'fileId'       => $file_id,
					'crop'         => $crop,
					'filter'       => self::choice( $o['filter'] ?? 'none', self::FILTERS ),
					'filterColor1' => self::color( $o['filterColor1'] ?? '', true ),
					'filterColor2' => self::color( $o['filterColor2'] ?? '', true ),
					'brightness'   => self::num( $o['brightness'] ?? 0, -100, 100 ),
					'contrast'     => self::num( $o['contrast'] ?? 0, -100, 100 ),
					'mask'         => self::choice( $o['mask'] ?? 'none', self::MASKS ),
				);
			case 'icon':
				$icon = (string) ( $o['icon'] ?? '' );
				if ( ! preg_match( '/^[a-z0-9-]{1,64}$/', $icon ) ) {
					throw new InvalidArgumentException( 'Invalid icon.' );
				}
				return $base + array(
					'icon'        => $icon,
					'iconStyle'   => self::choice( $o['iconStyle'] ?? 'outline', array( 'outline', 'filled' ) ),
					'fill'        => self::color( $o['fill'] ?? '#111111', false ),
					'strokeWidth' => self::num( $o['strokeWidth'] ?? 2, 0.5, 4 ),
				);
			case 'emoji':
				$emoji = (string) ( $o['emoji'] ?? '' );
				if ( ! preg_match( '/^[a-z0-9-]{1,80}$/', $emoji ) ) {
					throw new InvalidArgumentException( 'Invalid emoji.' );
				}
				return $base + array(
					'emoji'      => $emoji,
					'emojiStyle' => self::choice( $o['emojiStyle'] ?? '3d', array( '3d', 'flat' ) ),
				);
			case 'drawing':
				$points = array_values( (array) ( $o['points'] ?? array() ) );
				if ( count( $points ) < 4 || count( $points ) % 2 || count( $points ) > self::MAX_DRAWING_POINTS * 2 ) {
					throw new InvalidArgumentException( 'Invalid drawing.' );
				}
				return $base + array(
					'points'      => array_map( static fn( $p ) => self::num( $p, 0, 1 ), $points ),
					'stroke'      => self::color( $o['stroke'] ?? '#111111', false ),
					'strokeWidth' => self::num( $o['strokeWidth'] ?? 1, 0.1, 50 ),
				);
			case 'qr':
				$data = self::text_line( $o['data'] ?? '', 500 );
				if ( '' === $data ) {
					throw new InvalidArgumentException( 'Empty QR code.' );
				}
				return $base + array(
					'data'       => $data,
					'fill'       => self::color( $o['fill'] ?? '#000000', false ),
					'background' => self::color( $o['background'] ?? '', true ),
				);
			default:
				$shape = $base + array(
					'fill'        => self::color( $o['fill'] ?? '#5E17EB', true ),
					'stroke'      => self::color( $o['stroke'] ?? '', true ),
					'strokeWidth' => self::num( $o['strokeWidth'] ?? 0, 0, 50 ),
				);
				if ( 'rect' === $type ) {
					$shape['cornerRadius'] = self::num( $o['cornerRadius'] ?? 0, 0, 1000 );
				}
				if ( 'star' === $type ) {
					$shape['numPoints']  = (int) self::num( $o['numPoints'] ?? 5, 3, 20 );
					$shape['innerRatio'] = self::num( $o['innerRatio'] ?? 0.5, 0.1, 0.9 );
				}
				return $shape;
		}
	}

	/**
	 * Zone ids that contain at least one visible object, in document order.
	 *
	 * @param array<string, mixed> $doc
	 * @return string[]
	 */
	public static function used_zones( array $doc ): array {
		$used = array();
		foreach ( (array) ( $doc['zones'] ?? array() ) as $zone_id => $zone ) {
			foreach ( (array) ( $zone['objects'] ?? array() ) as $o ) {
				if ( ! empty( $o['visible'] ) ) {
					$used[] = (string) $zone_id;
					break;
				}
			}
		}
		return $used;
	}

	/**
	 * @param array<string, mixed> $doc
	 * @return string[] Uploaded file UUIDs referenced by image objects.
	 */
	public static function referenced_files( array $doc ): array {
		$ids = array();
		foreach ( (array) ( $doc['zones'] ?? array() ) as $zone ) {
			foreach ( (array) ( $zone['objects'] ?? array() ) as $o ) {
				if ( 'image' === ( $o['type'] ?? '' ) ) {
					$ids[ $o['fileId'] ] = true;
				}
			}
		}
		return array_keys( $ids );
	}

	/**
	 * Production checks. Errors block the add to cart; warnings are shown to the customer.
	 *
	 * @param array<string, mixed>                $doc   Normalized document.
	 * @param array<string, array<string, mixed>> $zones Zone configs keyed by id.
	 * @param array<string, array<string, mixed>> $files Accessible upload rows keyed by uuid.
	 * @param bool                                $block_low_dpi Turn low-resolution warnings into errors.
	 * @return array{valid:bool, errors:array<int,array<string,mixed>>, warnings:array<int,array<string,mixed>>}
	 */
	public static function validate( array $doc, array $zones, array $files, bool $block_low_dpi ): array {
		$errors   = array();
		$warnings = array();

		if ( ! self::used_zones( $doc ) ) {
			$errors[] = self::issue( 'empty_design', '', '', __( 'Add at least one visible element to your design.', 'podstudio-3d' ) );
		}

		foreach ( (array) $doc['zones'] as $zone_id => $zone ) {
			$cfg = $zones[ $zone_id ] ?? null;
			if ( ! $cfg ) {
				$errors[] = self::issue( 'unknown_zone', (string) $zone_id, '', __( 'This print area is not available for this product.', 'podstudio-3d' ) );
				continue;
			}
			foreach ( $zone['objects'] as $o ) {
				if ( empty( $o['visible'] ) ) {
					continue;
				}
				$label = '' !== $o['name'] ? $o['name'] : $o['type'];

				$bounds = self::bounds( $o );
				$w      = (float) $cfg['width_mm'];
				$h      = (float) $cfg['height_mm'];
				$tol    = 0.5;
				if ( $bounds['right'] <= 0 || $bounds['left'] >= $w || $bounds['bottom'] <= 0 || $bounds['top'] >= $h ) {
					/* translators: %s: element name */
					$warnings[] = self::issue( 'outside_zone', (string) $zone_id, $o['id'], sprintf( __( '"%s" is entirely outside the printable area and will not be printed.', 'podstudio-3d' ), $label ) );
				} elseif ( $bounds['left'] < -$tol || $bounds['top'] < -$tol || $bounds['right'] > $w + $tol || $bounds['bottom'] > $h + $tol ) {
					/* translators: %s: element name */
					$warnings[] = self::issue( 'out_of_bounds', (string) $zone_id, $o['id'], sprintf( __( '"%s" extends beyond the printable area and will be cropped.', 'podstudio-3d' ), $label ) );
				}

				if ( 'image' === $o['type'] ) {
					$file = $files[ $o['fileId'] ] ?? null;
					if ( ! $file ) {
						$errors[] = self::issue( 'missing_image', (string) $zone_id, $o['id'], __( 'An image in your design is no longer available. Please upload it again.', 'podstudio-3d' ) );
						continue;
					}
					$dpi = self::effective_dpi( $o, (int) $file['width'], (int) $file['height'] );
					if ( $dpi < (int) $cfg['min_dpi'] ) {
						$issue = self::issue(
							'low_dpi',
							(string) $zone_id,
							$o['id'],
							/* translators: 1: element name, 2: effective DPI, 3: recommended DPI */
							sprintf( __( '"%1$s" may look blurry at this print size (%2$d DPI, %3$d recommended).', 'podstudio-3d' ), $label, $dpi, (int) $cfg['min_dpi'] ),
							array( 'dpi' => $dpi )
						);
						if ( $block_low_dpi ) {
							$errors[] = $issue;
						} else {
							$warnings[] = $issue;
						}
					}
				}

				if ( 'emoji' === $o['type'] && '3d' === $o['emojiStyle'] ) {
					$dpi = (int) floor( self::EMOJI_3D_PX / ( max( $o['width'], $o['height'] ) / 25.4 ) );
					if ( $dpi < (int) $cfg['min_dpi'] ) {
						$warnings[] = self::issue(
							'low_dpi',
							(string) $zone_id,
							$o['id'],
							/* translators: 1: effective DPI, 2: recommended DPI */
							sprintf( __( 'A 3D emoji is enlarged beyond its resolution (%1$d DPI, %2$d recommended): choose the flat style for large prints.', 'podstudio-3d' ), $dpi, (int) $cfg['min_dpi'] ),
							array( 'dpi' => $dpi )
						);
					}
				}

				if ( 'text' === $o['type'] && '' === trim( $o['text'] ) ) {
					$warnings[] = self::issue( 'empty_text', (string) $zone_id, $o['id'], __( 'A text element is empty.', 'podstudio-3d' ) );
				}
			}
		}

		return array(
			'valid'    => ! $errors,
			'errors'   => $errors,
			'warnings' => $warnings,
		);
	}

	/**
	 * Axis-aligned bounds of a rotated object, in mm.
	 *
	 * @param array<string, mixed> $o
	 * @return array{left:float, top:float, right:float, bottom:float}
	 */
	public static function bounds( array $o ): array {
		$rad = deg2rad( (float) $o['rotation'] );
		$cos = abs( cos( $rad ) );
		$sin = abs( sin( $rad ) );
		$hw  = ( $o['width'] * $cos + $o['height'] * $sin ) / 2;
		$hh  = ( $o['width'] * $sin + $o['height'] * $cos ) / 2;
		return array(
			'left'   => $o['x'] - $hw,
			'top'    => $o['y'] - $hh,
			'right'  => $o['x'] + $hw,
			'bottom' => $o['y'] + $hh,
		);
	}

	/**
	 * Effective print resolution of an image object: source pixels (after crop) per inch of printed size.
	 *
	 * @param array<string, mixed> $o
	 */
	public static function effective_dpi( array $o, int $px_width, int $px_height ): int {
		$crop = $o['crop'] ?? null;
		$src_w = $px_width * ( $crop ? $crop['width'] : 1 );
		$src_h = $px_height * ( $crop ? $crop['height'] : 1 );
		$dpi_w = $src_w / ( $o['width'] / 25.4 );
		$dpi_h = $src_h / ( $o['height'] / 25.4 );
		return (int) floor( min( $dpi_w, $dpi_h ) );
	}

	/**
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 */
	private static function issue( string $code, string $zone, string $object_id, string $message, array $data = array() ): array {
		return array(
			'code'     => $code,
			'zone'     => $zone,
			'objectId' => $object_id,
			'message'  => $message,
			'data'     => (object) $data,
		);
	}

	/**
	 * @param mixed $v
	 */
	private static function num( $v, float $min, float $max ): float {
		if ( ! is_numeric( $v ) || ! is_finite( (float) $v ) ) {
			throw new InvalidArgumentException( 'Invalid number.' );
		}
		return round( max( $min, min( $max, (float) $v ) ), 3 );
	}

	/**
	 * @param mixed    $v
	 * @param string[] $allowed First value is the default.
	 */
	private static function choice( $v, array $allowed ): string {
		return in_array( $v, $allowed, true ) ? (string) $v : $allowed[0];
	}

	/**
	 * @param mixed $v
	 */
	private static function color( $v, bool $allow_empty ): string {
		$v = (string) $v;
		if ( '' === $v && $allow_empty ) {
			return '';
		}
		if ( ! preg_match( '/^#[0-9a-fA-F]{6}$/', $v ) ) {
			throw new InvalidArgumentException( 'Invalid colour.' );
		}
		return strtolower( $v );
	}

	/**
	 * @param mixed $v
	 */
	private static function text_line( $v, int $max ): string {
		$v = preg_replace( '/[\x00-\x1F\x7F]/u', '', (string) $v );
		return mb_substr( (string) $v, 0, $max );
	}

	/**
	 * Keeps line breaks, strips other control characters. Stored as data and escaped on output.
	 *
	 * @param mixed $v
	 */
	private static function multiline_text( $v, int $max ): string {
		$v = str_replace( "\r\n", "\n", (string) $v );
		$v = preg_replace( '/[\x00-\x09\x0B-\x1F\x7F]/u', '', $v );
		if ( null === $v || ! mb_check_encoding( $v, 'UTF-8' ) ) {
			throw new InvalidArgumentException( 'Invalid text encoding.' );
		}
		return mb_substr( $v, 0, $max );
	}

	private static function is_uuid( string $v ): bool {
		return (bool) preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $v );
	}
}
