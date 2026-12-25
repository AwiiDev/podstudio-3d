<?php
/**
 * HTTP entry point. Point the web server's document root at this directory only.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use PODStudioLicense\LicenseError;

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = '/' . ltrim(substr($path, strrpos($path, '/v1/') !== false ? strrpos($path, '/v1/') : 0), '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

function respond(int $status, array $body): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($body, JSON_UNESCAPED_SLASHES);
}

try {
    $service = podstudio_license_service();

    if ($method === 'GET' && $path === '/v1/download') {
        $file = $service->download($_GET, time());
        header('Content-Type: application/zip');
        header('Content-Length: ' . filesize($file));
        header('Content-Disposition: attachment; filename="' . basename($file) . '"');
        readfile($file);
        exit;
    }

    if ($method !== 'POST') {
        respond(405, ['ok' => false, 'code' => 'method_not_allowed']);
        exit;
    }
    $raw = file_get_contents('php://input', false, null, 0, 8192);
    $in = json_decode((string) $raw, true);
    if (!is_array($in)) {
        respond(400, ['ok' => false, 'code' => 'bad_request']);
        exit;
    }

    $now = time();
    $result = match ($path) {
        '/v1/activate' => $service->activate($in, $ip, $now),
        '/v1/refresh' => $service->refresh($in, $ip, $now),
        '/v1/deactivate' => $service->deactivate($in, $ip, $now),
        '/v1/update-check' => $service->updateCheck($in, $ip, $now),
        default => null,
    };
    if ($result === null) {
        respond(404, ['ok' => false, 'code' => 'not_found']);
    } else {
        respond(200, $result);
    }
} catch (LicenseError $e) {
    respond($e->httpStatus, ['ok' => false, 'code' => $e->errorCode, 'message' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('[podstudio-license] ' . $e->getMessage());
    respond(500, ['ok' => false, 'code' => 'server_error']);
}
