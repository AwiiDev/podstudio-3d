<?php
/**
 * Custom fonts: Google Fonts imported and self-hosted (no request to Google from customers' browsers),
 * or font files uploaded by the merchant. Fonts must be public to be drawn by browsers, so they live in
 * uploads/podstudio-fonts/, separate from private customer files.
 *
 * @package PODStudio
 */

namespace PODStudio\Fonts;

use PODStudio\Admin\AdminMenu;
use PODStudio\Security\Capabilities;
use PODStudio\Support\AuditLog;
use PODStudio\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class Fonts {

	public const OPTION   = 'podstudio_fonts';
	private const CATALOG = 'podstudio_google_fonts_catalog';
	private const MAGIC   = array(
		'woff2' => 'wOF2',
		'woff'  => 'wOFF',
		'ttf'   => "\x00\x01\x00\x00",
		'otf'   => 'OTTO',
	);

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 20 );
		add_action( 'admin_post_podstudio_font_google', array( $this, 'import_google' ) );
		add_action( 'admin_post_podstudio_font_upload', array( $this, 'upload' ) );
		add_action( 'admin_post_podstudio_font_delete', array( $this, 'delete' ) );
	}

	/**
	 * @return array<int, array{family:string, slug:string, source:string, css:string}>
	 */
	public static function custom(): array {
		$v = get_option( self::OPTION, array() );
		return is_array( $v ) ? array_values( $v ) : array();
	}

	/**
	 * Every font family a design may use: bundled + custom.
	 *
	 * @return string[]
	 */
	public static function allowed(): array {
		return array_merge( Settings::FONTS, array_column( self::custom(), 'family' ) );
	}

	public function menu(): void {
		add_submenu_page( AdminMenu::SLUG, __( 'Fonts', 'podstudio-3d' ), __( 'Fonts', 'podstudio-3d' ), Capabilities::MANAGE, AdminMenu::SLUG . '-fonts', array( $this, 'page' ) );
	}

	public function page(): void {
		$msg = get_transient( 'podstudio_font_msg_' . get_current_user_id() );
		if ( $msg ) {
			delete_transient( 'podstudio_font_msg_' . get_current_user_id() );
			printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $msg[0] ), esc_html( $msg[1] ) );
		}
		$catalog = self::catalog();
		?>
		<div class="wrap podstudio-admin">
			<h1><?php esc_html_e( 'Fonts', 'podstudio-3d' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Fonts offered to customers in the studio, in addition to the 8 bundled ones. Imported fonts are stored on your site: customers\' browsers never contact Google.', 'podstudio-3d' ); ?></p>
			<div class="podstudio-columns">
				<div class="podstudio-panel">
					<h2><?php esc_html_e( 'Import from Google Fonts', 'podstudio-3d' ); ?></h2>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="podstudio_font_google" />
						<?php wp_nonce_field( 'podstudio_font_google' ); ?>
						<input type="text" name="family" list="podstudio-gf" class="regular-text" placeholder="Montserrat, Anton, Dancing Script…" required />
						<datalist id="podstudio-gf">
							<?php foreach ( $catalog as $family ) : ?>
								<option value="<?php echo esc_attr( $family ); ?>"></option>
							<?php endforeach; ?>
						</datalist>
						<button class="button button-primary"><?php esc_html_e( 'Import', 'podstudio-3d' ); ?></button>
						<p class="description">
							<?php
							/* translators: %d: number of families */
							echo esc_html( $catalog ? sprintf( __( '%d families available. Google Fonts are published under open licences (mostly SIL OFL) that allow commercial use.', 'podstudio-3d' ), count( $catalog ) ) : __( 'Type the exact family name as shown on fonts.google.com.', 'podstudio-3d' ) );
							?>
						</p>
					</form>
				</div>
				<div class="podstudio-panel">
					<h2><?php esc_html_e( 'Upload a font file', 'podstudio-3d' ); ?></h2>
					<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="podstudio_font_upload" />
						<?php wp_nonce_field( 'podstudio_font_upload' ); ?>
						<p><input type="text" name="family" class="regular-text" placeholder="<?php esc_attr_e( 'Family name', 'podstudio-3d' ); ?>" required /></p>
						<p><label><?php esc_html_e( 'Regular', 'podstudio-3d' ); ?> <input type="file" name="regular" accept=".woff2,.woff,.ttf,.otf" required /></label></p>
						<p><label><?php esc_html_e( 'Bold (optional)', 'podstudio-3d' ); ?> <input type="file" name="bold" accept=".woff2,.woff,.ttf,.otf" /></label></p>
						<p><label><input type="checkbox" name="licence" value="1" required /> <?php esc_html_e( 'I hold a licence that allows embedding this font on my website and using it on products I sell.', 'podstudio-3d' ); ?></label></p>
						<button class="button button-primary"><?php esc_html_e( 'Upload', 'podstudio-3d' ); ?></button>
					</form>
				</div>
			</div>
			<div class="podstudio-panel">
				<h2><?php esc_html_e( 'Your fonts', 'podstudio-3d' ); ?></h2>
				<?php if ( ! self::custom() ) : ?>
					<p><?php esc_html_e( 'No custom fonts yet.', 'podstudio-3d' ); ?></p>
				<?php else : ?>
					<table class="widefat striped">
						<tbody>
						<?php foreach ( self::custom() as $font ) : ?>
							<tr>
								<td><link rel="stylesheet" href="<?php echo esc_url( $font['css'] ); ?>" /><span style="font-family:'<?php echo esc_attr( $font['family'] ); ?>';font-size:22px"><?php echo esc_html( $font['family'] ); ?> — Aa Bb 123</span></td>
								<td><?php echo esc_html( 'google' === $font['source'] ? 'Google Fonts' : __( 'Uploaded', 'podstudio-3d' ) ); ?></td>
								<td><a class="button-link-delete" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=podstudio_font_delete&slug=' . $font['slug'] ), 'podstudio_font_delete' ) ); ?>"><?php esc_html_e( 'Delete', 'podstudio-3d' ); ?></a></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Google Fonts family names (cached for a week). Empty when the catalogue cannot be fetched.
	 *
	 * @return string[]
	 */
	public static function catalog(): array {
		$cached = get_transient( self::CATALOG );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$families = array();
		$resp     = wp_safe_remote_get( 'https://fonts.google.com/metadata/fonts', array( 'timeout' => 15 ) );
		if ( ! is_wp_error( $resp ) && 200 === (int) wp_remote_retrieve_response_code( $resp ) ) {
			$json = json_decode( preg_replace( '/^\)\]\}\'\s*/', '', (string) wp_remote_retrieve_body( $resp ) ), true );
			foreach ( (array) ( $json['familyMetadataList'] ?? array() ) as $f ) {
				if ( ! empty( $f['family'] ) ) {
					$families[] = (string) $f['family'];
				}
			}
			sort( $families );
		}
		// A failure is only cached briefly, so a transient network error does not hide the catalogue for long.
		set_transient( self::CATALOG, $families, $families ? WEEK_IN_SECONDS : 10 * MINUTE_IN_SECONDS );
		return $families;
	}

	public function import_google(): void {
		$this->guard( 'podstudio_font_google' );
		$family = trim( sanitize_text_field( wp_unslash( $_POST['family'] ?? '' ) ) );
		if ( ! preg_match( '/^[A-Za-z0-9 ]{2,60}$/', $family ) ) {
			$this->back( 'error', __( 'Invalid font family name.', 'podstudio-3d' ) );
		}
		$query = str_replace( ' ', '+', $family );
		$css   = '';
		// Not every family has bold or italic: try the richest variant set first.
		foreach ( array( ':ital,wght@0,400;0,700;1,400', ':wght@400;700', '' ) as $axes ) {
			$resp = wp_safe_remote_get(
				'https://fonts.googleapis.com/css2?family=' . $query . $axes . '&display=swap',
				array(
					'timeout'    => 20,
					// A modern browser user agent makes Google serve WOFF2.
					'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
				)
			);
			if ( ! is_wp_error( $resp ) && 200 === (int) wp_remote_retrieve_response_code( $resp ) ) {
				$css = (string) wp_remote_retrieve_body( $resp );
				break;
			}
		}
		if ( '' === $css || ! preg_match_all( '#url\((https://fonts\.gstatic\.com/[^)\s]+\.woff2)\)#', $css, $m ) ) {
			$this->back( 'error', __( 'This family was not found on Google Fonts.', 'podstudio-3d' ) );
		}
		$slug = sanitize_title( $family );
		$dir  = self::dir( $slug );
		foreach ( array_unique( $m[1] ) as $i => $url ) {
			$file = wp_safe_remote_get( $url, array( 'timeout' => 30, 'limit_response_size' => 2 * MB_IN_BYTES ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			$body = is_wp_error( $file ) ? '' : (string) wp_remote_retrieve_body( $file );
			if ( 'wOF2' !== substr( $body, 0, 4 ) ) {
				$this->back( 'error', __( 'A font file could not be downloaded. Please try again.', 'podstudio-3d' ) );
			}
			file_put_contents( $dir['path'] . "/$i.woff2", $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$css = str_replace( $url, $dir['url'] . "/$i.woff2", $css );
		}
		// Keep only @font-face rules, with the family renamed exactly as stored.
		file_put_contents( $dir['path'] . '/font.css', preg_replace( '#/\*.*?\*/#s', '', $css ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$this->save_font( $family, $slug, 'google', $dir['url'] . '/font.css' );
		/* translators: %s: font family */
		$this->back( 'success', sprintf( __( '%s imported.', 'podstudio-3d' ), $family ) );
	}

	public function upload(): void {
		$this->guard( 'podstudio_font_upload' );
		$family = trim( sanitize_text_field( wp_unslash( $_POST['family'] ?? '' ) ) );
		if ( ! preg_match( '/^[A-Za-z0-9 _-]{2,60}$/', $family ) || empty( $_POST['licence'] ) ) {
			$this->back( 'error', __( 'Enter a family name (letters, digits, spaces) and confirm the licence.', 'podstudio-3d' ) );
		}
		$slug  = sanitize_title( $family );
		$dir   = self::dir( $slug );
		$rules = '';
		foreach ( array( 'regular' => 400, 'bold' => 700 ) as $field => $weight ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			$file = $_FILES[ $field ] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( ! is_array( $file ) || UPLOAD_ERR_NO_FILE === (int) $file['error'] ) {
				continue;
			}
			$ext = strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
			if ( UPLOAD_ERR_OK !== (int) $file['error'] || ! isset( self::MAGIC[ $ext ] ) || ! is_uploaded_file( (string) $file['tmp_name'] ) || (int) $file['size'] > 10 * MB_IN_BYTES ) {
				$this->back( 'error', __( 'Only WOFF2, WOFF, TTF and OTF files up to 10 MB are accepted.', 'podstudio-3d' ) );
			}
			$head = (string) file_get_contents( (string) $file['tmp_name'], false, null, 0, 4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( self::MAGIC[ $ext ] !== $head ) {
				$this->back( 'error', __( 'This file is not a valid font.', 'podstudio-3d' ) );
			}
			move_uploaded_file( (string) $file['tmp_name'], $dir['path'] . "/$field.$ext" );
			$format = array( 'woff2' => 'woff2', 'woff' => 'woff', 'ttf' => 'truetype', 'otf' => 'opentype' )[ $ext ];
			$rules .= sprintf( "@font-face{font-family:'%s';font-style:normal;font-weight:%d;font-display:swap;src:url('%s') format('%s');}\n", $family, $weight, esc_url_raw( $dir['url'] . "/$field.$ext" ), $format );
		}
		if ( '' === $rules ) {
			$this->back( 'error', __( 'No valid file was received.', 'podstudio-3d' ) );
		}
		file_put_contents( $dir['path'] . '/font.css', $rules ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$this->save_font( $family, $slug, 'upload', $dir['url'] . '/font.css' );
		/* translators: %s: font family */
		$this->back( 'success', sprintf( __( '%s added.', 'podstudio-3d' ), $family ) );
	}

	public function delete(): void {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'podstudio-3d' ), 403 );
		}
		check_admin_referer( 'podstudio_font_delete' );
		$slug  = sanitize_title( wp_unslash( $_GET['slug'] ?? '' ) );
		$fonts = array_values( array_filter( self::custom(), static fn( $f ) => $f['slug'] !== $slug ) );
		update_option( self::OPTION, $fonts, false );
		$dir = self::dir( $slug );
		foreach ( (array) glob( $dir['path'] . '/*' ) as $file ) {
			wp_delete_file( (string) $file );
		}
		@rmdir( $dir['path'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		AuditLog::record( 'font_deleted', 'font', $slug );
		$this->back( 'success', __( 'Font deleted. Existing designs that use it keep rendering with a fallback.', 'podstudio-3d' ) );
	}

	private function save_font( string $family, string $slug, string $source, string $css ): void {
		$fonts = array_values( array_filter( self::custom(), static fn( $f ) => $f['slug'] !== $slug && $f['family'] !== $family ) );
		if ( in_array( $family, Settings::FONTS, true ) ) {
			return; // Already bundled.
		}
		$fonts[] = array(
			'family' => $family,
			'slug'   => $slug,
			'source' => $source,
			'css'    => $css,
		);
		update_option( self::OPTION, $fonts, false );
		AuditLog::record( 'font_added', 'font', $slug, array( 'source' => $source ) );
	}

	/**
	 * @return array{path:string, url:string}
	 */
	private static function dir( string $slug ): array {
		$up   = wp_upload_dir( null, false );
		$path = trailingslashit( $up['basedir'] ) . 'podstudio-fonts/' . $slug;
		wp_mkdir_p( $path );
		return array(
			'path' => $path,
			'url'  => set_url_scheme( trailingslashit( $up['baseurl'] ) . 'podstudio-fonts/' . $slug ),
		);
	}

	private function guard( string $nonce ): void {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'podstudio-3d' ), 403 );
		}
		check_admin_referer( $nonce );
	}

	private function back( string $type, string $message ): void {
		set_transient( 'podstudio_font_msg_' . get_current_user_id(), array( $type, $message ), 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . AdminMenu::SLUG . '-fonts' ) );
		exit;
	}
}
