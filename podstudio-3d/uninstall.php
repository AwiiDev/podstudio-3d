<?php
/**
 * Uninstall: removes settings, capabilities and scheduled tasks.
 *
 * Customer designs, print files and their tables are kept unless PODSTUDIO_DELETE_DATA_ON_UNINSTALL is
 * true in wp-config.php: orders may still reference them, and deleting production files by accident
 * cannot be undone.
 *
 * @package PODStudio
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/Autoloader.php';
\PODStudio\Autoloader::register();

global $wpdb;

foreach ( array( 'administrator', 'shop_manager' ) as $role_name ) {
	$role = get_role( $role_name );
	if ( $role ) {
		$role->remove_cap( 'podstudio_manage' );
	}
}
wp_clear_scheduled_hook( 'podstudio_daily_cleanup' );
wp_clear_scheduled_hook( 'podstudio_license_refresh' );
delete_option( 'podstudio_settings' );
delete_option( 'podstudio_license' );
delete_site_transient( 'podstudio_update_info' );

if ( defined( 'PODSTUDIO_DELETE_DATA_ON_UNINSTALL' ) && PODSTUDIO_DELETE_DATA_ON_UNINSTALL ) {
	foreach ( array( 'podstudio_design_assets', 'podstudio_files', 'podstudio_designs', 'podstudio_audit_log' ) as $table ) {
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
	delete_option( 'podstudio_db_version' );
	$root = \PODStudio\Storage\FileStore::root();
	if ( is_dir( $root ) ) {
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $it as $file ) {
			$file->isDir() ? rmdir( $file->getPathname() ) : unlink( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		rmdir( $root ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
}
