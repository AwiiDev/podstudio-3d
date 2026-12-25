<?php
/**
 * Licence administration (CLI only).
 *
 *   php bin/admin.php create [--max=1] [--note=text]     prints a new licence key (shown once)
 *   php bin/admin.php list
 *   php bin/admin.php show <public_id>
 *   php bin/admin.php revoke <public_id>
 *   php bin/admin.php release <install_id>               frees an activation slot (site transfer)
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/src/bootstrap.php';

$config = PODStudioLicense\Config::fromEnv();
$db = new PODStudioLicense\Database($config);
$cmd = $argv[1] ?? 'help';
$opt = static function (string $name, ?string $default = null) use ($argv): ?string {
    foreach ($argv as $a) {
        if (str_starts_with($a, "--$name=")) {
            return substr($a, strlen($name) + 3);
        }
    }
    return $default;
};

switch ($cmd) {
    case 'create':
        $key = strtoupper(implode('-', str_split(bin2hex(random_bytes(10)), 5)));
        $service = new PODStudioLicense\LicenseService($db, new PODStudioLicense\Signer($config), $config);
        $id = $service->createLicense($key, 'manual', (int) $opt('max', '1'), ['studio', 'updates'], (string) $opt('note', ''), time());
        echo "Licence $id\nKey: $key\n(The key is stored hashed and cannot be displayed again.)\n";
        break;
    case 'list':
        foreach ($db->pdo->query("SELECT l.public_id, l.key_hint, l.source, l.status, l.max_activations, (SELECT COUNT(*) FROM activations a WHERE a.license_id = l.id AND a.status = 'active') AS active FROM licenses l ORDER BY l.id DESC") as $r) {
            printf("%-14s …%-4s %-7s %-8s %d/%d\n", $r['public_id'], $r['key_hint'], $r['source'], $r['status'], $r['active'], $r['max_activations']);
        }
        break;
    case 'show':
        $stmt = $db->pdo->prepare('SELECT a.* FROM activations a JOIN licenses l ON l.id = a.license_id WHERE l.public_id = ? ORDER BY a.id DESC');
        $stmt->execute([$argv[2] ?? '']);
        foreach ($stmt as $r) {
            printf("%s %-8s %s last seen %s\n", $r['install_id'], $r['status'], $r['site_url'], date('Y-m-d H:i', (int) $r['last_seen_at']));
        }
        break;
    case 'revoke':
        $stmt = $db->pdo->prepare("UPDATE licenses SET status = 'revoked', revoked_at = ? WHERE public_id = ?");
        $stmt->execute([time(), $argv[2] ?? '']);
        echo $stmt->rowCount() ? "Revoked.\n" : "Not found.\n";
        break;
    case 'release':
        $stmt = $db->pdo->prepare("UPDATE activations SET status = 'released', released_at = ? WHERE install_id = ?");
        $stmt->execute([time(), strtolower($argv[2] ?? '')]);
        echo $stmt->rowCount() ? "Released.\n" : "Not found.\n";
        break;
    default:
        echo file_get_contents(__FILE__, false, null, 0, 600);
}
