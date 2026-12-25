<?php
/**
 * Verifies licence authorizations signed by the PODStudio licence service.
 *
 * Format: base64url(payload_json) "." base64url(ed25519_signature)
 * The signature covers the ASCII string "podstudio-license-v1." . base64url(payload_json).
 *
 * The algorithm is fixed to Ed25519: a payload that names another algorithm is rejected, never honoured.
 * Only public keys are embedded in the plugin; the private key never leaves the licence server.
 *
 * @package PODStudio
 */

namespace PODStudio\License;

use InvalidArgumentException;

final class TokenVerifier {

	public const AUDIENCE       = 'podstudio-3d';
	public const SIGNING_PREFIX = 'podstudio-license-v1.';
	private const MAX_SKEW      = 300;

	/** @var array<string, string> kid => raw 32-byte public key */
	private array $keys = array();

	/**
	 * @param array<string, string> $public_keys kid => base64 encoded Ed25519 public key.
	 */
	public function __construct( array $public_keys ) {
		foreach ( $public_keys as $kid => $b64 ) {
			$raw = base64_decode( (string) $b64, true );
			if ( false !== $raw && 32 === strlen( $raw ) ) {
				$this->keys[ (string) $kid ] = $raw;
			}
		}
	}

	public function has_keys(): bool {
		return (bool) $this->keys;
	}

	/**
	 * @return array<string, mixed> Verified payload.
	 * @throws InvalidArgumentException When the token is malformed, forged, for another installation, or expired.
	 */
	public function verify( string $token, string $install_id, int $now ): array {
		$parts = explode( '.', $token );
		if ( 2 !== count( $parts ) || strlen( $token ) > 8192 ) {
			throw new InvalidArgumentException( 'malformed' );
		}
		$payload_json = self::b64url_decode( $parts[0] );
		$signature    = self::b64url_decode( $parts[1] );
		if ( null === $payload_json || null === $signature || 64 !== strlen( $signature ) ) {
			throw new InvalidArgumentException( 'malformed' );
		}
		$payload = json_decode( $payload_json, true );
		if ( ! is_array( $payload ) ) {
			throw new InvalidArgumentException( 'malformed' );
		}
		if ( 'Ed25519' !== ( $payload['alg'] ?? null ) || 1 !== ( $payload['v'] ?? null ) ) {
			throw new InvalidArgumentException( 'unsupported_algorithm' );
		}
		$kid = (string) ( $payload['kid'] ?? '' );
		if ( ! isset( $this->keys[ $kid ] ) ) {
			throw new InvalidArgumentException( 'unknown_key' );
		}
		if ( ! sodium_crypto_sign_verify_detached( $signature, self::SIGNING_PREFIX . $parts[0], $this->keys[ $kid ] ) ) {
			throw new InvalidArgumentException( 'bad_signature' );
		}

		foreach ( array( 'lic', 'iid', 'aud', 'ent', 'iat', 'exp' ) as $field ) {
			if ( ! array_key_exists( $field, $payload ) ) {
				throw new InvalidArgumentException( 'missing_' . $field );
			}
		}
		if ( self::AUDIENCE !== $payload['aud'] ) {
			throw new InvalidArgumentException( 'wrong_audience' );
		}
		if ( ! is_string( $payload['iid'] ) || ! hash_equals( $payload['iid'], $install_id ) ) {
			throw new InvalidArgumentException( 'wrong_installation' );
		}
		if ( ! is_array( $payload['ent'] ) || ! is_int( $payload['iat'] ) || ! is_int( $payload['exp'] ) ) {
			throw new InvalidArgumentException( 'malformed' );
		}
		if ( $payload['iat'] > $now + self::MAX_SKEW ) {
			throw new InvalidArgumentException( 'not_yet_valid' );
		}
		if ( $payload['exp'] <= $payload['iat'] ) {
			throw new InvalidArgumentException( 'malformed' );
		}
		// Expiry is NOT checked here: the manager distinguishes "valid", "in grace period" and "expired".
		return $payload;
	}

	public static function b64url_encode( string $raw ): string {
		return rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' );
	}

	public static function b64url_decode( string $s ): ?string {
		if ( '' === $s || ! preg_match( '/^[A-Za-z0-9_-]+$/', $s ) ) {
			return null;
		}
		$raw = base64_decode( strtr( $s, '-_', '+/' ) . str_repeat( '=', ( 4 - strlen( $s ) % 4 ) % 4 ), true );
		return false === $raw ? null : $raw;
	}
}
