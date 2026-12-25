<?php
/**
 * End-to-end HTTP test against a running WordPress site with the demo product.
 *
 *   php tests/integration/rest-flow.php http://localhost/podstudio product/t-shirt-personnalisable
 *
 * Covers the customer flow (design → upload → save → print files → cart → checkout) and negative
 * scenarios that try to break the protections: cross-customer access, CSRF header, stale revisions,
 * malicious uploads, wrong render sizes, foreign variations and price tampering.
 * Requires the Cash on Delivery gateway to be enabled for the checkout step.
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

$base    = rtrim( $argv[1] ?? 'http://localhost/podstudio', '/' );
$path    = trim( $argv[2] ?? 'product/t-shirt-personnalisable', '/' );
$tmp     = sys_get_temp_dir() . '/podstudio-it-' . bin2hex( random_bytes( 4 ) );
$failed  = 0;
$passed  = 0;
@mkdir( $tmp );

function check( string $label, bool $ok, string $detail = '' ): void {
	global $failed, $passed;
	$ok ? $passed++ : $failed++;
	printf( "  [%s] %s%s\n", $ok ? 'PASS' : 'FAIL', $label, $ok || '' === $detail ? '' : ' — ' . $detail );
}

/**
 * @return array{status:int, headers:array<string,string>, body:string, json:mixed}
 */
function http( string $method, string $url, array $opts = array() ): array {
	$ch      = curl_init( $url );
	$headers = $opts['headers'] ?? array();
	curl_setopt_array(
		$ch,
		array(
			CURLOPT_CUSTOMREQUEST  => $method,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HEADER         => true,
			CURLOPT_TIMEOUT        => 120,
			CURLOPT_COOKIEFILE     => $opts['jar'] ?? '',
			CURLOPT_COOKIEJAR      => $opts['jar'] ?? '',
		)
	);
	if ( isset( $opts['json'] ) ) {
		$headers[] = 'Content-Type: application/json';
		curl_setopt( $ch, CURLOPT_POSTFIELDS, json_encode( $opts['json'] ) );
	} elseif ( isset( $opts['form'] ) ) {
		curl_setopt( $ch, CURLOPT_POSTFIELDS, $opts['form'] );
	}
	curl_setopt( $ch, CURLOPT_HTTPHEADER, $headers );
	$raw  = (string) curl_exec( $ch );
	$size = curl_getinfo( $ch, CURLINFO_HEADER_SIZE );
	$code = (int) curl_getinfo( $ch, CURLINFO_RESPONSE_CODE );
	curl_close( $ch );
	$head = array();
	foreach ( explode( "\r\n", substr( $raw, 0, $size ) ) as $line ) {
		if ( str_contains( $line, ':' ) ) {
			[ $k, $v ]                    = explode( ':', $line, 2 );
			$head[ strtolower( trim( $k ) ) ] = trim( $v );
		}
	}
	$body = substr( $raw, $size );
	return array( 'status' => $code, 'headers' => $head, 'body' => $body, 'json' => json_decode( $body, true ) );
}

function png( string $file, int $w, int $h, bool $alpha = true ): string {
	$im = imagecreatetruecolor( $w, $h );
	imagesavealpha( $im, $alpha );
	imagefill( $im, 0, 0, imagecolorallocatealpha( $im, 0, 0, 0, $alpha ? 127 : 0 ) );
	imagefilledellipse( $im, intdiv( $w, 2 ), intdiv( $h, 2 ), intdiv( $w, 2 ), intdiv( $h, 2 ), imagecolorallocate( $im, 94, 23, 235 ) );
	imagepng( $im, $file, 9 );
	imagedestroy( $im );
	return $file;
}

$rest    = $base . '/wp-json/podstudio/v1';
$jarA    = $tmp . '/a.txt';
$jarB    = $tmp . '/b.txt';
$mutate  = array( 'X-PODStudio-Request: 1' );

