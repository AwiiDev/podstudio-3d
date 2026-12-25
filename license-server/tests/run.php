<?php
/**
 * Licence service test suite. Starts the service with PHP's built-in server on a throw-away database
 * and key, then attacks it over HTTP. Verifies tokens with the PLUGIN's TokenVerifier, so the two
 * sides are tested against each other.
 *
 *   php tests/run.php
 */

declare(strict_types=1);

const PORT = 8099;
$root = dirname(__DIR__);
$work = sys_get_temp_dir() . '/podstudio-ls-' . bin2hex(random_bytes(4));
mkdir("$work/keys", 0700, true);
mkdir("$work/releases", 0700, true);

$env = [
    'PODSTUDIO_LS_DSN' => "sqlite:$work/test.sqlite",
    'PODSTUDIO_LS_KEY_DIR' => "$work/keys",
    'PODSTUDIO_LS_KEY_ID' => 'test',
    'PODSTUDIO_LS_PEPPER' => bin2hex(random_bytes(24)),
    'PODSTUDIO_LS_RELEASE_DIR' => "$work/releases",
    'PODSTUDIO_LS_PUBLIC_URL' => 'http://127.0.0.1:' . PORT,
    'PODSTUDIO_LS_RATE_LIMIT' => '1000',
];
foreach ($env as $k => $v) {
    putenv("$k=$v");
}

// Plugin verifier (pure PHP class; ABSPATH guard satisfied).
define('ABSPATH', __DIR__);
require $root . '/../podstudio-3d/includes/License/TokenVerifier.php';
use PODStudio\License\TokenVerifier;

$failed = 0;
$passed = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $failed, $passed;
    $ok ? $passed++ : $failed++;
    printf("  [%s] %s%s\n", $ok ? 'PASS' : 'FAIL', $label, $ok || $detail === '' ? '' : " — $detail");
}

function run(string $cmd): string
{
    return (string) shell_exec($cmd . ' 2>&1');
}

function call(string $endpoint, array $body): array
{
    $ch = curl_init('http://127.0.0.1:' . PORT . '/v1/' . $endpoint);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body), CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json']]);
    $res = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return ['status' => $status, 'json' => json_decode($res, true) ?? []];
}

function uuid(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

function site(string $url): array
{
    return ['site_url' => $url, 'site_hash' => hash('sha256', $url), 'plugin_version' => '0.1.0'];
}

// ---- setup
$keygen = run(PHP_BINARY . " $root/bin/keygen.php test");
preg_match('/Public key \(test\): (\S+)/', $keygen, $m);
$verifier = new TokenVerifier(['test' => $m[1] ?? '']);
$other = sodium_crypto_sign_keypair();

$created = run(PHP_BINARY . " $root/bin/admin.php create --note=test");
preg_match('/Key: (\S+)/', $created, $m);
$key = $m[1] ?? '';

$server = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . PORT, '-t', "$root/public"], [['pipe', 'r'], ['file', "$work/server.log", 'a'], ['file', "$work/server.log", 'a']], $pipes, null, array_merge(getenv(), $env));
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', PORT); $i++) {
    usleep(100000);
}

