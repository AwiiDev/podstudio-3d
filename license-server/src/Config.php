<?php
/**
 * Configuration from environment variables (never from files inside the web root).
 *
 *   PODSTUDIO_LS_DSN            PDO DSN, default sqlite:<repo>/var/licenses.sqlite
 *   PODSTUDIO_LS_DB_USER/PASS   for MySQL/MariaDB DSNs
 *   PODSTUDIO_LS_KEY_DIR        directory holding <kid>.key (Ed25519 secret keys), default <repo>/var/keys
 *   PODSTUDIO_LS_KEY_ID         active signing key id
 *   PODSTUDIO_LS_PEPPER         secret used to hash licence keys and sign download links (32+ chars)
 *   PODSTUDIO_LS_TOKEN_TTL      authorization lifetime in seconds, default 14 days
 *   PODSTUDIO_LS_ENVATO_TOKEN   Envato personal token (optional, enables purchase-code activation)
 *   PODSTUDIO_LS_ENVATO_ITEM    Envato item id the purchase code must belong to
 *   PODSTUDIO_LS_RELEASE_DIR    directory with podstudio-3d-<version>.zip packages, default <repo>/var/releases
 *   PODSTUDIO_LS_PUBLIC_URL     public base URL of this service (for download links)
 *   PODSTUDIO_LS_RATE_LIMIT     requests per IP per hour, default 60
 */

declare(strict_types=1);

namespace PODStudioLicense;

final class Config
{
    public function __construct(
        public readonly string $dsn,
        public readonly ?string $dbUser,
        public readonly ?string $dbPass,
        public readonly string $keyDir,
        public readonly string $keyId,
        public readonly string $pepper,
        public readonly int $tokenTtl,
        public readonly ?string $envatoToken,
        public readonly ?string $envatoItem,
        public readonly string $releaseDir,
        public readonly string $publicUrl,
        public readonly int $rateLimit,
    ) {
    }

    public static function fromEnv(): self
    {
        $root = dirname(__DIR__);
        $env = static fn (string $k, ?string $d = null): ?string => ($v = getenv($k)) === false || $v === '' ? $d : $v;

        $pepper = (string) $env('PODSTUDIO_LS_PEPPER', '');
        if (strlen($pepper) < 32) {
            throw new \RuntimeException('PODSTUDIO_LS_PEPPER must be set to a random secret of at least 32 characters.');
        }

        return new self(
            dsn: (string) $env('PODSTUDIO_LS_DSN', 'sqlite:' . $root . '/var/licenses.sqlite'),
            dbUser: $env('PODSTUDIO_LS_DB_USER'),
            dbPass: $env('PODSTUDIO_LS_DB_PASS'),
            keyDir: (string) $env('PODSTUDIO_LS_KEY_DIR', $root . '/var/keys'),
            keyId: (string) $env('PODSTUDIO_LS_KEY_ID', 'k1'),
            pepper: $pepper,
            tokenTtl: max(3600, (int) $env('PODSTUDIO_LS_TOKEN_TTL', (string) (14 * 86400))),
            envatoToken: $env('PODSTUDIO_LS_ENVATO_TOKEN'),
            envatoItem: $env('PODSTUDIO_LS_ENVATO_ITEM'),
            releaseDir: (string) $env('PODSTUDIO_LS_RELEASE_DIR', $root . '/var/releases'),
            publicUrl: rtrim((string) $env('PODSTUDIO_LS_PUBLIC_URL', 'http://localhost'), '/'),
            rateLimit: max(1, (int) $env('PODSTUDIO_LS_RATE_LIMIT', '60')),
        );
    }
}
