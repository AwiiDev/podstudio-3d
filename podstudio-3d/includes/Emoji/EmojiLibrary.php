<?php
/**
 * Emoji library: Microsoft Fluent Emoji (MIT licence) in two styles, installed on the merchant's site
 * from the npm registry and served from the uploads folder (customers' browsers contact no third party).
 *
 * - 3D: shaded, colourful 256 px pictures (one per emoji, skin tone variants left out);
 * - flat: vector drawings, sharp at any print size.
 *
 * @package PODStudio
 */

namespace PODStudio\Emoji;

use PODStudio\Admin\AdminMenu;
use PODStudio\Security\Capabilities;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

final class EmojiLibrary {

	public const OPTION   = 'podstudio_emoji';
	public const PACKAGES = array(
		'3d'   => '@lobehub/fluent-emoji-3d',
		'flat' => '@iconify-json/fluent-emoji-flat',
	);
	private const SKIN_TONES = array( '1f3fb', '1f3fc', '1f3fd', '1f3fe', '1f3ff' );

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 21 );
		add_action( 'admin_post_podstudio_emoji_install', array( $this, 'handle_install' ) );
		add_action( 'admin_post_podstudio_emoji_remove', array( $this, 'handle_remove' ) );
	}

	/**
	 * @return array{path:string, url:string}
	 */
	public static function dir(): array {
		$up = wp_upload_dir( null, false );
		return array(
			'path' => trailingslashit( $up['basedir'] ) . 'podstudio-emoji',
			'url'  => set_url_scheme( trailingslashit( $up['baseurl'] ) . 'podstudio-emoji' ),
		);
	}

	/**
	 * Installed library details, or null.
	 *
	 * @return array{count:int, versions:array<string,string>, installed_at:int}|null
	 */
	public static function installed(): ?array {
		$info = get_option( self::OPTION );
		return is_array( $info ) && is_file( self::dir()['path'] . '/manifest.json' ) ? $info : null;
	}

	/**
	 * What the studio needs to load the library (null when not installed).
	 *
	 * @return array{base:string, manifest:string}|null
	 */
	public static function boot(): ?array {
		$info = self::installed();
		if ( ! $info ) {
			return null;
		}
		$d = self::dir();
		return array(
			'base'     => $d['url'],
			'manifest' => $d['url'] . '/manifest.json?v=' . (int) $info['installed_at'],
		);
	}

	public function menu(): void {
		add_submenu_page( AdminMenu::SLUG, __( 'Emojis', 'podstudio-3d' ), __( 'Emojis', 'podstudio-3d' ), Capabilities::MANAGE, AdminMenu::SLUG . '-emoji', array( $this, 'page' ) );
	}

	public function page(): void {
		$msg = get_transient( 'podstudio_emoji_msg_' . get_current_user_id() );
		if ( $msg ) {
			delete_transient( 'podstudio_emoji_msg_' . get_current_user_id() );
			printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $msg[0] ), esc_html( $msg[1] ) );
		}
		$info = self::installed();
		?>
		<div class="wrap podstudio-admin">
			<h1><?php esc_html_e( 'Emojis', 'podstudio-3d' ); ?></h1>
			<div class="podstudio-panel">
				<p><?php esc_html_e( 'Offers customers the Fluent Emoji collection by Microsoft: about 1,600 emojis in 3D (shaded, colourful pictures) and in flat vector style (sharp at any print size). Published under the MIT licence, which allows use on products you sell.', 'podstudio-3d' ); ?></p>
				<p class="description"><?php esc_html_e( 'The files (about 25 MB) are downloaded once from the npm registry, checked against their published fingerprint and stored in your uploads folder.', 'podstudio-3d' ); ?></p>
				<?php if ( $info ) : ?>
					<p><strong>
						<?php
						/* translators: 1: number of emojis, 2: date */
						echo esc_html( sprintf( __( '%1$d emojis installed on %2$s.', 'podstudio-3d' ), (int) $info['count'], wp_date( get_option( 'date_format' ), (int) $info['installed_at'] ) ) );
						?>
					</strong></p>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block">
					<input type="hidden" name="action" value="podstudio_emoji_install" />
					<?php wp_nonce_field( 'podstudio_emoji_install' ); ?>
					<button class="button button-primary"><?php echo esc_html( $info ? __( 'Update the library', 'podstudio-3d' ) : __( 'Install the emoji library', 'podstudio-3d' ) ); ?></button>
				</form>
				<?php if ( $info ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-left:8px">
						<input type="hidden" name="action" value="podstudio_emoji_remove" />
						<?php wp_nonce_field( 'podstudio_emoji_remove' ); ?>
						<button class="button-link button-link-delete"><?php esc_html_e( 'Remove', 'podstudio-3d' ); ?></button>
					</form>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	public function handle_install(): void {
		$this->guard( 'podstudio_emoji_install' );
		try {
			$count = self::install();
			/* translators: %d: number of emojis */
			$this->back( 'success', sprintf( __( '%d emojis installed. They are now available in the studio (Elements → Emojis).', 'podstudio-3d' ), $count ) );
		} catch ( RuntimeException $e ) {
			$this->back( 'error', $e->getMessage() );
		}
	}

	public function handle_remove(): void {
		$this->guard( 'podstudio_emoji_remove' );
		self::rrmdir( self::dir()['path'] );
		delete_option( self::OPTION );
		$this->back( 'success', __( 'Emoji library removed.', 'podstudio-3d' ) );
	}

	/**
	 * Downloads both packages, keeps what the studio uses and writes the manifest.
	 *
	 * @return int Number of emojis.
	 * @throws RuntimeException With a user-safe message.
	 */
	public static function install(): int {
		if ( ! class_exists( '\PharData' ) ) {
			throw new RuntimeException( __( 'The PHP Phar extension is required to unpack the library.', 'podstudio-3d' ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 600 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- large download.
		}
		$work = trailingslashit( get_temp_dir() ) . 'podstudio-emoji-' . wp_generate_password( 8, false );
		wp_mkdir_p( $work );
		try {
			$versions = array();
			$roots    = array();
			foreach ( self::PACKAGES as $key => $package ) {
				[ $roots[ $key ], $versions[ $package ] ] = self::fetch_package( $package, "$work/$key" );
			}
			$count = self::build( $roots['3d'], $roots['flat'] );
		} finally {
			self::rrmdir( $work );
		}
		update_option(
			self::OPTION,
			array(
				'count'        => $count,
				'versions'     => $versions,
				'installed_at' => time(),
			),
			false
		);
		return $count;
	}

	/**
	 * Downloads the latest version of an npm package, checks its integrity and unpacks it.
	 *
	 * @return array{0:string, 1:string} Unpacked package folder, version.
	 * @throws RuntimeException With a user-safe message.
	 */
	private static function fetch_package( string $package, string $dir ): array {
		$fail = __( 'The emoji library could not be downloaded. Please try again later.', 'podstudio-3d' );
		$meta = wp_safe_remote_get( 'https://registry.npmjs.org/' . str_replace( '/', '%2F', $package ) . '/latest', array( 'timeout' => 30 ) );
		$info = is_wp_error( $meta ) ? null : json_decode( (string) wp_remote_retrieve_body( $meta ), true );
		$url  = (string) ( $info['dist']['tarball'] ?? '' );
		$sri  = (string) ( $info['dist']['integrity'] ?? '' );
		if ( 0 !== strpos( $url, 'https://registry.npmjs.org/' ) || 0 !== strpos( $sri, 'sha512-' ) ) {
			throw new RuntimeException( $fail ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
		wp_mkdir_p( $dir );
		$tgz  = "$dir/package.tgz";
		$resp = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 300,
				'stream'              => true,
				'filename'            => $tgz,
				'limit_response_size' => 120 * MB_IN_BYTES,
			)
		);
		if ( is_wp_error( $resp ) || 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) {
			throw new RuntimeException( $fail ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
		// The registry publishes a SHA-512 of every tarball: anything else is refused.
		if ( ! hash_equals( substr( $sri, 7 ), base64_encode( (string) hash_file( 'sha512', $tgz, true ) ) ) ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			throw new RuntimeException( __( 'The downloaded emoji library failed its integrity check.', 'podstudio-3d' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
		try {
			$phar = new \PharData( $tgz );
			$phar->extractTo( $dir, null, true );
		} catch ( \Exception $e ) {
			throw new RuntimeException( $fail ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
		return array( "$dir/package", (string) ( $info['version'] ?? '' ) );
	}

	/**
	 * Writes the library: 3d/<codepoints>.webp, flat/<category>.json (SVG bodies) and manifest.json.
	 *
	 * Manifest: { categories: [name], size: 32, emojis: [[name, category index, codepoints or ""]] }.
	 */
	private static function build( string $root3d, string $rootFlat ): int {
		$icons = json_decode( (string) file_get_contents( "$rootFlat/icons.json" ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$meta  = json_decode( (string) file_get_contents( "$rootFlat/metadata.json" ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$chars = json_decode( (string) file_get_contents( "$rootFlat/chars.json" ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_array( $icons['icons'] ?? null ) || ! is_array( $meta['categories'] ?? null ) || ! is_array( $chars ) ) {
			throw new RuntimeException( __( 'The emoji library has an unexpected format.', 'podstudio-3d' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
		$codepoints = array();
		foreach ( $chars as $cp => $name ) {
			$codepoints[ $name ] ??= (string) $cp;
		}

		$out = self::dir()['path'];
		self::rrmdir( $out );
		wp_mkdir_p( "$out/3d" );
		wp_mkdir_p( "$out/flat" );

		$categories = array();
		$emojis     = array();
		foreach ( $meta['categories'] as $category => $names ) {
			$index = count( $categories );
			$flat  = array();
			foreach ( (array) $names as $name ) {
				if ( ! is_string( $name ) || ! preg_match( '/^[a-z0-9-]{1,80}$/', $name ) || ! isset( $icons['icons'][ $name ]['body'] ) ) {
					continue;
				}
				$cp = $codepoints[ $name ] ?? '';
				// One entry per emoji: skin tone variants would multiply the people category by six.
				if ( '' !== $cp && str_replace( self::SKIN_TONES, '', $cp ) !== $cp ) {
					continue;
				}
				$flat[ $name ] = (string) $icons['icons'][ $name ]['body'];
				// The 3D files spell some code points with or without the presentation selector (fe0f).
				$file = '';
				if ( '' !== $cp && preg_match( '/^[0-9a-f-]{2,80}$/', $cp ) ) {
					foreach ( array_unique( array( $cp, $cp . '-fe0f', str_replace( '-fe0f', '', $cp ), preg_replace( '/^([0-9a-f]+)/', '$1-fe0f', $cp ) ) ) as $candidate ) {
						if ( is_file( "$root3d/assets/$candidate.webp" ) ) {
							$file = $candidate;
							copy( "$root3d/assets/$file.webp", "$out/3d/$file.webp" );
							break;
						}
					}
				}
				$emojis[] = array( $name, $index, $file );
			}
			if ( $flat ) {
				$categories[] = (string) $category;
				file_put_contents( "$out/flat/$index.json", wp_json_encode( $flat ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
		$size = (int) ( $icons['width'] ?? 32 );
		file_put_contents( // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			"$out/manifest.json",
			wp_json_encode(
				array(
					'categories' => $categories,
					'size'       => $size > 0 ? $size : 32,
					'emojis'     => $emojis,
				)
			)
		);
		// The folder only holds pictures and JSON: forbid running anything there.
		file_put_contents( "$out/.htaccess", "Options -Indexes\n<FilesMatch \"\\.(php|phtml|phar)$\">\nRequire all denied\n</FilesMatch>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		return count( $emojis );
	}

	private static function rrmdir( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$items = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $items as $item ) {
			$item->isDir() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}

	private function guard( string $nonce ): void {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'podstudio-3d' ), 403 );
		}
		check_admin_referer( $nonce );
	}

	private function back( string $type, string $message ): void {
		set_transient( 'podstudio_emoji_msg_' . get_current_user_id(), array( $type, $message ), 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . AdminMenu::SLUG . '-emoji' ) );
		exit;
	}
}
