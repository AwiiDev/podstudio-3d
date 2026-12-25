<?php
/**
 * Fixed-window rate limiter keyed by owner (user, guest token or IP).
 *
 * Uses the object cache's atomic increment when a persistent cache is available, transients otherwise.
 * Transient counters are best-effort under heavy concurrency; they are an abuse brake, not a billing meter.
 *
 * @package PODStudio
 */

namespace PODStudio\Security;

defined( 'ABSPATH' ) || exit;

final class RateLimiter {

	public static function hit( string $action, int $limit_per_hour ): bool {
		$window = (int) floor( time() / HOUR_IN_SECONDS );
		$key    = 'podstudio_rl_' . md5( $action . '|' . self::subject() . '|' . $window );

		if ( wp_using_ext_object_cache() ) {
			wp_cache_add( $key, 0, 'podstudio', HOUR_IN_SECONDS );
			$count = (int) wp_cache_incr( $key, 1, 'podstudio' );
		} else {
			$count = (int) get_transient( $key ) + 1;
			set_transient( $key, $count, HOUR_IN_SECONDS );
		}
		return $count <= $limit_per_hour;
	}

	private static function subject(): string {
		$owner = Ownership::current();
		if ( $owner['user_id'] > 0 ) {
			return 'u' . $owner['user_id'];
		}
		if ( '' !== $owner['token_hash'] ) {
			return 't' . $owner['token_hash'];
		}
		/**
		 * Filters the client IP used for anonymous rate limiting. Only override behind a trusted proxy.
		 */
		$ip = (string) apply_filters( 'podstudio_client_ip', isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' );
		return 'ip' . hash( 'sha256', $ip . wp_salt( 'nonce' ) );
	}
}
