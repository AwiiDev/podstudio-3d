<?php
/**
 * AI end-to-end over HTTP, against a local site whose AI providers are set to the development mock.
 *
 *   php tests/integration/ai-flow.php http://localhost/podstudio product/t-shirt-personnalisable <guest daily quota>
 *
 * Checks: availability endpoint, generation, background removal and ×4 enhancement producing new private
 * uploads, ownership isolation of jobs and results, prompt validation, daily quota, merchant-only routes.
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

$base   = rtrim( $argv[1] ?? 'http://localhost/podstudio', '/' );
$path   = trim( $argv[2] ?? 'product/t-shirt-personnalisable', '/' );
$quota  = (int) ( $argv[3] ?? 5 );
$rest   = $base . '/wp-json/podstudio/v1';
$tmp    = sys_get_temp_dir() . '/podstudio-ai-' . bin2hex( random_bytes( 4 ) );
$failed = 0;
$passed = 0;
@mkdir( $tmp );

function check( string $label, bool $ok, string $detail = '' ): void {
	global $failed, $passed;
	$ok ? $passed++ : $failed++;
	printf( "  [%s] %s%s\n", $ok ? 'PASS' : 'FAIL', $label, $ok || '' === $detail ? '' : ' — ' . $detail );
}

function http( string $method, string $url, string $jar, $json = null, array $form = null ): array {
	$ch      = curl_init( $url );
	$headers = array( 'X-PODStudio-Request: 1' );
	curl_setopt_array( $ch, array( CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_TIMEOUT => 120 ) );
	if ( null !== $json ) {
		$headers[] = 'Content-Type: application/json';
		curl_setopt( $ch, CURLOPT_POSTFIELDS, json_encode( $json ) );
	} elseif ( null !== $form ) {
		curl_setopt( $ch, CURLOPT_POSTFIELDS, $form );
	}
	curl_setopt( $ch, CURLOPT_HTTPHEADER, $headers );
	$body = (string) curl_exec( $ch );
	$code = (int) curl_getinfo( $ch, CURLINFO_RESPONSE_CODE );
	curl_close( $ch );
	return array( 'status' => $code, 'json' => json_decode( $body, true ), 'body' => $body );
}

/** Starts a job and polls it like the studio does. */
function job( string $rest, string $jar, array $params, ?array &$last = null ): ?array {
	$r    = http( 'POST', "$rest/ai/jobs", $jar, $params );
	$last = $r;
	if ( 202 !== $r['status'] ) {
		return null;
	}
	$job = $r['json'];
	for ( $i = 0; $i < 40 && ! in_array( $job['status'], array( 'done', 'failed' ), true ); $i++ ) {
		usleep( 800000 );
		$job = http( 'GET', "$rest/ai/jobs/{$job['id']}", $jar )['json'];
	}
	return $job;
}

$jarA = "$tmp/a.txt";
$jarB = "$tmp/b.txt";
http( 'GET', "$base/$path/", $jarA );
http( 'GET', "$base/$path/", $jarB );

echo "Availability\n";
$status = http( 'GET', "$rest/ai", $jarA )['json'];
check( 'customer operations exposed', array( 'remove_bg', 'upscale', 'generate' ) === $status['ops'], json_encode( $status ) );
check( 'daily quota reported', $quota === $status['quota'], json_encode( $status ) );

echo "Generation\n";
$gen = job( $rest, $jarA, array( 'op' => 'generate', 'prompt' => 'a fox astronaut among stars', 'transparent' => true ), $last );
check( 'image generated', $gen && 'done' === $gen['status'] && ! empty( $gen['asset']['id'] ), json_encode( $gen ?? $last ) );
$img = $gen ? http( 'GET', $gen['asset']['url'], $jarA ) : null;
check( 'result is a private PNG of its owner', $img && 200 === $img['status'] && str_starts_with( $img['body'], "\x89PNG" ) );
check( 'other customer cannot read the result', $gen && 404 === http( 'GET', $gen['asset']['url'], $jarB )['status'] );
check( 'other customer cannot read the job', $gen && 404 === http( 'GET', "$rest/ai/jobs/{$gen['id']}", $jarB )['status'] );
$r = http( 'POST', "$rest/ai/jobs", $jarA, array( 'op' => 'generate', 'prompt' => 'x' ) );
check( 'too-short prompt refused', 400 === $r['status'], (string) $r['status'] );

echo "Image operations\n";
$im = imagecreatetruecolor( 400, 300 );
imagefill( $im, 0, 0, imagecolorallocate( $im, 250, 250, 250 ) );
imagefilledellipse( $im, 200, 150, 200, 200, imagecolorallocate( $im, 220, 30, 90 ) );
imagepng( $im, "$tmp/photo.png" );
$up    = http( 'POST', "$rest/uploads", $jarA, null, array( 'file' => new CURLFile( "$tmp/photo.png", 'image/png', 'photo.png' ) ) )['json'];
$cut   = job( $rest, $jarA, array( 'op' => 'remove_bg', 'file' => $up['id'] ) );
check( 'background removed into a new upload', $cut && 'done' === $cut['status'] && $cut['asset']['id'] !== $up['id'], json_encode( $cut ) );
$cutImg = $cut ? imagecreatefromstring( http( 'GET', $cut['asset']['url'], $jarA )['body'] ) : null;
check( 'corner is now transparent', $cutImg && ( imagecolorat( $cutImg, 2, 2 ) >> 24 ) > 100 );
$big = job( $rest, $jarA, array( 'op' => 'upscale', 'file' => $up['id'] ) );
check( 'enhanced image has more pixels (mock ×2)', $big && 'done' === $big['status'] && $big['asset']['width'] === 800, json_encode( $big ) );
$r = http( 'POST', "$rest/ai/jobs", $jarB, array( 'op' => 'remove_bg', 'file' => $up['id'] ) );
check( 'other customer cannot process someone else\'s image', 404 === $r['status'], (string) $r['status'] );

echo "Quota\n";
$left  = http( 'GET', "$rest/ai", $jarA )['json']['quota'];
check( 'quota decreases with use', $quota - 3 === $left, (string) $left );
for ( $i = 0; $i < $left; $i++ ) {
	job( $rest, $jarA, array( 'op' => 'generate', 'prompt' => "pattern $i" ) );
}
$r = http( 'POST', "$rest/ai/jobs", $jarA, array( 'op' => 'generate', 'prompt' => 'one more please' ) );
check( 'daily quota enforced', 429 === $r['status'] && 'podstudio_ai_quota' === ( $r['json']['code'] ?? '' ), (string) $r['status'] );
check( 'other customer has their own quota', $quota === http( 'GET', "$rest/ai", $jarB )['json']['quota'] );

echo "Merchant routes\n";
$r = http( 'POST', "$rest/admin/ai/jobs", $jarA, array( 'op' => 'model3d', 'product' => 11 ) );
check( 'customers cannot start merchant AI jobs', in_array( $r['status'], array( 401, 403 ), true ), (string) $r['status'] );
$r = http( 'POST', "$rest/ai/jobs", $jarA, array( 'op' => 'model3d' ) );
check( 'merchant operation refused on the customer route', 400 === $r['status'], (string) $r['status'] );

printf( "\n%d passed, %d failed\n", $passed, $failed );
array_map( 'unlink', glob( "$tmp/*" ) );
@rmdir( $tmp );
exit( $failed ? 1 : 0 );