try {
    echo "Activation\n";
    $a = uuid();
    $siteA = site('https://shop-a.example');
    $r = call('activate', ['license_key' => $key, 'install_id' => $a] + $siteA);
    check('valid key activates', $r['status'] === 200 && !empty($r['json']['token']), json_encode($r));
    $tokenA = $r['json']['token'] ?? '';
    $secretA = $r['json']['install_secret'] ?? '';
    $payload = $verifier->verify($tokenA, $a, time());
    check('token verifies with the plugin key and carries entitlements', in_array('studio', $payload['ent'], true));

    try {
        $verifier->verify($tokenA, uuid(), time());
        check('token reused on another installation is rejected', false);
    } catch (InvalidArgumentException $e) {
        check('token reused on another installation is rejected', $e->getMessage() === 'wrong_installation');
    }

    $r = call('activate', ['license_key' => 'WRONG-KEY-0000', 'install_id' => uuid()] + site('https://x.example'));
    check('invalid key refused', $r['status'] === 403 && $r['json']['code'] === 'invalid_key');

    $b = uuid();
    $siteB = site('https://shop-b.example');
    $r = call('activate', ['license_key' => $key, 'install_id' => $b] + $siteB);
    check('second site refused (one licence = one site)', $r['status'] === 409 && $r['json']['code'] === 'activation_limit', json_encode($r['json']));

    $r = call('activate', ['license_key' => $key, 'install_id' => $a] + site('https://clone.example'));
    check('same install id from a different address refused', $r['status'] === 409 && $r['json']['code'] === 'reactivation_required');

    echo "Concurrent activation race\n";
    $created = run(PHP_BINARY . " $root/bin/admin.php create");
    preg_match('/Key: (\S+)/', $created, $m);
    $raceKey = $m[1];
    // 12 separate PHP processes hit the same database at the same instant (the built-in HTTP server
    // would serialize requests and prove nothing).
    $start = microtime(true) + 1.5;
    $procs = [];
    for ($i = 0; $i < 12; $i++) {
        $procs[] = proc_open([PHP_BINARY, __DIR__ . '/race-worker.php', $raceKey, (string) $start], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp, null, array_merge(getenv(), $env));
        $pipesList[] = $pp;
    }
    $outcomes = [];
    foreach ($procs as $i => $p) {
        $outcomes[] = trim(stream_get_contents($pipesList[$i][1]) . stream_get_contents($pipesList[$i][2]));
        proc_close($p);
    }
    $ok = count(array_filter($outcomes, static fn ($o) => $o === 'OK'));
    $limit = count(array_filter($outcomes, static fn ($o) => $o === 'activation_limit'));
    check('12 concurrent processes activate one licence → exactly 1 succeeds, 11 hit the limit', $ok === 1 && $limit === 11, implode(',', $outcomes));

    echo "Refresh\n";
    $r = call('refresh', ['install_id' => $a, 'install_secret' => $secretA] + $siteA);
    check('refresh with secret renews the token', $r['status'] === 200 && $verifier->verify($r['json']['token'], $a, time())['exp'] > time());
    $r = call('refresh', ['install_id' => $a, 'install_secret' => str_repeat('x', 43)] + $siteA);
    check('refresh with wrong secret refused', $r['status'] === 403 && $r['json']['code'] === 'unknown_installation');
    $r = call('refresh', ['install_id' => $a, 'install_secret' => $secretA] + site('https://cloned-staging.example'));
    check('refresh from a cloned site (same id+secret, other address) refused', $r['status'] === 409 && $r['json']['code'] === 'reactivation_required');

    echo "Forged and malformed tokens\n";
    [$body, $sig] = explode('.', $tokenA);
    $p = json_decode(TokenVerifier::b64url_decode($body), true);
    $p['ent'][] = 'enterprise';
    $forged = TokenVerifier::b64url_encode(json_encode($p)) . '.' . $sig;
    foreach ([
        'modified payload' => [$forged, 'bad_signature'],
        'signed with another key' => [TokenVerifier::b64url_encode(json_encode($p)) . '.' . TokenVerifier::b64url_encode(sodium_crypto_sign_detached(TokenVerifier::SIGNING_PREFIX . TokenVerifier::b64url_encode(json_encode($p)), sodium_crypto_sign_secretkey($other))), 'bad_signature'],
        'alg "none"' => [TokenVerifier::b64url_encode(json_encode(['alg' => 'none'] + $p)) . '.' . $sig, 'unsupported_algorithm'],
        'garbage' => ['abc', 'malformed'],
        'unknown kid' => [TokenVerifier::b64url_encode(json_encode(['kid' => 'nope'] + $p)) . '.' . $sig, 'unknown_key'],
    ] as $label => [$token, $expected]) {
        try {
            $verifier->verify($token, $a, time());
            check("$label rejected", false, 'accepted!');
        } catch (InvalidArgumentException $e) {
            check("$label rejected ($expected)", $e->getMessage() === $expected, $e->getMessage());
        }
    }
    $expiredPayload = $verifier->verify($tokenA, $a, time());
    check('token carries a short expiry (≤ 14 days)', $expiredPayload['exp'] - $expiredPayload['iat'] <= 14 * 86400);

    echo "Transfer and revocation\n";
    $r = call('deactivate', ['install_id' => $a, 'install_secret' => $secretA] + $siteA);
    check('deactivate releases the slot', $r['status'] === 200);
    $r = call('refresh', ['install_id' => $a, 'install_secret' => $secretA] + $siteA);
    check('released installation can no longer refresh', $r['status'] === 403);
    $r = call('activate', ['license_key' => $key, 'install_id' => $b] + $siteB);
    check('licence can now be activated on the new site', $r['status'] === 200);
    $secretB = $r['json']['install_secret'] ?? '';

    $list = run(PHP_BINARY . " $root/bin/admin.php list");
    preg_match('/^(L[0-9A-F]+)\s+…' . preg_quote(substr($key, -4), '/') . '/m', $list, $m);
    run(PHP_BINARY . " $root/bin/admin.php revoke " . ($m[1] ?? 'none'));
    $r = call('refresh', ['install_id' => $b, 'install_secret' => $secretB] + $siteB);
    check('revoked licence cannot refresh', $r['status'] === 403 && $r['json']['code'] === 'revoked');

    echo "Updates\n";
    $created = run(PHP_BINARY . " $root/bin/admin.php create");
    preg_match('/Key: (\S+)/', $created, $m);
    $c = uuid();
    $r = call('activate', ['license_key' => $m[1], 'install_id' => $c] + site('https://shop-c.example'));
    $secretC = $r['json']['install_secret'];
    file_put_contents("$work/releases/podstudio-3d-0.2.0.zip", 'PK-fake-package');
    $r = call('update-check', ['install_id' => $c, 'install_secret' => $secretC] + site('https://shop-c.example'));
    check('update-check returns version, hash and a signed link', ($r['json']['version'] ?? '') === '0.2.0' && ($r['json']['sha256'] ?? '') === hash('sha256', 'PK-fake-package'));
    $pkg = $r['json']['package'] ?? '';
    check('signed link downloads the package', @file_get_contents($pkg) === 'PK-fake-package');
    check('tampered link refused', @file_get_contents(preg_replace('/s=[a-f0-9]{8}/', 's=00000000', $pkg)) === false);
    check('link for another file refused', @file_get_contents(str_replace('0.2.0', '0.1.0', $pkg)) === false);
    $r = call('update-check', ['install_id' => uuid(), 'install_secret' => $secretC] + site('https://shop-c.example'));
    check('update-check without a valid activation refused', $r['status'] === 403);

    echo "Protocol\n";
    $ch = curl_init('http://127.0.0.1:' . PORT . '/v1/activate');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => '{not json', CURLOPT_RETURNTRANSFER => true]);
    curl_exec($ch);
    check('malformed JSON → 400', (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 400);
    $ch = curl_init('http://127.0.0.1:' . PORT . '/v1/activate');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_exec($ch);
    check('GET → 405', (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 405);
    $r = call('activate', ['license_key' => $key, 'install_id' => "'; DROP TABLE licenses; --"] + $siteA);
    check('injection attempt in install_id refused as bad request', $r['status'] === 400);
} finally {
    proc_terminate($server);
    proc_close($server);
}

printf("\n%d passed, %d failed\n", $passed, $failed);
exit($failed ? 1 : 0);
