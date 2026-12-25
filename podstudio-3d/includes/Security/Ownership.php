<?php
/**
 * Identifies who owns a design or file.
 *
 * Logged-in customers own records through their user ID. Guests own records through a random
 * token kept in an HttpOnly, SameSite=Lax cookie; only its SHA-256 hash is stored in the database.
 * File names and UUIDs are never used as authorization on their own.
 *
 * @package PODStudio
 */

namespace PODStudio\Security;

use PODStudio\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class Ownership {

	public const COOKIE = 'podstudio_owner';

	/**
	 * @return array{user_id:int, token_hash:string}
	 */
	public static function current(): array {
		$user_id = get_current_user_id();
		return array(
			'user_id'    => $user_id,
			'token_hash' => $user_id > 0 ? '' : self::cookie_token_hash(),
		);
	}

	/**
	 * Returns the owner identity for a new record, issuing a guest token cookie when needed.
	 *
	 * @return array{user_id:int, token_hash:string}|null Null when guests are not allowed to create designs.
	 */
	public static function for_new_record(): ?array {
		$user_id = get_current_user_id();
		if ( $user_id > 0 ) {
			return array(
				'user_id'    => $user_id,
				'token_hash' => '',
			);
		}
		if ( ! Settings::get( 'guest_designs' ) ) {
			return null;
		}
		$hash = self::cookie_token_hash();
		if ( '' === $hash ) {
			$token = bin2hex( random_bytes( 32 ) );
			self::send_cookie( $token );
			$hash = hash( 'sha256', $token );
		}
		return array(
			'user_id'    => 0,
			'token_hash' => $hash,
		);
	}

	/**
	 * @param array{owner_user_id:int|string, owner_token_hash:string} $row
	 */
	public static function can_access( array $row ): bool {
		if ( Capabilities::current_user_can_manage() ) {
			return true;
		}
		$owner_user_id = (int) $row['owner_user_id'];
		if ( $owner_user_id > 0 ) {
			return get_current_user_id() === $owner_user_id;
		}
		$stored = (string) $row['owner_token_hash'];
		$mine   = self::cookie_token_hash();
		return '' !== $stored && '' !== $mine && hash_equals( $stored, $mine );
	}

	/**
	 * Lets a guest who logs in keep the designs they created while anonymous.
	 */
	public static function claim_guest_records( int $user_id ): void {
		$hash = self::cookie_token_hash();
		if ( '' === $hash || $user_id <= 0 ) {
			return;
		}
		global $wpdb;
		foreach ( array( \PODStudio\Support\Db::designs(), \PODStudio\Support\Db::files() ) as $table ) {
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table} SET owner_user_id = %d, owner_token_hash = '' WHERE owner_user_id = 0 AND owner_token_hash = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$user_id,
					$hash
				)
			);
		}
	}

	private static function cookie_token_hash(): string {
		$raw = isset( $_COOKIE[ self::COOKIE ] ) ? (string) wp_unslash( $_COOKIE[ self::COOKIE ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $raw ) ) {
			return '';
		}
		return hash( 'sha256', $raw );
	}

	private static function send_cookie( string $token ): void {
		$_COOKIE[ self::COOKIE ] = $token;
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			self::COOKIE,
			$token,
			array(
				'expires'  => time() + 90 * DAY_IN_SECONDS,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}
}
