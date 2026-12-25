<?php
/**
 * One contender in the activation race (see run.php). Waits for a shared start time, then activates.
 * Usage: php race-worker.php <license_key> <start_unix_microtime>
 */

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

$service = podstudio_license_service();
$start = (float) $argv[2];
while (microtime(true) < $start) {
    usleep(500);
}
$b = random_bytes(16);
$b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
$b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
$id = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
try {
    $service->activate(['license_key' => $argv[1], 'install_id' => $id, 'site_url' => "https://$id.example", 'site_hash' => hash('sha256', $id)], '127.0.0.1', time());
    echo 'OK';
} catch (PODStudioLicense\LicenseError $e) {
    echo $e->errorCode;
}