echo "Product page\n";
$page = http( 'GET', "$base/$path/", array( 'jar' => $jarA ) );
preg_match( '#<script type="application/json" id="podstudio-boot">(.*?)</script>#s', $page['body'], $m );
$boot = isset( $m[1] ) ? json_decode( $m[1], true ) : null;
check( 'boot data present', is_array( $boot ) );
if ( ! $boot ) {
	exit( 1 );
}
check( 'no REST nonce leaked to guests (cacheable page)', '' === $boot['nonce'] );
$product_id = (int) $boot['product']['id'];
$variation  = $boot['product']['variations'][0];
$zones      = array_column( $boot['config']['zones'], null, 'id' );

echo "Design creation\n";
$r = http( 'POST', "$rest/designs", array( 'jar' => $jarA, 'json' => array( 'product_id' => $product_id ) ) );
check( 'CSRF: mutation without X-PODStudio-Request is refused', 403 === $r['status'], (string) $r['status'] );
$r = http( 'POST', "$rest/designs", array( 'jar' => $jarA, 'headers' => $mutate, 'json' => array( 'product_id' => 999999 ) ) );
check( 'unknown product refused', 404 === $r['status'], (string) $r['status'] );
$r = http( 'POST', "$rest/designs", array( 'jar' => $jarA, 'headers' => $mutate, 'json' => array( 'product_id' => $product_id, 'variation_id' => $variation['id'] ) ) );
check( 'guest can create a draft', 201 === $r['status'], $r['body'] );
$design = $r['json'];
$cookie = file_get_contents( $jarA );
check( 'owner cookie is HttpOnly', (bool) preg_match( '/#HttpOnly_\S+\s.*podstudio_owner/', $cookie ) );

echo "Uploads\n";
$img = png( "$tmp/photo.png", 2400, 2400 );
$r   = http( 'POST', "$rest/uploads", array( 'jar' => $jarA, 'headers' => $mutate, 'form' => array( 'file' => new CURLFile( $img, 'image/png', 'photo.png' ) ) ) );
check( 'PNG upload accepted', 201 === $r['status'], $r['body'] );
$asset = $r['json'];

file_put_contents( "$tmp/evil.png", "<?php echo 'pwned'; ?>" );
$r = http( 'POST', "$rest/uploads", array( 'jar' => $jarA, 'headers' => $mutate, 'form' => array( 'file' => new CURLFile( "$tmp/evil.png", 'image/png', 'evil.png' ) ) ) );
check( 'PHP disguised as PNG refused', 400 === $r['status'], (string) $r['status'] );

file_put_contents( "$tmp/x.svg", '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(1)</script></svg>' );
$r = http( 'POST', "$rest/uploads", array( 'jar' => $jarA, 'headers' => $mutate, 'form' => array( 'file' => new CURLFile( "$tmp/x.svg", 'image/svg+xml', 'x.svg' ) ) ) );
check( 'SVG with active content refused', 400 === $r['status'], (string) $r['status'] );

$polyglot = $tmp . '/poly.png';
png( $polyglot, 64, 64 );
file_put_contents( $polyglot, "\n<?php system(\$_GET['c']); ?>", FILE_APPEND );
$r = http( 'POST', "$rest/uploads", array( 'jar' => $jarA, 'headers' => $mutate, 'form' => array( 'file' => new CURLFile( $polyglot, 'image/png', 'poly.php.png' ) ) ) );
$clean = 201 === $r['status'] ? http( 'GET', $r['json']['url'], array( 'jar' => $jarA ) ) : null;
check( 'PNG+PHP polyglot is re-encoded (payload stripped)', $clean && ! str_contains( $clean['body'], '<?php' ), $r['body'] );

