<?php
/**
 * Licence client: activation, periodic refresh, offline grace period and entitlement checks.
 *
 * What this protects: a copied ZIP cannot obtain a valid signed authorization without an activation
 * the licence server accepted. What it cannot do: stop someone who controls the server from editing
 * the PHP code that runs on it. See docs/SECURITY.md.
 *
 * A licence problem never touches existing designs, orders or production files; it only disables
 * the customer-facing studio once the authorization and its grace period have both expired.
 *
 * @package PODStudio
 */

namespace PODStudio\License;

use InvalidArgumentException;
use PODStudio\Support\AuditLog;

defined( 'ABSPATH' ) || exit;

final class LicenseManager {

	public const OPTION     = 'podstudio_license';
	public const GRACE_DAYS = 7;

	public const STATE_INACTIVE    = 'inactive';
	public const STATE_ACTIVE      = 'active';
	public const STATE_GRACE       = 'grace';
	public const STATE_EXPIRED     = 'expired';
	public const STATE_INVALID     = 'invalid';
	public const STATE_MIGRATION   = 'migration';
	public const STATE_DEVELOPMENT = 'development';

	private static ?self $instance = null;

	/** @var array<string, mixed>|null */
	private ?array $state_cache = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function register(): void {
		add_action( 'podstudio_license_refresh', array( $this, 'refresh' ) );
	}

	/**
	 * @return array{state:string, message:string, expires_at:int|null, entitlements:string[], license_hint:string, last_check:int|null, last_error:string}
	 */
	public function state(): array {
		if ( null !== $this->state_cache ) {
			return $this->state_cache;
		}
		$stored = $this->stored();
		$base   = array(
			'state'        => self::STATE_INACTIVE,
			'message'      => __( 'No licence is activated on this site.', 'podstudio-3d' ),
			'expires_at'   => null,
			'entitlements' => array(),
			'license_hint' => (string) ( $stored['license_hint'] ?? '' ),
			'last_check'   => isset( $stored['last_check'] ) ? (int) $stored['last_check'] : null,
			'last_error'   => (string) ( $stored['last_error'] ?? '' ),
		);

		if ( ! empty( $stored['token'] ) ) {
			if ( ! hash_equals( (string) ( $stored['site_hash'] ?? '' ), self::site_hash() ) ) {
				$base['state']   = self::STATE_MIGRATION;
				$base['message'] = __( 'The site address changed since activation (migration or clone). Please re-activate the licence for this site.', 'podstudio-3d' );
				return $this->state_cache = $base;
			}
			try {
				$payload              = $this->verifier()->verify( (string) $stored['token'], (string) $stored['install_id'], time() );
				$base['expires_at']   = (int) $payload['exp'];
				$base['entitlements'] = array_values( array_filter( (array) $payload['ent'], 'is_string' ) );
				if ( time() < $payload['exp'] ) {
					$base['state']   = self::STATE_ACTIVE;
					$base['message'] = __( 'Licence active.', 'podstudio-3d' );
				} elseif ( time() < $payload['exp'] + self::GRACE_DAYS * DAY_IN_SECONDS ) {
					$base['state']   = self::STATE_GRACE;
					$base['message'] = __( 'The licence server could not be reached recently. The studio keeps working during the grace period.', 'podstudio-3d' );
				} else {
					$base['state']   = self::STATE_EXPIRED;
					$base['message'] = __( 'The licence authorization expired and could not be renewed. Check the connection to the licence server or re-activate.', 'podstudio-3d' );
				}
			} catch ( InvalidArgumentException $e ) {
				$base['state']   = self::STATE_INVALID;
				$base['message'] = __( 'The stored licence authorization is invalid. Please re-activate.', 'podstudio-3d' );
			}
		}

		if ( in_array( $base['state'], array( self::STATE_INACTIVE, self::STATE_INVALID ), true ) && self::is_development_site() ) {
			$base['state']   = self::STATE_DEVELOPMENT;
			$base['message'] = __( 'Development mode: the studio is enabled without a licence on this local site only.', 'podstudio-3d' );
		}
		return $this->state_cache = $base;
	}

	public function studio_enabled(): bool {
		$state = $this->state();
		if ( self::STATE_DEVELOPMENT === $state['state'] ) {
			return true;
		}
		return in_array( $state['state'], array( self::STATE_ACTIVE, self::STATE_GRACE ), true ) && in_array( 'studio', $state['entitlements'], true );
	}

