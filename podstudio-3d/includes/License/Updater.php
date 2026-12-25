<?php
/**
 * Private updates through the licence service.
 *
 * Only licensed installations receive a package link; links are signed and expire after minutes;
 * the downloaded archive must match the SHA-256 announced by the service, or the update is aborted.
 *
 * @package PODStudio
 */

namespace PODStudio\License;

defined( 'ABSPATH' ) || exit;

final class Updater {

	private const CACHE = 'podstudio_update_info';

	public function __construct( private LicenseManager $license ) {}

	public function register(): void {
		add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'inject' ) );
		add_filter( 'upgrader_pre_download', array( $this, 'download' ), 10, 4 );
	}

	/**
	 * @param mixed $transient
	 * @return mixed
	 */
	public function inject( $transient ) {
		if ( ! is_object( $transient ) || '' === LicenseManager::server_url() ) {
			return $transient;
		}
		$info = get_site_transient( self::CACHE );
		if ( false === $info ) {
			$info = $this->license->update_info() ?? array();
			// Links expire quickly, so the cache is short; an empty result is cached too to avoid hammering.
			set_site_transient( self::CACHE, $info, 5 * MINUTE_IN_SECONDS );
		}
		$basename = plugin_basename( PODSTUDIO_FILE );
		if ( ! empty( $info['version'] ) && version_compare( $info['version'], PODSTUDIO_VERSION, '>' ) ) {
			$transient->response[ $basename ] = (object) array(
				'slug'        => 'podstudio-3d',
				'plugin'      => $basename,
				'new_version' => $info['version'],
				'package'     => $info['package'],
				'url'         => '',
			);
		} else {
			unset( $transient->response[ $basename ] );
		}
		return $transient;
	}

	/**
	 * Downloads our package ourselves so its hash can be verified before WordPress unpacks it.
	 *
	 * @param mixed $reply
	 * @return mixed
	 */
	public function download( $reply, $package, $upgrader, $hook_extra ) {
		unset( $upgrader, $hook_extra );
		$server = LicenseManager::server_url();
		if ( false !== $reply || '' === $server || 0 !== strpos( (string) $package, $server . '/' ) ) {
			return $reply;
		}
		$info = get_site_transient( self::CACHE );
		if ( empty( $info['sha256'] ) || $info['package'] !== $package ) {
			return new \WP_Error( 'podstudio_update_unverified', __( 'The update package could not be verified. Please try again.', 'podstudio-3d' ) );
		}
		// download_url() refuses local addresses; only a local dev site with HTTP explicitly allowed may use one.
		$allow_local = static fn( $external, $host ) => $external || ( wp_parse_url( $server, PHP_URL_HOST ) === $host );
		$allow_port  = static fn( $ports ) => array_merge( (array) $ports, array( (int) wp_parse_url( $server, PHP_URL_PORT ) ) );
		$dev         = defined( 'PODSTUDIO_LICENSE_ALLOW_HTTP' ) && PODSTUDIO_LICENSE_ALLOW_HTTP && LicenseManager::is_development_site();
		if ( $dev ) {
			add_filter( 'http_request_host_is_external', $allow_local, 10, 2 );
			add_filter( 'http_allowed_safe_ports', $allow_port );
		}
		$file = download_url( $package, 300 );
		if ( $dev ) {
			remove_filter( 'http_request_host_is_external', $allow_local, 10 );
			remove_filter( 'http_allowed_safe_ports', $allow_port );
		}
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		if ( ! hash_equals( $info['sha256'], (string) hash_file( 'sha256', $file ) ) ) {
			wp_delete_file( $file );
			return new \WP_Error( 'podstudio_update_corrupt', __( 'The update package failed its integrity check and was not installed.', 'podstudio-3d' ) );
		}
		return $file;
	}
}
