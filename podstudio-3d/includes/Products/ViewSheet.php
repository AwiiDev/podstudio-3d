<?php
/**
 * Splits a mockup sheet showing several views of a product (front, back, sides) into one transparent PNG
 * per view, ready to be used as product views.
 *
 * Background removal works on plain, gradient and "fake transparency" checkerboard backgrounds: the
 * background colours are learnt from the image border, every pixel connected to the border that looks
 * like one of them is removed, holes inside products are filled back, and each remaining large
 * connected region becomes a view. Analysis runs on a ≤ 2048 px copy; crops come from the original.
 *
 * @package PODStudio
 */

namespace PODStudio\Products;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

final class ViewSheet {

	private const WORK_WIDTH   = 2048;
	private const OUTPUT_MAX   = 2048;
	private const MIN_AREA     = 0.012; // a view covers at least 1.2 % of the sheet
	private const COLOR_TOL    = 30;    // max per-channel distance to a background colour
	private const MAX_VIEWS    = 8;

	/**
	 * @return array<int, array{path:string, width:int, height:int, aspect:float, center:float}> Left to right.
	 * @throws RuntimeException When the image cannot be read or no view is found.
	 */
	public static function split( string $file ): array {
		$src = @imagecreatefromstring( (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! $src ) {
			throw new RuntimeException( __( 'This image cannot be read.', 'podstudio-3d' ) );
		}
		imagepalettetotruecolor( $src );
		$fw    = imagesx( $src );
		$fh    = imagesy( $src );
		$scale = min( 1, self::WORK_WIDTH / $fw );
		$w     = max( 1, (int) round( $fw * $scale ) );
		$h     = max( 1, (int) round( $fh * $scale ) );
		$work  = imagecreatetruecolor( $w, $h );
		imagealphablending( $work, false );
		imagesavealpha( $work, true );
		imagecopyresampled( $work, $src, 0, 0, 0, 0, $w, $h, $fw, $fh );

		$n   = $w * $h;
		$rgb = array();
		$a   = str_repeat( "\0", $n );
		$transparent = 0;
		for ( $y = 0, $i = 0; $y < $h; $y++ ) {
			for ( $x = 0; $x < $w; $x++, $i++ ) {
				$c         = imagecolorat( $work, $x, $y );
				$rgb[ $i ] = $c & 0xFFFFFF;
				$alpha     = ( $c >> 24 ) & 0x7F;
				if ( $alpha > 3 ) {
					$transparent++;
				}
				$a[ $i ] = chr( 255 - (int) round( $alpha * 255 / 127 ) );
			}
		}
		imagedestroy( $work );

		// mask: "1" = product, "0" = background.
		if ( $transparent > $n * 0.01 ) {
			$mask = '';
			for ( $i = 0; $i < $n; $i++ ) {
				$mask .= ord( $a[ $i ] ) > 64 ? '1' : '0';
			}
		} else {
			$mask = self::background_fill( $rgb, $w, $h );
		}
		unset( $rgb, $a );
		$mask = self::fill_holes( $mask, $w, $h );

		$views = array();
		foreach ( self::components( $mask, $w, $h ) as $comp ) {
			$views[] = self::export( $src, $comp, $scale, $fw, $fh );
		}
		imagedestroy( $src );
		if ( ! $views ) {
			throw new RuntimeException( __( 'No product was found on this image. Use a sheet with a plain or checkerboard background.', 'podstudio-3d' ) );
		}
		usort( $views, static fn( $p, $q ) => $p['center'] <=> $q['center'] );
		return $views;
	}

	/**
	 * Learns the background colours from the border and removes everything connected to it that matches.
	 *
	 * @param array<int, int> $rgb
	 */
	private static function background_fill( array $rgb, int $w, int $h ): string {
		$n = $w * $h;
		// Dominant border colours, bucketed (several for checkerboards and gradients).
		$buckets = array();
		$samples = 0;
		$border  = array();
		for ( $x = 0; $x < $w; $x += 2 ) {
			$border[] = $x;
			$border[] = ( $h - 1 ) * $w + $x;
		}
		for ( $y = 0; $y < $h; $y += 2 ) {
			$border[] = $y * $w;
			$border[] = $y * $w + $w - 1;
		}
		foreach ( $border as $i ) {
			$c   = $rgb[ $i ];
			$key = ( ( $c >> 19 ) & 0x1F ) << 10 | ( ( $c >> 11 ) & 0x1F ) << 5 | ( ( $c >> 3 ) & 0x1F );
			$buckets[ $key ] = ( $buckets[ $key ] ?? 0 ) + 1;
			$samples++;
		}
		arsort( $buckets );
		$refs = array();
		foreach ( $buckets as $key => $count ) {
			if ( $count < $samples * 0.03 || count( $refs ) >= 8 ) {
				break;
			}
			$refs[] = array( ( ( $key >> 10 ) & 0x1F ) * 8 + 4, ( ( $key >> 5 ) & 0x1F ) * 8 + 4, ( $key & 0x1F ) * 8 + 4 );
		}
		$checker = self::detect_checker( $rgb, $w, $h );
		if ( $checker ) {
			// "Fake transparency" checkerboard: a pixel is background only if it matches the colour the grid
			// predicts at that exact place (possibly darkened by a drop shadow). Fabric shading that happens to
			// have the light square's grey is rejected wherever a dark square is expected, so it cannot leak.
			$is_bg = static function ( int $i ) use ( $rgb, $w, $checker ): bool {
				return self::matches_checker( $rgb, $i % $w, intdiv( $i, $w ), $w, $checker );
			};
		} else {
			$is_bg = static function ( int $i ) use ( $rgb, $refs ): bool {
				$c = $rgb[ $i ];
				$r = ( $c >> 16 ) & 0xFF;
				$g = ( $c >> 8 ) & 0xFF;
				$b = $c & 0xFF;
				foreach ( $refs as $ref ) {
					if ( abs( $r - $ref[0] ) <= self::COLOR_TOL && abs( $g - $ref[1] ) <= self::COLOR_TOL && abs( $b - $ref[2] ) <= self::COLOR_TOL ) {
						return true;
					}
				}
				return false;
			};
		}
		$mask  = str_repeat( '1', $n );
		$stack = array();
		foreach ( $border as $i ) {
			if ( '1' === $mask[ $i ] && $is_bg( $i ) ) {
				$mask[ $i ] = '0';
				$stack[]    = $i;
			}
		}
		while ( $stack ) {
			$i = array_pop( $stack );
			$x = $i % $w;
			foreach ( array( $x > 0 ? $i - 1 : -1, $x < $w - 1 ? $i + 1 : -1, $i - $w, $i + $w ) as $j ) {
				if ( $j >= 0 && $j < $n && '1' === $mask[ $j ] && $is_bg( $j ) ) {
					$mask[ $j ] = '0';
					$stack[]    = $j;
				}
			}
		}
		if ( $checker ) {
			$mask = self::trim_edges( $mask, $rgb, $w, $h, $checker );
		}
		return $mask;
	}

	/**
	 * Removes the checker fragments left on the product outline (grid-line pixels whose far side is fabric):
	 * a few passes that only peel background-coloured pixels touching the background, so they cannot dig
	 * into fabric shading that happens to share a checker colour.
	 *
	 * @param array<int, int>      $rgb
	 * @param array<string, mixed> $k
	 */
	private static function trim_edges( string $mask, array $rgb, int $w, int $h, array $k ): string {
		$n = $w * $h;
		for ( $pass = 0; $pass < 4; $pass++ ) {
			$peel = array();
			for ( $i = $w; $i < $n - $w; $i++ ) {
				if ( '1' !== $mask[ $i ] ) {
					continue;
				}
				$x = $i % $w;
				if ( 0 === $x || $x === $w - 1 ) {
					continue;
				}
				if ( '0' !== $mask[ $i - 1 ] && '0' !== $mask[ $i + 1 ] && '0' !== $mask[ $i - $w ] && '0' !== $mask[ $i + $w ] ) {
					continue;
				}
				if ( self::shadowed_match( $rgb[ $i ], $k['even'] ) || self::shadowed_match( $rgb[ $i ], $k['odd'] ) ) {
					$peel[] = $i;
				}
			}
			if ( ! $peel ) {
				break;
			}
			foreach ( $peel as $i ) {
				$mask[ $i ] = '0';
			}
		}
		unset( $h );
		return $mask;
	}

	/**
	 * Detects a two-colour checkerboard on the image border and measures its period and phase.
	 *
	 * @param array<int, int> $rgb
	 * @return array{p:float, ox:float, oy:float, even:int[], odd:int[]}|null
	 */
	private static function detect_checker( array $rgb, int $w, int $h ): ?array {
		$lum = static fn( int $c ): float => ( ( ( $c >> 16 ) & 0xFF ) + ( ( $c >> 8 ) & 0xFF ) + ( $c & 0xFF ) ) / 3;
		// Two luminance levels along the top row.
		$row    = array();
		for ( $x = 0; $x < $w; $x++ ) {
			$row[] = $lum( $rgb[ 2 * $w + $x ] );
		}
		$lo = min( $row );
		$hi = max( $row );
		if ( $hi - $lo < 12 ) {
			return null;
		}
		$mid = ( $lo + $hi ) / 2;
		// Transitions along the top row and the left column give the period and the phase of the grid.
		$period = static function ( array $line ) use ( $mid ): ?array {
			$edges = array();
			for ( $k = 1, $c = count( $line ); $k < $c; $k++ ) {
				if ( ( $line[ $k - 1 ] < $mid ) !== ( $line[ $k ] < $mid ) ) {
					$edges[] = $k - 0.5;
				}
			}
			if ( count( $edges ) < 6 ) {
				return null;
			}
			$gaps = array();
			for ( $k = 1, $c = count( $edges ); $k < $c; $k++ ) {
				$gaps[] = $edges[ $k ] - $edges[ $k - 1 ];
			}
			sort( $gaps );
			$median = $gaps[ intdiv( count( $gaps ), 2 ) ];
			foreach ( $gaps as $g ) {
				if ( abs( $g - $median ) > max( 2.5, $median * 0.12 ) ) {
					return null; // Irregular: not a checkerboard (a gradient, a pattern, a product touching the edge…).
				}
			}
			$p = ( end( $edges ) - $edges[0] ) / ( count( $edges ) - 1 );
			return array( $p, fmod( $edges[0], $p ) );
		};
		$col = array();
		for ( $y = 0; $y < $h; $y++ ) {
			$col[] = $lum( $rgb[ $y * $w + 2 ] );
		}
		$px = $period( $row );
		$py = $period( $col );
		if ( ! $px || ! $py || abs( $px[0] - $py[0] ) > 2 ) {
			return null;
		}
		$p = ( $px[0] + $py[0] ) / 2;
		// Average colour of each parity class, measured at cell centres along the border.
		$sum = array( array( 0, 0, 0, 0 ), array( 0, 0, 0, 0 ) );
		$cx0 = $px[1] + $p / 2;
		$cy0 = $py[1] + $p / 2;
		foreach ( array( (int) floor( fmod( $cy0, $p ) ), $h - 1 - (int) ( $p / 2 ) ) as $y ) {
			for ( $x = $cx0; $x < $w; $x += $p ) {
				$xi            = (int) $x;
				$parity        = ( (int) floor( ( $xi - $px[1] ) / $p ) + (int) floor( ( $y - $py[1] ) / $p ) ) & 1;
				$c             = $rgb[ $y * $w + $xi ];
				$sum[ $parity ][0] += ( $c >> 16 ) & 0xFF;
				$sum[ $parity ][1] += ( $c >> 8 ) & 0xFF;
				$sum[ $parity ][2] += $c & 0xFF;
				$sum[ $parity ][3]++;
			}
		}
		if ( ! $sum[0][3] || ! $sum[1][3] ) {
			return null;
		}
		$avg = static fn( array $s ): array => array( $s[0] / $s[3], $s[1] / $s[3], $s[2] / $s[3] );
		return array(
			'p'    => $p,
			'ox'   => $px[1],
			'oy'   => $py[1],
			'even' => $avg( $sum[0] ),
			'odd'  => $avg( $sum[1] ),
		);
	}

	/**
	 * Whether a pixel is the checkerboard colour expected at (x, y), possibly shadowed. Pixels on a grid line
	 * are accepted only if the pixels on both sides of the line match their own expected colours: a uniform
	 * fabric region never satisfies both, so the flood cannot sneak in along the grid lines.
	 *
	 * @param array<int, int>      $rgb
	 * @param array<string, mixed> $k
	 */
	private static function matches_checker( array $rgb, int $x, int $y, int $w, array $k ): bool {
		$p  = $k['p'];
		$fx = ( $x - $k['ox'] ) / $p;
		$fy = ( $y - $k['oy'] ) / $p;
		$dx = min( $fx - floor( $fx ), ceil( $fx ) - $fx ) * $p;
		$dy = min( $fy - floor( $fy ), ceil( $fy ) - $fy ) * $p;
		$h  = (int) ( count( $rgb ) / $w );
		if ( $dx > 2.5 && $dy > 2.5 ) {
			return self::shadowed_match( $rgb[ $y * $w + $x ], ( (int) floor( $fx ) + (int) floor( $fy ) ) & 1 ? $k['odd'] : $k['even'] );
		}
		// On a grid line: look 4 px away on both sides, across the line(s).
		$probes = array();
		if ( $dx <= 2.5 ) {
			$probes[] = array( $x - 4, $y );
			$probes[] = array( $x + 4, $y );
		}
		if ( $dy <= 2.5 ) {
			$probes[] = array( $x, $y - 4 );
			$probes[] = array( $x, $y + 4 );
		}
		foreach ( $probes as [ $qx, $qy ] ) {
			if ( $qx < 0 || $qy < 0 || $qx >= $w || $qy >= $h ) {
				continue;
			}
			$parity = ( (int) floor( ( $qx - $k['ox'] ) / $p ) + (int) floor( ( $qy - $k['oy'] ) / $p ) ) & 1;
			if ( ! self::shadowed_match( $rgb[ $qy * $w + $qx ], $parity ? $k['odd'] : $k['even'] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Colour equals the expected one, or the same colour darkened (drop shadows), within JPEG noise.
	 *
	 * @param float[] $e
	 */
	private static function shadowed_match( int $c, array $e ): bool {
		$r = ( ( $c >> 16 ) & 0xFF ) + 0.5;
		$g = ( ( $c >> 8 ) & 0xFF ) + 0.5;
		$b = ( $c & 0xFF ) + 0.5;
		$f = ( $r + $g + $b ) / ( $e[0] + $e[1] + $e[2] + 1.5 );
		if ( $f < 0.45 || $f > 1.06 ) {
			return false;
		}
		return abs( $r - $e[0] * $f ) <= 7 && abs( $g - $e[1] * $f ) <= 7 && abs( $b - $e[2] * $f ) <= 7;
	}

	/**
	 * Background regions not connected to the border are holes inside a product (dark folds, inner collar).
	 */
	private static function fill_holes( string $mask, int $w, int $h ): string {
		$n     = $w * $h;
		$outer = str_repeat( '0', $n );
		$stack = array();
		$seed  = static function ( int $i ) use ( &$mask, &$outer, &$stack ): void {
			if ( '0' === $mask[ $i ] && '0' === $outer[ $i ] ) {
				$outer[ $i ] = '1';
				$stack[]     = $i;
			}
		};
		for ( $x = 0; $x < $w; $x++ ) {
			$seed( $x );
			$seed( ( $h - 1 ) * $w + $x );
		}
		for ( $y = 0; $y < $h; $y++ ) {
			$seed( $y * $w );
			$seed( $y * $w + $w - 1 );
		}
		while ( $stack ) {
			$i = array_pop( $stack );
			$x = $i % $w;
			foreach ( array( $x > 0 ? $i - 1 : -1, $x < $w - 1 ? $i + 1 : -1, $i - $w, $i + $w ) as $j ) {
				if ( $j >= 0 && $j < $n ) {
					$seed( $j );
				}
			}
		}
		for ( $i = 0; $i < $n; $i++ ) {
			if ( '0' === $mask[ $i ] && '0' === $outer[ $i ] ) {
				$mask[ $i ] = '1';
			}
		}
		return $mask;
	}

	/**
	 * Large connected product regions, each with its bounding box and pixel list.
	 *
	 * @return array<int, array{x0:int, y0:int, x1:int, y1:int, pixels:int[], w:int}>
	 */
	private static function components( string $mask, int $w, int $h ): array {
		$n     = $w * $h;
		$seen  = str_repeat( '0', $n );
		$found = array();
		for ( $start = 0; $start < $n; $start++ ) {
			if ( '1' !== $mask[ $start ] || '1' === $seen[ $start ] ) {
				continue;
			}
			$pixels         = array();
			$stack          = array( $start );
			$seen[ $start ] = '1';
			$x0             = $w;
			$y0             = $h;
			$x1             = 0;
			$y1             = 0;
			while ( $stack ) {
				$i        = array_pop( $stack );
				$pixels[] = $i;
				$x        = $i % $w;
				$y        = intdiv( $i, $w );
				$x0       = min( $x0, $x );
				$x1       = max( $x1, $x );
				$y0       = min( $y0, $y );
				$y1       = max( $y1, $y );
				foreach ( array( $x > 0 ? $i - 1 : -1, $x < $w - 1 ? $i + 1 : -1, $i - $w, $i + $w ) as $j ) {
					if ( $j >= 0 && $j < $n && '1' === $mask[ $j ] && '1' !== $seen[ $j ] ) {
						$seen[ $j ] = '1';
						$stack[]    = $j;
					}
				}
			}
			if ( count( $pixels ) >= $n * self::MIN_AREA ) {
				$found[] = compact( 'x0', 'y0', 'x1', 'y1', 'pixels', 'w' );
			}
		}
		usort( $found, static fn( $p, $q ) => count( $q['pixels'] ) <=> count( $p['pixels'] ) );
		return array_slice( $found, 0, self::MAX_VIEWS );
	}

	/**
	 * Crops one view from the full-resolution original, with a softened alpha edge.
	 *
	 * @param \GdImage            $src
	 * @param array<string, mixed> $c
	 * @return array{path:string, width:int, height:int, aspect:float, center:float}
	 */
	private static function export( $src, array $c, float $scale, int $fw, int $fh ): array {
		$w   = $c['w'];
		$pad = 6;
		$bx0 = max( 0, $c['x0'] - $pad );
		$by0 = max( 0, $c['y0'] - $pad );
		$bx1 = $c['x1'] + $pad;
		$by1 = $c['y1'] + $pad;
		$mw  = $bx1 - $bx0 + 1;
		$mh  = $by1 - $by0 + 1;

		// Component mask at analysis resolution, as a grey image (white = product).
		$m = imagecreatetruecolor( $mw, $mh );
		imagefill( $m, 0, 0, 0 );
		$white = imagecolorallocate( $m, 255, 255, 255 );
		foreach ( $c['pixels'] as $i ) {
			imagesetpixel( $m, $i % $w - $bx0, intdiv( $i, $w ) - $by0, $white );
		}
		imagefilter( $m, IMG_FILTER_GAUSSIAN_BLUR ); // soft, anti-aliased edge once scaled up

		// Matching crop of the original, scaled so the longest side is at most OUTPUT_MAX.
		$sx  = (int) floor( $bx0 / $scale );
		$sy  = (int) floor( $by0 / $scale );
		$sw  = min( $fw - $sx, (int) ceil( $mw / $scale ) );
		$sh  = min( $fh - $sy, (int) ceil( $mh / $scale ) );
		$k   = min( 1, self::OUTPUT_MAX / max( $sw, $sh ) );
		$ow  = max( 1, (int) round( $sw * $k ) );
		$oh  = max( 1, (int) round( $sh * $k ) );
		$out = imagecreatetruecolor( $ow, $oh );
		imagealphablending( $out, false );
		imagesavealpha( $out, true );
		imagecopyresampled( $out, $src, 0, 0, $sx, $sy, $ow, $oh, $sw, $sh );
		$ms = imagecreatetruecolor( $ow, $oh );
		imagecopyresampled( $ms, $m, 0, 0, 0, 0, $ow, $oh, $mw, $mh );
		imagedestroy( $m );
		for ( $y = 0; $y < $oh; $y++ ) {
			for ( $x = 0; $x < $ow; $x++ ) {
				$level = imagecolorat( $ms, $x, $y ) & 0xFF;
				if ( $level >= 250 ) {
					continue;
				}
				$px    = imagecolorat( $out, $x, $y ) & 0xFFFFFF;
				$alpha = $level <= 5 ? 127 : 127 - (int) round( $level * 127 / 255 );
				imagesetpixel( $out, $x, $y, ( $alpha << 24 ) | $px );
			}
		}
		imagedestroy( $ms );
		$path = trailingslashit( get_temp_dir() ) . 'podstudio-view-' . wp_generate_password( 10, false ) . '.png';
		imagepng( $out, $path, 6 );
		imagedestroy( $out );
		return array(
			'path'   => $path,
			'width'  => $ow,
			'height' => $oh,
			'aspect' => $ow / max( 1, $oh ),
			'center' => ( $c['x0'] + $c['x1'] ) / 2 / $w,
		);
	}

	/**
	 * Mirror image of a view (left side from a right-side photo, for symmetric products).
	 */
	public static function mirror( string $png ): string {
		$im = imagecreatefrompng( $png );
		imagealphablending( $im, false );
		imagesavealpha( $im, true );
		imageflip( $im, IMG_FLIP_HORIZONTAL );
		$path = trailingslashit( get_temp_dir() ) . 'podstudio-view-' . wp_generate_password( 10, false ) . '.png';
		imagepng( $im, $path, 6 );
		imagedestroy( $im );
		return $path;
	}
}
