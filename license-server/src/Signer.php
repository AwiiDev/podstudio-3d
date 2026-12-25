<?php
/**
 * Issues Ed25519-signed authorizations. The secret key is read from a file outside the web root and
 * never leaves this service. Format matches PODStudio\License\TokenVerifier in the plugin.
 */

declare(strict_types=1);

namespace PODStudioLicense;

final class Signer
{
    public const AUDIENCE = 'podstudio-3d';
    public const PREFIX = 'podstudio-license-v1.';

    private string $secretKey;

    public function __construct(private Config $config)
    {
        $file = $config->keyDir . '/' . basename($config->keyId) . '.key';
        $raw = is_readable($file) ? base64_decode(trim((string) file_get_contents($file)), true) : false;
        if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new \RuntimeException("Signing key {$config->keyId} not found. Run bin/keygen.php.");
        }
        $this->secretKey = $raw;
    }

    /**
     * @param string[] $entitlements
     */
    public function issue(string $licensePublicId, string $installId, array $entitlements, string $siteHash, int $now): string
    {
        $payload = [
            'v' => 1,
            'alg' => 'Ed25519',
            'kid' => $this->config->keyId,
            'aud' => self::AUDIENCE,
            'lic' => $licensePublicId,
            'iid' => $installId,
            'site' => $siteHash,
            'ent' => array_values($entitlements),
            'iat' => $now,
            'exp' => $now + $this->config->tokenTtl,
            'jti' => bin2hex(random_bytes(8)),
        ];
        $body = self::b64url((string) json_encode($payload, JSON_UNESCAPED_SLASHES));
        $sig = sodium_crypto_sign_detached(self::PREFIX . $body, $this->secretKey);
        return $body . '.' . self::b64url($sig);
    }

    public static function b64url(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }
}