echo "Saving\n";
$doc = array(
	'schemaVersion' => 1,
	'zones'         => array(
		'front' => array(
			'objects' => array(
				array( 'id' => 'img1', 'type' => 'image', 'name' => 'Logo', 'x' => 150, 'y' => 150, 'width' => 200, 'height' => 200, 'rotation' => 0, 'opacity' => 1, 'visible' => true, 'locked' => false, 'flipX' => false, 'flipY' => false, 'fileId' => $asset['id'], 'crop' => null ),
				array( 'id' => 'txt1', 'type' => 'text', 'name' => '', 'x' => 150, 'y' => 320, 'width' => 220, 'height' => 30, 'rotation' => 0, 'opacity' => 1, 'visible' => true, 'locked' => false, 'flipX' => false, 'flipY' => false, 'text' => '<img src=x onerror=alert(1)> Hello', 'fontFamily' => 'Oswald', 'fontSize' => 24, 'fontStyle' => 'bold', 'align' => 'center', 'letterSpacing' => 0, 'lineHeight' => 1.2, 'fill' => '#111111', 'stroke' => '', 'strokeWidth' => 0 ),
			),
		),
	),
);
$r = http( 'PUT', "$rest/designs/{$design['id']}", array( 'jar' => $jarA, 'headers' => $mutate, 'json' => array( 'revision' => 0, 'variation_id' => $variation['id'], 'document' => $doc ) ) );
check( 'save with correct revision', 200 === $r['status'] && 1 === $r['json']['revision'], $r['body'] );
// The design's box: image [50,250]×[50,250] and text [40,260]×[305,335] → 220 × 285 mm = 627 cm².
$techs     = array_column( $boot['config']['techniques'] ?? array(), null, 'id' );
$default   = $techs[ $boot['config']['defaultTechnique'] ?? '' ] ?? ( $techs ? reset( $techs ) : null );
$surcharge = $boot['config']['baseFee'] + $zones['front']['fee'] + ( $default ? max( $default['min'], $default['flat'] + 627 * $default['per_cm2'] ) : 0 );
check( 'server computes surcharge (base fee, area fee, default technique by size)', abs( $r['json']['pricing']['total'] - $surcharge ) < 0.001, json_encode( $r['json']['pricing'] ?? null ) . ' expected ' . $surcharge );
check( '2400 px image at 200 mm passes the 150 DPI check', 200 === $r['status'] && empty( $r['json']['validation']['warnings'] ), json_encode( $r['json']['validation'] ?? null ) );

$r = http( 'PUT', "$rest/designs/{$design['id']}", array( 'jar' => $jarA, 'headers' => $mutate, 'json' => array( 'revision' => 0, 'variation_id' => $variation['id'], 'document' => $doc ) ) );
check( 'stale revision gives 409 conflict', 409 === $r['status'] && 'podstudio_conflict' === ( $r['json']['code'] ?? '' ), (string) $r['status'] );

$bad                                         = $doc;
$bad['zones']['front']['objects'][1]['fontFamily'] = 'Comic Sans MS';
$r = http( 'PUT', "$rest/designs/{$design['id']}", array( 'jar' => $jarA, 'headers' => $mutate, 'json' => array( 'revision' => 1, 'variation_id' => $variation['id'], 'document' => $bad ) ) );
check( 'unlicensed font refused', 400 === $r['status'], (string) $r['status'] );

$bad                          = $doc;
$bad['zones']['not_a_zone'] = array( 'objects' => array() );
$r = http( 'PUT', "$rest/designs/{$design['id']}", array( 'jar' => $jarA, 'headers' => $mutate, 'json' => array( 'revision' => 1, 'variation_id' => $variation['id'], 'document' => $bad ) ) );
check( 'unknown print zone refused', 400 === $r['status'], (string) $r['status'] );

