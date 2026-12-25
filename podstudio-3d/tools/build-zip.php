<?php
/**
 * Builds the installable WordPress ZIP.
 *
 *   php tools/build-zip.php [--allow-dev-key]
 *
 * Refuses to package a build that trusts no licence key or the local "dev" key, and never includes
 * node_modules, tests, tooling or anything secret. The compiled studio must exist (npm run build).
 * The TypeScript sources are shipped too (GPL: source of the distributed JavaScript).
 */

declare(strict_types=1);

$root = dirname( __DIR__ );
define( 'ABSPATH', $root . '/' );

$keys = include $root . '/includes/License/public-keys.php';
if ( ! is_array( $keys ) || ! $keys ) {
	exit( "ERROR: includes/License/public-keys.php trusts no key. Generate the production key with license-server/bin/keygen.php.\n" );
}
if ( isset( $keys['dev'] ) && ! in_array( '--allow-dev-key', $argv, true ) ) {
	exit( "ERROR: the package would trust the local 'dev' licence key. Replace it with the production public key (or pass --allow-dev-key for a local test build).\n" );
}
if ( ! is_file( $root . '/assets/build/.vite/manifest.json' ) ) {
	exit( "ERROR: studio not built. Run: cd studio && npm ci && npm run build\n" );
}
preg_match( "/define\( 'PODSTUDIO_VERSION', '([^']+)' \)/", (string) file_get_contents( $root . '/podstudio-3d.php' ), $m );
$version = $m[1] ?? '0.0.0';

$include = array( 'podstudio-3d.php', 'uninstall.php', 'readme.txt', 'includes', 'admin', 'assets/build', 'languages', 'studio/src', 'studio/scripts', 'studio/package.json', 'studio/package-lock.json', 'studio/tsconfig.json', 'studio/vite.config.ts' );
$exclude = '#(^|/)(node_modules|\.git|\.DS_Store)(/|$)|\.test\.ts$|languages/[a-z]{2}_[A-Z]{2}\.json$#';
// Note: the development AI simulator ships but only registers on local development sites (Registry).

@mkdir( dirname( $root ) . '/dist' );
$zip_path = dirname( $root ) . "/dist/podstudio-3d-$version.zip";
$zip      = new ZipArchive();
$zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE );
$count = 0;
foreach ( $include as $entry ) {
	$path = "$root/$entry";
	if ( ! file_exists( $path ) ) {
		continue;
	}
	$files = is_dir( $path ) ? new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS ) ) : array( new SplFileInfo( $path ) );
	foreach ( $files as $file ) {
		$rel = str_replace( '\\', '/', substr( $file->getPathname(), strlen( $root ) + 1 ) );
		if ( preg_match( $exclude, $rel ) ) {
			continue;
		}
		$zip->addFile( $file->getPathname(), "podstudio-3d/$rel" );
		$count++;
	}
}
$zip->close();
printf( "%s\n%d files, %s KB, sha256 %s\n", $zip_path, $count, number_format( filesize( $zip_path ) / 1024 ), hash_file( 'sha256', $zip_path ) );
