<?php
/**
 * Unit tests for the WordPress-independent parts of the plugin (document schema, validation, pricing,
 * licence token verification, i18n sync). No PHPUnit needed:
 *
 *   php tests/php/run.php
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

// Minimal stand-ins for the few WordPress functions these classes call.
function __( string $s, string $domain = '' ): string { return $s; } // phpcs:ignore
function sanitize_text_field( string $s ): string { return trim( strip_tags( $s ) ); } // phpcs:ignore
function sanitize_hex_color( string $c ): ?string { return preg_match( '/^#([A-Fa-f0-9]{3}){1,2}$/', $c ) ? $c : null; } // phpcs:ignore
function sanitize_title( string $s ): string { return strtolower( trim( preg_replace( '/[^A-Za-z0-9_-]+/', '-', $s ), '-' ) ); } // phpcs:ignore
function get_option( string $k, $d = false ) { return $d; } // phpcs:ignore
function get_temp_dir(): string { return sys_get_temp_dir() . '/'; } // phpcs:ignore
function trailingslashit( string $s ): string { return rtrim( $s, '/\\' ) . '/'; } // phpcs:ignore
function wp_json_encode_stub( $v ): string { return (string) json_encode( $v ); } // phpcs:ignore
function wp_generate_password( int $n = 12, bool $special = true ): string { return substr( bin2hex( random_bytes( $n ) ), 0, $n ); } // phpcs:ignore

$root = dirname( __DIR__, 2 );
require $root . '/includes/Autoloader.php';
PODStudio\Autoloader::register();

use PODStudio\Designs\DesignDocument;
use PODStudio\License\TokenVerifier;
use PODStudio\Products\Pricing;
use PODStudio\Products\ProductConfig;

$failed = 0;
$passed = 0;
function check( string $label, bool $ok, string $detail = '' ): void {
	global $failed, $passed;
	$ok ? $passed++ : $failed++;
	printf( "  [%s] %s%s\n", $ok ? 'PASS' : 'FAIL', $label, $ok || '' === $detail ? '' : ' — ' . $detail );
}
function throws( callable $fn, string $expected = '' ): bool {
	try {
		$fn();
		return false;
	} catch ( InvalidArgumentException $e ) {
		return '' === $expected || $e->getMessage() === $expected;
	}
}

function obj( array $o ): array {
	return array_merge(
		array( 'id' => 'o' . substr( md5( serialize( $o ) . mt_rand() ), 0, 8 ), 'name' => '', 'opacity' => 1, 'visible' => true, 'locked' => false, 'flipX' => false, 'flipY' => false, 'fill' => '#5e17eb', 'stroke' => '', 'strokeWidth' => 0 ),
		$o
	);
}

$fixtures = json_decode( (string) file_get_contents( $root . '/tests/fixtures/validation-cases.json' ), true );
$zones    = array( 'front' => $fixtures['zone'], 'back' => array_merge( $fixtures['zone'], array( 'id' => 'back', 'fee' => 5 ) ) );
$files    = array( $fixtures['asset']['id'] => $fixtures['asset'] );

echo "Document normalization\n";
$doc = DesignDocument::normalize(
	array(
		'schemaVersion' => 1,
		'zones'         => array(
			'front' => array(
				'objects' => array(
					obj( array( 'type' => 'rect', 'x' => 10, 'y' => 10, 'width' => 5, 'height' => 5, 'rotation' => 0, 'evil' => '<script>', 'onload' => 'x' ) ),
					obj( array( 'type' => 'text', 'x' => 10, 'y' => 10, 'width' => 50, 'height' => 5, 'rotation' => 0, 'text' => "Line1\nLine2\x07\x00", 'fontFamily' => 'Inter', 'fontSize' => 8, 'fontStyle' => 'bold', 'align' => 'center', 'letterSpacing' => 0, 'lineHeight' => 1.2, 'fill' => '#ABCDEF' ) ),
				),
			),
		),
	),
	$zones
);
$rect = $doc['zones']['front']['objects'][0];
$text = $doc['zones']['front']['objects'][1];
check( 'unknown properties are dropped', ! isset( $rect['evil'] ) && ! isset( $rect['onload'] ) );
check( 'newlines kept, control characters stripped', "Line1\nLine2" === $text['text'], json_encode( $text['text'] ) );
check( 'colours lower-cased', '#abcdef' === $text['fill'] );

$base = static fn( array $o ) => array( 'schemaVersion' => 1, 'zones' => array( 'front' => array( 'objects' => array( obj( $o ) ) ) ) );
check( 'unknown object type rejected', throws( fn() => DesignDocument::normalize( $base( array( 'type' => 'iframe', 'x' => 1, 'y' => 1, 'width' => 1, 'height' => 1, 'rotation' => 0 ) ), $zones ), 'Unknown object type.' ) );
check( 'unknown zone rejected', throws( fn() => DesignDocument::normalize( array( 'schemaVersion' => 1, 'zones' => array( 'sleeve_x' => array( 'objects' => array() ) ) ), $zones ), 'Unknown print zone.' ) );
check( 'font outside the bundled list rejected', throws( fn() => DesignDocument::normalize( $base( array( 'type' => 'text', 'x' => 1, 'y' => 1, 'width' => 1, 'height' => 1, 'rotation' => 0, 'text' => 'a', 'fontFamily' => 'Arial' ) ), $zones ), 'Font not allowed.' ) );
check( 'CSS injection in colour rejected', throws( fn() => DesignDocument::normalize( $base( array( 'type' => 'rect', 'x' => 1, 'y' => 1, 'width' => 1, 'height' => 1, 'rotation' => 0, 'fill' => 'red;background:url(x)' ) ), $zones ), 'Invalid colour.' ) );
check( 'non-numeric coordinate rejected', throws( fn() => DesignDocument::normalize( $base( array( 'type' => 'rect', 'x' => 'NaN', 'y' => 1, 'width' => 1, 'height' => 1, 'rotation' => 0 ) ), $zones ), 'Invalid number.' ) );
check( 'image must reference a UUID', throws( fn() => DesignDocument::normalize( $base( array( 'type' => 'image', 'x' => 1, 'y' => 1, 'width' => 1, 'height' => 1, 'rotation' => 0, 'fileId' => '../../wp-config.php' ) ), $zones ), 'Invalid image reference.' ) );
check( 'wrong schema version rejected', throws( fn() => DesignDocument::normalize( array( 'schemaVersion' => 2, 'zones' => array() ), $zones ), 'Unsupported schema version.' ) );
$geo   = array( 'x' => 10, 'y' => 10, 'width' => 20, 'height' => 20, 'rotation' => 0 );
$drawn = DesignDocument::normalize( $base( $geo + array( 'type' => 'drawing', 'points' => array( -0.5, 0, 0.5, 0.5, 1, 2 ), 'stroke' => '#FF0000', 'strokeWidth' => 2, 'groupId' => 'g_1' ) ), $zones )['zones']['front']['objects'][0];
check( 'drawing points clamped to 0..1', array( 0.0, 0.0, 0.5, 0.5, 1.0, 1.0 ) === array_map( 'floatval', $drawn['points'] ), json_encode( $drawn['points'] ) );
check( 'group id kept', 'g_1' === ( $drawn['groupId'] ?? null ) );
check( 'odd drawing point count rejected', throws( fn() => DesignDocument::normalize( $base( $geo + array( 'type' => 'drawing', 'points' => array( 0, 0, 1 ) ) ), $zones ), 'Invalid drawing.' ) );
check( 'oversized drawing rejected', throws( fn() => DesignDocument::normalize( $base( $geo + array( 'type' => 'drawing', 'points' => array_fill( 0, DesignDocument::MAX_DRAWING_POINTS * 2 + 2, 0.5 ) ) ), $zones ), 'Invalid drawing.' ) );
check( 'group id injection rejected', throws( fn() => DesignDocument::normalize( $base( $geo + array( 'type' => 'rect', 'groupId' => '"><img src=x>' ) ), $zones ), 'Invalid group id.' ) );
$emoji = DesignDocument::normalize( $base( $geo + array( 'type' => 'emoji', 'emoji' => 'red-heart', 'emojiStyle' => 'sparkly' ) ), $zones )['zones']['front']['objects'][0];
check( 'emoji kept, unknown style falls back to 3D', 'red-heart' === $emoji['emoji'] && '3d' === $emoji['emojiStyle'] );
check( 'emoji name injection rejected', throws( fn() => DesignDocument::normalize( $base( $geo + array( 'type' => 'emoji', 'emoji' => '../../x' ) ), $zones ), 'Invalid emoji.' ) );
$big   = DesignDocument::normalize( $base( array( 'type' => 'emoji', 'x' => 100, 'y' => 100, 'width' => 120, 'height' => 120, 'rotation' => 0, 'emoji' => 'star', 'emojiStyle' => '3d' ) ), $zones );
$small = DesignDocument::normalize( $base( array( 'type' => 'emoji', 'x' => 100, 'y' => 100, 'width' => 120, 'height' => 120, 'rotation' => 0, 'emoji' => 'star', 'emojiStyle' => 'flat' ) ), $zones );
check( 'large 3D emoji warns about resolution, flat (vector) does not', in_array( 'low_dpi', array_column( DesignDocument::validate( $big, $zones, array(), false )['warnings'], 'code' ), true ) && ! in_array( 'low_dpi', array_column( DesignDocument::validate( $small, $zones, array(), false )['warnings'], 'code' ), true ) );
$arrow = DesignDocument::normalize( $base( $geo + array( 'type' => 'arrow', 'stroke' => '#111111', 'strokeWidth' => 1.5 ) ), $zones )['zones']['front']['objects'][0];
check( 'arrow keeps its stroke', 'arrow' === $arrow['type'] && '#111111' === $arrow['stroke'] && 1.5 === (float) $arrow['strokeWidth'] );

$many = array_map( fn( $i ) => obj( array( 'id' => "o$i", 'type' => 'rect', 'x' => 1, 'y' => 1, 'width' => 1, 'height' => 1, 'rotation' => 0 ) ), range( 1, DesignDocument::MAX_OBJECTS_PER_ZONE + 1 ) );
check( 'object count limit enforced', throws( fn() => DesignDocument::normalize( array( 'schemaVersion' => 1, 'zones' => array( 'front' => array( 'objects' => $many ) ) ), $zones ), 'Too many objects in a zone.' ) );
$dupes = array( obj( array( 'id' => 'same', 'type' => 'rect', 'x' => 1, 'y' => 1, 'width' => 1, 'height' => 1, 'rotation' => 0 ) ), obj( array( 'id' => 'same', 'type' => 'rect', 'x' => 1, 'y' => 1, 'width' => 1, 'height' => 1, 'rotation' => 0 ) ) );
check( 'duplicate object ids rejected', throws( fn() => DesignDocument::normalize( array( 'schemaVersion' => 1, 'zones' => array( 'front' => array( 'objects' => $dupes ) ) ), $zones ), 'Duplicate object id.' ) );
$huge = DesignDocument::normalize( $base( array( 'type' => 'rect', 'x' => 1e12, 'y' => -1e12, 'width' => 1e9, 'height' => 0, 'rotation' => 725, 'opacity' => 9 ) ), $zones )['zones']['front']['objects'][0];
check( 'out-of-range numbers clamped', 10000.0 === $huge['x'] && -10000.0 === $huge['y'] && 0.1 === $huge['height'] && 1.0 === $huge['opacity'] && 5.0 === $huge['rotation'], json_encode( $huge ) );

$fx = DesignDocument::normalize( $base( array( 'type' => 'text', 'x' => 1, 'y' => 1, 'width' => 10, 'height' => 5, 'rotation' => 0, 'text' => 'A', 'fontFamily' => 'Inter', 'curveStyle' => 'spiral', 'curve' => 900, 'effect' => 'explode', 'effectColor' => '#FF00AA', 'effectSize' => 99, 'gradientTo' => '#00FF00', 'gradientAngle' => 720 ) ), $zones )['zones']['front']['objects'][0];
check( 'text effects whitelisted and clamped', 'none' === $fx['curveStyle'] && 100.0 === $fx['curve'] && 'none' === $fx['effect'] && '#ff00aa' === $fx['effectColor'] && 30.0 === $fx['effectSize'] && 360.0 === $fx['gradientAngle'], json_encode( $fx ) );
$ok = DesignDocument::normalize( $base( array( 'type' => 'text', 'x' => 1, 'y' => 1, 'width' => 10, 'height' => 5, 'rotation' => 0, 'text' => 'A', 'fontFamily' => 'Inter', 'curveStyle' => 'circle', 'effect' => 'extrude' ) ), $zones )['zones']['front']['objects'][0];
check( 'valid curve and effect kept', 'circle' === $ok['curveStyle'] && 'extrude' === $ok['effect'] );
check( 'invalid effect colour rejected', throws( fn() => DesignDocument::normalize( $base( array( 'type' => 'text', 'x' => 1, 'y' => 1, 'width' => 10, 'height' => 5, 'rotation' => 0, 'text' => 'A', 'fontFamily' => 'Inter', 'effectColor' => 'url(javascript:x)' ) ), $zones ), 'Invalid colour.' ) );

$icon = DesignDocument::normalize( $base( array( 'type' => 'icon', 'x' => 1, 'y' => 1, 'width' => 10, 'height' => 10, 'rotation' => 0, 'icon' => 'rocket', 'iconStyle' => 'neon', 'fill' => '#FFFFFF', 'strokeWidth' => 50 ) ), $zones )['zones']['front']['objects'][0];
check( 'icon normalized (style whitelist, stroke clamp)', 'rocket' === $icon['icon'] && 'outline' === $icon['iconStyle'] && 4.0 === $icon['strokeWidth'] );
check( 'icon name cannot be a path', throws( fn() => DesignDocument::normalize( $base( array( 'type' => 'icon', 'x' => 1, 'y' => 1, 'width' => 1, 'height' => 1, 'rotation' => 0, 'icon' => '../../etc/passwd' ) ), $zones ), 'Invalid icon.' ) );
$qr = DesignDocument::normalize( $base( array( 'type' => 'qr', 'x' => 1, 'y' => 1, 'width' => 30, 'height' => 30, 'rotation' => 0, 'data' => "https://shop.example\x00/promo", 'fill' => '#000000' ) ), $zones )['zones']['front']['objects'][0];
check( 'QR data kept, control characters stripped', 'https://shop.example/promo' === $qr['data'] && '' === $qr['background'] );
check( 'empty QR code rejected', throws( fn() => DesignDocument::normalize( $base( array( 'type' => 'qr', 'x' => 1, 'y' => 1, 'width' => 30, 'height' => 30, 'rotation' => 0, 'data' => '' ) ), $zones ), 'Empty QR code.' ) );
$fxImg = DesignDocument::normalize( $base( array( 'type' => 'image', 'x' => 1, 'y' => 1, 'width' => 30, 'height' => 30, 'rotation' => 0, 'fileId' => $fixtures['asset']['id'], 'filter' => 'blur', 'mask' => 'heart', 'brightness' => 500 ) ), $zones )['zones']['front']['objects'][0];
check( 'image filter/mask whitelisted', 'none' === $fxImg['filter'] && 'heart' === $fxImg['mask'] && 100.0 === $fxImg['brightness'] );
check( 'bundled fonts allowed, others refused', in_array( 'Bebas Neue', PODStudio\Fonts\Fonts::allowed(), true ) && ! in_array( 'Comic Sans MS', PODStudio\Fonts\Fonts::allowed(), true ) );

echo "Templates\n";
$tplObjects = PODStudio\Templates\Templates::normalize_objects( array( obj( array( 'type' => 'rect', 'x' => 200, 'y' => 300, 'width' => 40, 'height' => 20, 'rotation' => 0 ) ), array( 'type' => 'image', 'fileId' => $fixtures['asset']['id'] ) ) );
check( 'template import drops private images', 1 === count( $tplObjects ) );
$fit = PODStudio\Templates\Templates::fit_to_box( $tplObjects );
check( 'template fitted and centred in the 100 mm box', 50.0 === $fit[0]['x'] && 50.0 === $fit[0]['y'] && 90.0 === $fit[0]['width'], json_encode( $fit[0] ) );
check( 'template objects go through the design whitelist', throws( fn() => PODStudio\Templates\Templates::normalize_objects( array( array( 'type' => 'script', 'id' => 'x' ) ) ) ) );

echo "Validation (shared fixtures with the TypeScript client)\n";
foreach ( $fixtures['cases'] as $case ) {
	$o = obj( $case['object'] + array( 'id' => 'case' ) );
	if ( 'image' === $o['type'] ) {
		$o['fileId'] = $fixtures['asset']['id'];
	}
	$d      = DesignDocument::normalize( array( 'schemaVersion' => 1, 'zones' => array( 'front' => array( 'objects' => array( $o ) ) ) ), $zones );
	$result = DesignDocument::validate( $d, $zones, $files, false );
	$codes  = array_column( array_merge( $result['errors'], $result['warnings'] ), 'code' );
	$ok     = $codes === $case['codes'];
	if ( isset( $case['dpi'] ) ) {
		$dpi = DesignDocument::effective_dpi( $d['zones']['front']['objects'][0], $fixtures['asset']['width'], $fixtures['asset']['height'] );
		$ok  = $ok && $dpi === $case['dpi'];
	}
	check( $case['name'], $ok, json_encode( $codes ) . ( isset( $dpi ) ? " dpi=$dpi" : '' ) );
	unset( $dpi );
}
$empty = DesignDocument::validate( array( 'schemaVersion' => 1, 'zones' => array() ), $zones, $files, false );
check( 'empty design is a blocking error', ! $empty['valid'] && 'empty_design' === $empty['errors'][0]['code'] );
$hidden = DesignDocument::normalize( $base( array( 'type' => 'rect', 'x' => 1, 'y' => 1, 'width' => 1, 'height' => 1, 'rotation' => 0, 'visible' => false ) ), $zones );
check( 'hidden-only design counts as empty', ! DesignDocument::validate( $hidden, $zones, $files, false )['valid'] );
$low = DesignDocument::normalize( $base( $fixtures['cases'][0]['object'] + array( 'fileId' => $fixtures['asset']['id'] ) ), $zones );
check( 'low DPI is a warning by default', DesignDocument::validate( $low, $zones, $files, false )['valid'] );
check( 'low DPI blocks when the merchant enables it', ! DesignDocument::validate( $low, $zones, $files, true )['valid'] );
check( 'missing image is a blocking error', ! DesignDocument::validate( $low, $zones, array(), false )['valid'] );

echo "Pricing by technique (cases shared with the studio)\n";
$pricing_cases = json_decode( (string) file_get_contents( $root . '/tests/fixtures/pricing-cases.json' ), true );
foreach ( $pricing_cases['cases'] as $case ) {
	$tech    = null === $case['technique'] ? null : PODStudio\Pricing\Techniques::sanitize_one( $case['technique'] );
	$objects = array_map( static fn( $o ) => obj( $o + array( 'rotation' => 0 ) ), $case['objects'] );
	$line    = Pricing::zone_line( $pricing_cases['zone'], $objects, $tech, (int) $case['quantity'] );
	$ok      = true;
	foreach ( $case['expected'] as $k => $v ) {
		$got = in_array( $k, array( 'area_cm2', 'colors', 'stitches' ), true ) ? $line['metrics'][ $k ] : $line[ $k ];
		$ok  = $ok && abs( (float) $got - (float) $v ) < 0.0001;
	}
	check( $case['name'], $ok, wp_json_encode_stub( $line ) );
}
$offered = array(
	'dtf' => PODStudio\Pricing\Techniques::sanitize_one( array( 'id' => 'dtf' ) ),
	'emb' => PODStudio\Pricing\Techniques::sanitize_one( array( 'id' => 'emb' ) ),
);
check( 'customer\'s technique used when offered', 'emb' === PODStudio\Pricing\Techniques::resolve( $offered, 'emb', 'dtf' )['id'] );
check( 'unknown technique falls back to the product default', 'dtf' === PODStudio\Pricing\Techniques::resolve( $offered, 'laser', 'dtf' )['id'] );
check( 'no technique offered: none applied', null === PODStudio\Pricing\Techniques::resolve( array(), 'dtf', 'dtf' ) );
check( 'technique id injection rejected', throws( fn() => DesignDocument::normalize( array( 'schemaVersion' => 1, 'zones' => array( 'front' => array( 'objects' => array(), 'technique' => '<b>' ) ) ), $zones ), 'Invalid technique.' ) );
$sane = PODStudio\Pricing\Techniques::sanitize_one( array( 'id' => 'X Y!', 'per_cm2' => -5, 'discounts' => "50 = 15\n10=5\nfoo" ) );
check( 'technique sanitized: id, negative price, discount lines sorted', 'xy' === $sane['id'] && 0.0 === $sane['per_cm2'] && 2 === count( $sane['discounts'] ) && 10.0 === $sane['discounts'][0]['min_qty'] );

echo "Pricing\n";
$config = array( 'base_fee' => 4.0, 'zones' => array_values( $zones ) );
$two    = DesignDocument::normalize(
	array(
		'schemaVersion' => 1,
		'zones'         => array(
			'front' => array( 'objects' => array( obj( array( 'type' => 'rect', 'x' => 1, 'y' => 1, 'width' => 1, 'height' => 1, 'rotation' => 0 ) ) ) ),
			'back'  => array( 'objects' => array( obj( array( 'type' => 'rect', 'x' => 1, 'y' => 1, 'width' => 1, 'height' => 1, 'rotation' => 0 ) ) ) ),
		),
	),
	$zones
);
check( 'base fee + fee of each used zone', 9.0 === Pricing::surcharge( $config, $two )['total'] );
$two['zones']['back']['objects'][0]['visible'] = false;
check( 'zones with only hidden elements are free', 4.0 === Pricing::surcharge( $config, $two )['total'] );
$cfg = ProductConfig::sanitize( array( 'enabled' => true, 'base_fee' => '-5', 'zones' => array( array( 'id' => 'Front Area!<b>', 'width_mm' => 5, 'height_mm' => 99999, 'fee' => 'abc' ), array( 'id' => 'frontareab' ) ) ) );
check( 'product config sanitized (ids, ranges, negative fees, duplicates)', 0.0 === $cfg['base_fee'] && 1 === count( $cfg['zones'] ) && 'frontareab' === $cfg['zones'][0]['id'] && 10.0 === $cfg['zones'][0]['width_mm'] && 2000.0 === $cfg['zones'][0]['height_mm'] && 0.0 === $cfg['zones'][0]['fee'], json_encode( $cfg ) );
check( 'print pixels = mm / 25.4 × DPI', array( 3543, 4724 ) === ProductConfig::print_pixels( $zones['front'] ) );
$area = ProductConfig::sanitize( array( 'zones' => array( array( 'id' => 'front', 'width_mm' => 300, 'height_mm' => 400, 'photo_id' => '-5', 'area' => array( 'x' => 0.9, 'y' => -1, 'w' => 0.5, 'h' => 2 ), 'placement' => 'diagonal' ) ) ) )['zones'][0];
check( 'print frame on the photo kept inside the photo', 0.9 === $area['area']['x'] && 0.0 === $area['area']['y'] && abs( $area['area']['w'] - 0.1 ) < 0.001 && 1.0 === $area['area']['h'] && 0 === $area['photo_id'] && 'none' === $area['placement'], json_encode( $area ) );
foreach ( array_keys( ProductConfig::types() ) as $type ) {
	$preset = ProductConfig::sanitize( array( 'zones' => ProductConfig::preset( $type ) ) )['zones'];
	$sane   = $preset && ! array_filter( $preset, fn( $z ) => $z['area']['x'] + $z['area']['w'] > 1.0001 || $z['area']['y'] + $z['area']['h'] > 1.0001 );
	check( "preset '$type' is valid", $sane );
}
check( 'mug preset wraps around', 'wrap' === ProductConfig::preset( 'mug' )[0]['placement'] );
$assets = array( 'model_id' => 7, 'spin_ids' => array( 1, 2, 3 ) );
check( 'view source defaults to auto, unknown value rejected', 'auto' === ProductConfig::sanitize( array() )['view_source'] && 'auto' === ProductConfig::sanitize( array( 'view_source' => 'hologram' ) )['view_source'] );
check( 'auto view source keeps model and 360° sequence', array( 'model_id' => 7, 'spin_ids' => array( 1, 2, 3 ) ) === ProductConfig::view_assets( ProductConfig::sanitize( $assets ) ) );
check( 'photos view source hides model and sequence', array( 'model_id' => 0, 'spin_ids' => array() ) === ProductConfig::view_assets( ProductConfig::sanitize( $assets + array( 'view_source' => 'photos' ) ) ) );
check( 'sequence view source hides the model', array( 'model_id' => 0, 'spin_ids' => array( 1, 2, 3 ) ) === ProductConfig::view_assets( ProductConfig::sanitize( $assets + array( 'view_source' => 'spin' ) ) ) );
check( 'model view source hides the sequence', array( 'model_id' => 7, 'spin_ids' => array() ) === ProductConfig::view_assets( ProductConfig::sanitize( $assets + array( 'view_source' => 'model' ) ) ) );

echo "Mockup sheet split\n";
// Synthetic sheet: "fake transparency" checkerboard, a drop shadow, and two light garments. The second one
// has a shaded patch exactly the light square's grey, touching the background (like an armpit fold).
$sheet = imagecreatetruecolor( 1200, 600 );
$light = imagecolorallocate( $sheet, 124, 125, 127 );
$dark  = imagecolorallocate( $sheet, 87, 88, 90 );
for ( $y = 0; $y < 600; $y += 30 ) {
	for ( $x = 0; $x < 1200; $x += 30 ) {
		imagefilledrectangle( $sheet, $x, $y, $x + 29, $y + 29, ( ( $x + $y ) / 30 ) % 2 ? $dark : $light );
	}
}
imagefilledellipse( $sheet, 300, 560, 300, 40, imagecolorallocate( $sheet, 70, 70, 72 ) ); // shadow
imagefilledrectangle( $sheet, 180, 80, 420, 500, imagecolorallocate( $sheet, 238, 238, 238 ) );
imagefilledrectangle( $sheet, 700, 100, 1000, 520, imagecolorallocate( $sheet, 230, 230, 232 ) );
imagefilledrectangle( $sheet, 700, 250, 760, 330, $light ); // fold the colour of the background, on the edge
$sheet_file = sys_get_temp_dir() . '/podstudio-sheet-test.png';
imagepng( $sheet, $sheet_file );
$views = PODStudio\Products\ViewSheet::split( $sheet_file );
check( 'two views found, left to right', 2 === count( $views ) && $views[0]['center'] < $views[1]['center'], (string) count( $views ) );
if ( 2 === count( $views ) ) {
	$v    = imagecreatefrompng( $views[1]['path'] );
	$fold = ( imagecolorat( $v, (int) ( $views[1]['width'] * 0.08 ), (int) ( $views[1]['height'] * 0.4 ) ) >> 24 ) & 0x7F;
	check( 'fold the colour of the background is kept inside the product', $fold < 20, "alpha=$fold" );
	$corner = ( imagecolorat( $v, 1, 1 ) >> 24 ) & 0x7F;
	check( 'background around the product is transparent', $corner > 100, "alpha=$corner" );
	check( 'shadow not taken as a view', abs( $views[0]['aspect'] - 240 / 420 ) < 0.08, (string) $views[0]['aspect'] );
	$mirror = imagecreatefrompng( PODStudio\Products\ViewSheet::mirror( $views[1]['path'] ) );
	check( 'mirror flips the view horizontally', imagecolorat( $mirror, imagesx( $mirror ) - 1 - (int) ( $views[1]['width'] * 0.08 ), (int) ( $views[1]['height'] * 0.4 ) ) === imagecolorat( $v, (int) ( $views[1]['width'] * 0.08 ), (int) ( $views[1]['height'] * 0.4 ) ) );
	array_map( static fn( $x ) => @unlink( $x['path'] ), $views );
}
@unlink( $sheet_file );

echo "Licence token verifier\n";
$pair     = sodium_crypto_sign_keypair();
$verifier = new TokenVerifier( array( 'k1' => base64_encode( sodium_crypto_sign_publickey( $pair ) ) ) );
$sign     = static function ( array $p ) use ( $pair ): string {
	$body = TokenVerifier::b64url_encode( (string) json_encode( $p ) );
	return $body . '.' . TokenVerifier::b64url_encode( sodium_crypto_sign_detached( TokenVerifier::SIGNING_PREFIX . $body, sodium_crypto_sign_secretkey( $pair ) ) );
};
$now   = time();
$good  = array( 'v' => 1, 'alg' => 'Ed25519', 'kid' => 'k1', 'aud' => 'podstudio-3d', 'lic' => 'L1', 'iid' => 'install-1', 'ent' => array( 'studio' ), 'iat' => $now, 'exp' => $now + 3600 );
check( 'valid token accepted', 'L1' === $verifier->verify( $sign( $good ), 'install-1', $now )['lic'] );
foreach ( array(
	'wrong audience'          => array( array( 'aud' => 'other-plugin' ) + $good, 'wrong_audience' ),
	'issued in the future'    => array( array( 'iat' => $now + 3600, 'exp' => $now + 7200 ) + $good, 'not_yet_valid' ),
	'missing entitlements'    => array( array_diff_key( $good, array( 'ent' => 1 ) ), 'missing_ent' ),
	'exp before iat'          => array( array( 'exp' => $now - 10 ) + $good, 'malformed' ),
	'HS256 algorithm confusion' => array( array( 'alg' => 'HS256' ) + $good, 'unsupported_algorithm' ),
) as $label => [ $payload, $code ] ) {
	check( "$label rejected", throws( fn() => $verifier->verify( $sign( $payload ), 'install-1', $now ), $code ) );
}
check( 'public key cannot be used as an HMAC secret', throws( fn() => $verifier->verify( TokenVerifier::b64url_encode( (string) json_encode( $good ) ) . '.' . TokenVerifier::b64url_encode( hash_hmac( 'sha256', 'x', sodium_crypto_sign_publickey( $pair ), true ) ), 'install-1', $now ) ) );
check( 'no keys → nothing verifies', ! ( new TokenVerifier( array() ) )->has_keys() );

echo "i18n\n";
preg_match_all( "/^\s+(\w+):\s+'/m", (string) file_get_contents( $root . '/studio/src/i18n.ts' ), $m );
$php_keys = array_keys( PODStudio\Frontend\StudioStrings::all() );
check( 'StudioStrings.php is in sync with studio/src/i18n.ts', $m[1] === $php_keys, 'run: node studio/scripts/gen-strings.mjs' );

printf( "\n%d passed, %d failed\n", $passed, $failed );
exit( $failed ? 1 : 0 );
