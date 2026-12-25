<?php
/**
 * Environment checks shown in Settings → Diagnostics. Each check reports what it actually measured.
 *
 * @package PODStudio
 */

namespace PODStudio\Admin;

use PODStudio\Frontend\StudioLoader;
use PODStudio\License\LicenseManager;
use PODStudio\Storage\FileStore;

defined( 'ABSPATH' ) || exit;

final class Diagnostics {

	/**
	 * @return array<int, array{label:string, status:string, detail:string}>
	 */
	public static function run(): array {
		$out = array();
		$add = static function ( string $label, string $status, string $detail ) use ( &$out ): void {
			$out[] = compact( 'label', 'status', 'detail' );
		};

		$add( 'PHP', version_compare( PHP_VERSION, '8.2', '>=' ) ? 'ok' : 'fail', PHP_VERSION );
		$add( 'WooCommerce', defined( 'WC_VERSION' ) ? 'ok' : 'fail', defined( 'WC_VERSION' ) ? WC_VERSION : __( 'Not active', 'podstudio-3d' ) );

		$hpos = class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		$add( __( 'Order storage', 'podstudio-3d' ), 'ok', $hpos ? 'HPOS' : __( 'Legacy (posts)', 'podstudio-3d' ) );

		$build = StudioLoader::manifest();
		$add( __( 'Studio build', 'podstudio-3d' ), $build ? 'ok' : 'fail', $build ? __( 'Compiled assets found', 'podstudio-3d' ) : __( 'assets/build/.vite/manifest.json is missing: run "npm run build" in studio/', 'podstudio-3d' ) );

		FileStore::ensure_root();
		$root = FileStore::root();
		$add( __( 'Private storage writable', 'podstudio-3d' ), wp_is_writable( $root ) ? 'ok' : 'fail', $root );
		$add( __( 'Private storage protection', 'podstudio-3d' ), ...self::storage_exposure() );

		$editor = _wp_image_editor_choose( array( 'mime_type' => 'image/png' ) );
		$add( __( 'Image processing', 'podstudio-3d' ), $editor ? 'ok' : 'fail', $editor ? (string) $editor : __( 'Neither GD nor Imagick is available', 'podstudio-3d' ) );
		$webp = wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
		$add( 'WebP', $webp ? 'ok' : 'warn', $webp ? __( 'Supported', 'podstudio-3d' ) : __( 'WebP uploads will be converted to PNG', 'podstudio-3d' ) );

		$add( 'ZipArchive', class_exists( 'ZipArchive' ) ? 'ok' : 'warn', class_exists( 'ZipArchive' ) ? __( 'Available', 'podstudio-3d' ) : __( 'Order ZIP export unavailable; files can still be downloaded one by one', 'podstudio-3d' ) );
		$add( 'Ed25519', extension_loaded( 'sodium' ) ? 'ok' : 'warn', extension_loaded( 'sodium' ) ? 'ext-sodium' : __( 'Using WordPress sodium_compat (slower, still correct)', 'podstudio-3d' ) );
		$add( 'Action Scheduler', function_exists( 'as_enqueue_async_action' ) ? 'ok' : 'warn', function_exists( 'as_enqueue_async_action' ) ? __( 'Available', 'podstudio-3d' ) : __( 'Production checks run synchronously', 'podstudio-3d' ) );

		$max = wp_max_upload_size();
		$add( __( 'Max upload size', 'podstudio-3d' ), $max >= 32 * MB_IN_BYTES ? 'ok' : 'warn', size_format( $max ) . ( $max < 32 * MB_IN_BYTES ? ' — ' . __( 'large print files (e.g. A3 at 300 DPI) may exceed this limit; raise upload_max_filesize and post_max_size', 'podstudio-3d' ) : '' ) );

		$license = LicenseManager::instance()->state();
		$add( __( 'Licence', 'podstudio-3d' ), in_array( $license['state'], array( 'active', 'development' ), true ) ? 'ok' : 'warn', $license['message'] );
		$add( __( 'Licence server', 'podstudio-3d' ), '' !== LicenseManager::server_url() ? 'ok' : 'warn', '' !== LicenseManager::server_url() ? LicenseManager::server_url() : __( 'Not configured', 'podstudio-3d' ) );

		return $out;
	}

	/**
	 * Writes a probe file into private storage and tries to fetch it over HTTP.
	 *
	 * @return array{0:string, 1:string} status, detail
	 */
	private static function storage_exposure(): array {
		if ( ! FileStore::is_inside_web_root() ) {
			return array( 'ok', __( 'Outside the uploads directory (PODSTUDIO_STORAGE_DIR)', 'podstudio-3d' ) );
		}
		$name  = 'probe-' . wp_generate_password( 12, false ) . '.txt';
		$path  = FileStore::root() . $name;
		file_put_contents( $path, 'podstudio-probe' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$uploads = wp_upload_dir( null, false );
		$url     = trailingslashit( $uploads['baseurl'] ) . 'podstudio-private/' . $name;
		$resp    = wp_remote_get( $url, array( 'timeout' => 5, 'sslverify' => false ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		wp_delete_file( $path );
		if ( is_wp_error( $resp ) ) {
			return array( 'warn', __( 'Could not test over HTTP (loopback request failed). Verify that the folder is not publicly readable.', 'podstudio-3d' ) );
		}
		if ( 200 === (int) wp_remote_retrieve_response_code( $resp ) && false !== strpos( (string) wp_remote_retrieve_body( $resp ), 'podstudio-probe' ) ) {
			return array( 'fail', __( 'Files in private storage are PUBLICLY readable (e.g. nginx ignores .htaccess). Deny the folder in the server config or set PODSTUDIO_STORAGE_DIR outside the web root.', 'podstudio-3d' ) );
		}
		return array( 'ok', __( 'Direct HTTP access is denied', 'podstudio-3d' ) );
	}
}