	/**
	 * @return true|\WP_Error
	 */
	public function activate( string $license_key ) {
		$license_key = trim( $license_key );
		if ( ! preg_match( '/^[A-Za-z0-9-]{8,64}$/', $license_key ) ) {
			return new \WP_Error( 'podstudio_license_format', __( 'This licence key format is not valid.', 'podstudio-3d' ) );
		}
		if ( ! $this->verifier()->has_keys() ) {
			return new \WP_Error( 'podstudio_license_keys', __( 'This build of the plugin has no licence verification key. Please download the official package.', 'podstudio-3d' ) );
		}
		$stored     = $this->stored();
		$install_id = (string) ( $stored['install_id'] ?? '' );
		// A new installation id after a migration/clone: the old one stays with the original site.
		if ( '' === $install_id || ! hash_equals( (string) ( $stored['site_hash'] ?? '' ), self::site_hash() ) ) {
			$install_id = wp_generate_uuid4();
		}

		$response = $this->call(
			'activate',
			array(
				'license_key' => $license_key,
				'install_id'  => $install_id,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$token  = (string) ( $response['token'] ?? '' );
		$secret = (string) ( $response['install_secret'] ?? '' );
		try {
			$this->verifier()->verify( $token, $install_id, time() );
		} catch ( InvalidArgumentException $e ) {
			return new \WP_Error( 'podstudio_license_response', __( 'The licence server returned an authorization that could not be verified.', 'podstudio-3d' ) );
		}
		if ( ! preg_match( '/^[A-Za-z0-9_-]{32,128}$/', $secret ) ) {
			return new \WP_Error( 'podstudio_license_response', __( 'The licence server response is incomplete.', 'podstudio-3d' ) );
		}

		$this->save(
			array(
				'license_hint'   => '…' . substr( $license_key, -4 ),
				'install_id'     => $install_id,
				'install_secret' => $secret,
				'site_hash'      => self::site_hash(),
				'token'          => $token,
				'last_check'     => time(),
				'last_error'     => '',
			)
		);
		AuditLog::record( 'license_activated', 'license', '', array( 'hint' => '…' . substr( $license_key, -4 ) ) );
		return true;
	}

	/**
	 * Releases the activation on the server so the licence can be used on another site.
	 *
	 * @return true|\WP_Error
	 */
	public function deactivate() {
		$stored = $this->stored();
		if ( ! empty( $stored['install_id'] ) && ! empty( $stored['install_secret'] ) ) {
			$response = $this->call(
				'deactivate',
				array(
					'install_id'     => $stored['install_id'],
					'install_secret' => $stored['install_secret'],
				)
			);
			if ( is_wp_error( $response ) && 'podstudio_license_unreachable' === $response->get_error_code() ) {
				return $response;
			}
		}
		delete_option( self::OPTION );
		$this->state_cache = null;
		AuditLog::record( 'license_deactivated', 'license' );
		return true;
	}

	/**
	 * Cron: renews the signed authorization. Network failures keep the current token (grace period);
	 * an explicit refusal from the server (revoked, clone detected…) removes it.
	 */
	public function refresh(): void {
		$stored = $this->stored();
		if ( empty( $stored['install_id'] ) || empty( $stored['install_secret'] ) ) {
			return;
		}
		if ( ! hash_equals( (string) ( $stored['site_hash'] ?? '' ), self::site_hash() ) ) {
			return; // Migration detected: only an explicit re-activation may continue.
		}
		$response = $this->call(
			'refresh',
			array(
				'install_id'     => $stored['install_id'],
				'install_secret' => $stored['install_secret'],
			)
		);
		$stored['last_check'] = time();
		if ( is_wp_error( $response ) ) {
			$stored['last_error'] = $response->get_error_message();
			if ( 'podstudio_license_unreachable' !== $response->get_error_code() ) {
				$stored['token'] = '';
				AuditLog::record( 'license_refused', 'license', '', array( 'code' => $response->get_error_code() ) );
			}
			$this->save( $stored );
			return;
		}
		try {
			$this->verifier()->verify( (string) ( $response['token'] ?? '' ), (string) $stored['install_id'], time() );
			$stored['token']      = (string) $response['token'];
			$stored['last_error'] = '';
		} catch ( InvalidArgumentException $e ) {
			$stored['last_error'] = __( 'The licence server returned an authorization that could not be verified.', 'podstudio-3d' );
		}
		$this->save( $stored );
	}

	/**
	 * Latest release offered to this installation: version, package link (signed, short-lived) and SHA-256.
	 *
	 * @return array{version:string, package:string, sha256:string}|null
	 */
	public function update_info(): ?array {
		$stored = $this->stored();
		if ( empty( $stored['install_id'] ) || empty( $stored['install_secret'] ) || ! in_array( $this->state()['state'], array( self::STATE_ACTIVE, self::STATE_GRACE ), true ) ) {
			return null;
		}
		$response = $this->call(
			'update-check',
			array(
				'install_id'     => $stored['install_id'],
				'install_secret' => $stored['install_secret'],
			)
		);
		if ( is_wp_error( $response ) || empty( $response['version'] ) || ! preg_match( '/^\d+\.\d+\.\d+$/', (string) $response['version'] ) || ! preg_match( '/^[a-f0-9]{64}$/', (string) ( $response['sha256'] ?? '' ) ) ) {
			return null;
		}
		$package = (string) ( $response['package'] ?? '' );
		// Packages are only accepted from the configured licence server.
		if ( 0 !== strpos( $package, self::server_url() . '/' ) ) {
			return null;
		}
		return array(
			'version' => (string) $response['version'],
			'package' => $package,
			'sha256'  => (string) $response['sha256'],
		);
	}

	/**
	 * @param array<string, mixed> $body
	 * @return array<string, mixed>|\WP_Error
	 */
	private function call( string $endpoint, array $body ) {
		$server = self::server_url();
		if ( '' === $server ) {
			return new \WP_Error( 'podstudio_license_unreachable', __( 'No licence server is configured.', 'podstudio-3d' ) );
		}
		$body['site_url']       = home_url( '/' );
		$body['site_hash']      = self::site_hash();
		$body['plugin_version'] = PODSTUDIO_VERSION;
		$body['wp_version']     = get_bloginfo( 'version' );
		$body['multisite']      = is_multisite();

		$response = wp_remote_post(
			$server . '/v1/' . $endpoint,
			array(
				'timeout'     => 15,
				'redirection' => 0,
				'headers'     => array( 'Content-Type' => 'application/json' ),
				'body'        => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'podstudio_license_unreachable', __( 'The licence server could not be reached. Please try again later.', 'podstudio-3d' ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $code >= 500 || ! is_array( $data ) ) {
			return new \WP_Error( 'podstudio_license_unreachable', __( 'The licence server is temporarily unavailable.', 'podstudio-3d' ) );
		}
		if ( empty( $data['ok'] ) ) {
			$messages = array(
				'invalid_key'           => __( 'This licence key is not valid.', 'podstudio-3d' ),
				'revoked'               => __( 'This licence has been revoked.', 'podstudio-3d' ),
				'activation_limit'      => __( 'This licence is already active on another site. Deactivate it there first, or contact support for a transfer.', 'podstudio-3d' ),
				'reactivation_required' => __( 'This site looks like a copy of another activated site. Please re-activate the licence.', 'podstudio-3d' ),
				'unknown_installation'  => __( 'This installation is no longer activated.', 'podstudio-3d' ),
			);
			$server_code = (string) ( $data['code'] ?? 'error' );
			return new \WP_Error( 'podstudio_license_' . sanitize_key( $server_code ), $messages[ $server_code ] ?? __( 'The licence server refused the request.', 'podstudio-3d' ) );
		}
		return $data;
	}

	public static function server_url(): string {
		$url = defined( 'PODSTUDIO_LICENSE_SERVER' ) ? (string) PODSTUDIO_LICENSE_SERVER : '';
		$url = untrailingslashit( $url );
		if ( '' === $url ) {
			return '';
		}
		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		$allow_http = defined( 'PODSTUDIO_LICENSE_ALLOW_HTTP' ) && PODSTUDIO_LICENSE_ALLOW_HTTP && self::is_development_site();
		return ( 'https' === $scheme || ( 'http' === $scheme && $allow_http ) ) ? $url : '';
	}

	/**
	 * Local development sites (environment type AND host both local) may use the studio unlicensed.
	 */
	public static function is_development_site(): bool {
		if ( ! in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) ) {
			return false;
		}
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		return in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true )
			|| (bool) preg_match( '/\.(local|test|localhost)$/', $host );
	}

	private static function site_hash(): string {
		return hash( 'sha256', strtolower( untrailingslashit( home_url() ) ) . '|' . ( is_multisite() ? get_current_blog_id() : 0 ) );
	}

	private function verifier(): TokenVerifier {
		$keys = include __DIR__ . '/public-keys.php';
		return new TokenVerifier( is_array( $keys ) ? $keys : array() );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function stored(): array {
		$v = get_option( self::OPTION, array() );
		return is_array( $v ) ? $v : array();
	}

	/**
	 * @param array<string, mixed> $value
	 */
	private function save( array $value ): void {
		update_option( self::OPTION, $value, false );
		$this->state_cache = null;
	}
}
