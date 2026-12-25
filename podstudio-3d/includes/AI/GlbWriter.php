<?php
/**
 * Minimal binary glTF (GLB 2.0) writer, used by the development mock provider to exercise the
 * "AI 3D model" pipeline end to end (storage, media library, viewer, projection) without a paid API.
 *
 * @package PODStudio
 */

namespace PODStudio\AI;

defined( 'ABSPATH' ) || exit;

final class GlbWriter {

	/**
	 * A smooth, slightly flattened torso-like ellipsoid (0.52 × 0.72 × 0.24 m) with normals and UVs.
	 */
	public static function torso(): string {
		$rx    = 0.26;
		$ry    = 0.36;
		$rz    = 0.12;
		$lat   = 32;
		$lon   = 64;
		$pos   = array();
		$nrm   = array();
		$uv    = array();
		$index = array();
		for ( $i = 0; $i <= $lat; $i++ ) {
			$theta = M_PI * $i / $lat;
			for ( $j = 0; $j <= $lon; $j++ ) {
				$phi = 2 * M_PI * $j / $lon;
				$nx  = sin( $theta ) * sin( $phi );
				$ny  = cos( $theta );
				$nz  = sin( $theta ) * cos( $phi );
				array_push( $pos, $rx * $nx, $ry * $ny, $rz * $nz );
				$len = sqrt( ( $nx / $rx ) ** 2 + ( $ny / $ry ) ** 2 + ( $nz / $rz ) ** 2 ) ?: 1;
				array_push( $nrm, $nx / $rx / $len, $ny / $ry / $len, $nz / $rz / $len );
				array_push( $uv, $j / $lon, $i / $lat );
			}
		}
		for ( $i = 0; $i < $lat; $i++ ) {
			for ( $j = 0; $j < $lon; $j++ ) {
				$a = $i * ( $lon + 1 ) + $j;
				$b = $a + $lon + 1;
				array_push( $index, $a, $b, $a + 1, $b, $b + 1, $a + 1 );
			}
		}
		return self::mesh( $pos, $nrm, $uv, $index, array( 0.96, 0.96, 0.95, 1 ) );
	}

	/**
	 * @param float[] $pos
	 * @param float[] $nrm
	 * @param float[] $uv
	 * @param int[]   $index
	 * @param float[] $color RGBA base colour.
	 */
	public static function mesh( array $pos, array $nrm, array $uv, array $index, array $color ): string {
		$bin_pos = pack( 'g*', ...$pos );
		$bin_nrm = pack( 'g*', ...$nrm );
		$bin_uv  = pack( 'g*', ...$uv );
		$bin_idx = pack( 'V*', ...$index );
		$parts   = array( $bin_pos, $bin_nrm, $bin_uv, $bin_idx );
		$views   = array();
		$offset  = 0;
		$bin     = '';
		foreach ( $parts as $k => $data ) {
			$views[] = array( 'buffer' => 0, 'byteOffset' => $offset, 'byteLength' => strlen( $data ), 'target' => 3 === $k ? 34963 : 34962 );
			$bin    .= $data . str_repeat( "\0", ( 4 - strlen( $data ) % 4 ) % 4 );
			$offset  = strlen( $bin );
		}
		$count = intdiv( count( $pos ), 3 );
		$min   = array( INF, INF, INF );
		$max   = array( -INF, -INF, -INF );
		for ( $i = 0; $i < $count; $i++ ) {
			for ( $a = 0; $a < 3; $a++ ) {
				$min[ $a ] = min( $min[ $a ], $pos[ $i * 3 + $a ] );
				$max[ $a ] = max( $max[ $a ], $pos[ $i * 3 + $a ] );
			}
		}
		$gltf = array(
			'asset'       => array( 'version' => '2.0', 'generator' => 'PODStudio GlbWriter' ),
			'scene'       => 0,
			'scenes'      => array( array( 'nodes' => array( 0 ) ) ),
			'nodes'       => array( array( 'mesh' => 0, 'name' => 'product' ) ),
			'meshes'      => array( array( 'primitives' => array( array( 'attributes' => array( 'POSITION' => 0, 'NORMAL' => 1, 'TEXCOORD_0' => 2 ), 'indices' => 3, 'material' => 0 ) ) ) ),
			'materials'   => array( array( 'pbrMetallicRoughness' => array( 'baseColorFactor' => $color, 'metallicFactor' => 0, 'roughnessFactor' => 0.9 ) ) ),
			'buffers'     => array( array( 'byteLength' => strlen( $bin ) ) ),
			'bufferViews' => $views,
			'accessors'   => array(
				array( 'bufferView' => 0, 'componentType' => 5126, 'count' => $count, 'type' => 'VEC3', 'min' => $min, 'max' => $max ),
				array( 'bufferView' => 1, 'componentType' => 5126, 'count' => $count, 'type' => 'VEC3' ),
				array( 'bufferView' => 2, 'componentType' => 5126, 'count' => $count, 'type' => 'VEC2' ),
				array( 'bufferView' => 3, 'componentType' => 5125, 'count' => count( $index ), 'type' => 'SCALAR' ),
			),
		);
		$json  = (string) wp_json_encode( $gltf );
		$json .= str_repeat( ' ', ( 4 - strlen( $json ) % 4 ) % 4 );
		$body  = pack( 'V', strlen( $json ) ) . 'JSON' . $json . pack( 'V', strlen( $bin ) ) . "BIN\0" . $bin;
		return 'glTF' . pack( 'V', 2 ) . pack( 'V', 12 + strlen( $body ) ) . $body;
	}
}