if ( isset( $techs['embroidery'] ) ) {
	echo "Decoration techniques\n";
	$t    = http( 'POST', "$rest/designs", array( 'jar' => $jarA, 'headers' => $mutate, 'json' => array( 'product_id' => $product_id ) ) )['json'];
	$tdoc = $doc;
	$tdoc['zones']['front']['technique'] = 'embroidery';
	$r     = http( 'PUT', "$rest/designs/{$t['id']}", array( 'jar' => $jarA, 'headers' => $mutate, 'json' => array( 'revision' => 0, 'document' => $tdoc ) ) );
	$codes = array_column( $r['json']['validation']['errors'] ?? array(), 'code' );
	check( 'photo in embroidery is a blocking issue', 200 === $r['status'] && in_array( 'technique_photos', $codes, true ), json_encode( $codes ) );
	check( 'customer\'s technique priced by the server (stitches)', 'embroidery' === ( $r['json']['pricing']['lines']['front']['technique'] ?? '' ) && $r['json']['pricing']['lines']['front']['metrics']['stitches'] > 0, json_encode( $r['json']['pricing']['lines'] ?? null ) );
	$tdoc['zones']['front']['technique'] = 'gold-leaf';
	$r = http( 'PUT', "$rest/designs/{$t['id']}", array( 'jar' => $jarA, 'headers' => $mutate, 'json' => array( 'revision' => 1, 'document' => $tdoc ) ) );
	check( 'technique not offered for the product falls back to the default', ( $default['id'] ?? '' ) === ( $r['json']['pricing']['lines']['front']['technique'] ?? '' ), json_encode( $r['json']['pricing']['lines'] ?? null ) );
}

echo "Isolation between customers\n";
http( 'GET', "$base/$path/", array( 'jar' => $jarB ) );
$r = http( 'GET', "$rest/designs/{$design['id']}", array( 'jar' => $jarB ) );
check( 'other guest cannot read the design', 404 === $r['status'], (string) $r['status'] );
$r = http( 'PUT', "$rest/designs/{$design['id']}", array( 'jar' => $jarB, 'headers' => $mutate, 'json' => array( 'revision' => 1, 'document' => $doc ) ) );
check( 'other guest cannot overwrite the design', 404 === $r['status'], (string) $r['status'] );
$r = http( 'GET', $asset['url'], array( 'jar' => $jarB ) );
check( 'other guest cannot download the upload', 404 === $r['status'], (string) $r['status'] );
$r = http( 'POST', "$rest/designs", array( 'jar' => $jarB, 'headers' => $mutate, 'json' => array( 'product_id' => $product_id ) ) );
$other = $r['json'];
$steal = $doc;
$r     = http( 'PUT', "$rest/designs/{$other['id']}", array( 'jar' => $jarB, 'headers' => $mutate, 'json' => array( 'revision' => 0, 'document' => $steal ) ) );
check( 'other guest cannot reference someone else\'s image in their design', 400 === $r['status'], (string) $r['status'] );
$priv = http( 'GET', "$base/wp-content/uploads/podstudio-private/" );
check( 'private storage folder not listable', in_array( $priv['status'], array( 403, 404 ), true ), (string) $priv['status'] );

echo "Print files\n";
[ $pw, $ph ] = array( (int) round( $zones['front']['width_mm'] / 25.4 * $zones['front']['print_dpi'] ), (int) round( $zones['front']['height_mm'] / 25.4 * $zones['front']['print_dpi'] ) );
$wrong       = png( "$tmp/wrong.png", 500, 500 );
$r           = http( 'POST', "$rest/designs/{$design['id']}/renders", array( 'jar' => $jarA, 'headers' => $mutate, 'form' => array( 'revision' => 1, 'kind' => 'print', 'zone' => 'front', 'file' => new CURLFile( $wrong, 'image/png', 'p.png' ) ) ) );
check( 'print file with wrong aspect ratio refused', 400 === $r['status'], (string) $r['status'] );

$r = http( 'POST', "$rest/designs/{$design['id']}/cart", array( 'jar' => $jarA, 'headers' => $mutate, 'json' => array( 'revision' => 1, 'variation_id' => $variation['id'], 'quantity' => 1, 'attributes' => $variation['attributes'] ) ) );
check( 'cart refused while print files are missing', 409 === $r['status'] && 'podstudio_missing_print' === ( $r['json']['code'] ?? '' ), $r['body'] );

