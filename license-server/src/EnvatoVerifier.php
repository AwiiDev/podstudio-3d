<?php
/**
 * Verifies an Envato (CodeCanyon) purchase code with the author sale API.
 * NOT TESTED against the live API in this repository: it needs a real author token and item.
 * Test it with a real purchase code before relying on it (see README).
 */

declare(strict_types=1);

namespace PODStudioLicense;

final class EnvatoVerifier
{
    public function __construct(private string $token, private string $itemId)
    {
    }

    /**
     * @return array<string, mixed>|null Sale data when the code is a valid purchase of the configured item.
     */
    public function verify(string $code): ?array
    {
        $ch = curl_init('https://api.envato.com/v3/market/author/sale?code=' . rawurlencode($code));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->token, 'User-Agent: PODStudio licence service'],
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($status !== 200 || !is_string($body)) {
            return null;
        }
        $sale = json_decode($body, true);
        if (!is_array($sale) || (string) ($sale['item']['id'] ?? '') !== $this->itemId) {
            return null;
        }
        return $sale;
    }
}