$print = png( "$tmp/front.png", $pw, $ph );
$r     = http( 'POST', "$rest/designs/{$design['id']}/renders", array( 'jar' => $jarA, 'headers' => $mutate, 'form' => array( 'revision' => 1, 'kind' => 'print', 'zone' => 'front', 'file' => new CURLFile( $print, 'image/png', 'front.png' ) ) ) );
check( "print file {$pw}×{$ph} accepted", 201 === $r['status'], $r['body'] );
$prev = png( "$tmp/preview.png", 768, 768, false );
$r    = http( 'POST', "$rest/designs/{$design['id']}/renders", array( 'jar' => $jarA, 'headers' => $mutate, 'form' => array( 'revision' => 1, 'kind' => 'preview', 'zone' => '', 'file' => new CURLFile( $prev, 'image/png', 'preview.png' ) ) ) );
check( 'preview accepted', 201 === $r['status'], $r['body'] );

echo "Cart\n";
$foreign = 1;
$r       = http( 'POST', "$rest/designs/{$design['id']}/cart", array( 'jar' => $jarA, 'headers' => $mutate, 'json' => array( 'revision' => 1, 'variation_id' => $foreign, 'quantity' => 1 ) ) );
check( 'variation of another product refused', 400 === $r['status'], (string) $r['status'] );
$r = http( 'POST', "$rest/designs/{$design['id']}/cart", array( 'jar' => $jarA, 'headers' => $mutate, 'json' => array( 'revision' => 1, 'variation_id' => $variation['id'], 'quantity' => 2, 'attributes' => $variation['attributes'], 'price' => 0.01, 'total' => 0.01 ) ) );
check( 'design added to cart', 200 === $r['status'] && ! empty( $r['json']['cartUrl'] ), $r['body'] );
$snapshot = $r['json']['designId'] ?? '';
$r        = http( 'PUT', "$rest/designs/$snapshot", array( 'jar' => $jarA, 'headers' => $mutate, 'json' => array( 'revision' => 1, 'document' => $doc ) ) );
check( 'cart snapshot is immutable', 409 === $r['status'], (string) $r['status'] );

$cart     = http( 'GET', "$base/wp-json/wc/store/v1/cart", array( 'jar' => $jarA ) );
$item     = $cart['json']['items'][0] ?? null;
$expected = ( $variation['price'] + $surcharge ) * 2; // No quantity discount at 2 units in the default catalogue.
$minor    = 10 ** (int) ( $cart['json']['totals']['currency_minor_unit'] ?? 2 );
check( 'server-side price = (variation + surcharge) × qty, tampered price ignored', $item && abs( $item['totals']['line_subtotal'] / $minor - $expected ) < 0.01, json_encode( $item['totals'] ?? null ) );

echo "Checkout (Store API, block checkout)\n";
$nonce = $cart['headers']['nonce'] ?? '';
$addr  = array( 'first_name' => 'Test', 'last_name' => 'Client', 'address_1' => '1 rue de Test', 'city' => 'Paris', 'postcode' => '75001', 'country' => 'FR', 'email' => 'client@example.test', 'phone' => '0100000000' );
$r     = http( 'POST', "$base/wp-json/wc/store/v1/checkout", array( 'jar' => $jarA, 'headers' => array( "Nonce: $nonce" ), 'json' => array( 'billing_address' => $addr, 'shipping_address' => $addr, 'payment_method' => 'cod' ) ) );
check( 'order placed', 200 === $r['status'] && ! empty( $r['json']['order_id'] ), substr( $r['body'], 0, 300 ) );
echo 'ORDER_ID=' . ( $r['json']['order_id'] ?? 0 ) . "\n";
echo 'SNAPSHOT=' . $snapshot . "\n";

printf( "\n%d passed, %d failed\n", $passed, $failed );
array_map( 'unlink', glob( "$tmp/*" ) );
@rmdir( $tmp );
exit( $failed ? 1 : 0 );
