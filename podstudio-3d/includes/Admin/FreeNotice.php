<?php
/**
 * "100% free" notice: shown after installation until dismissed, always on the PODStudio dashboard,
 * plus Documentation / Source code links on the Plugins screen.
 *
 * The plugin is GPL: this notice cannot forbid resale, it tells merchants that the official
 * version is free and where to get it.
 *
 * @package PODStudio
 */

namespace PODStudio\Admin;

use PODStudio\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

final class FreeNotice {

	public const DOCS   = 'https://awiidev.site/docs/podstudio-3d';
	public const SOURCE = 'https://github.com/AwiiDev/podstudio-3d';
	public const SITE   = 'https://awiidev.site';

	private const DISMISSED = 'podstudio_free_notice_dismissed';

	public function register(): void {
		add_action( 'admin_notices', array( $this, 'maybe_show' ) );
		add_action( 'admin_post_podstudio_dismiss_free_notice', array( $this, 'dismiss' ) );
		add_filter( 'plugin_row_meta', array( $this, 'row_meta' ), 10, 2 );
	}

	public function maybe_show(): void {
		if ( ! current_user_can( 'activate_plugins' ) && ! Capabilities::current_user_can_manage() ) {
			return;
		}
		if ( get_user_meta( get_current_user_id(), self::DISMISSED, true ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		// The dashboard prints the notice itself.
		if ( $screen && 'toplevel_page_' . AdminMenu::SLUG === $screen->id ) {
			return;
		}
		echo '<div class="notice notice-info podstudio-free">';
		self::render( true );
		echo '</div>';
	}

	/**
	 * Prints the notice body (also used inside the PODStudio dashboard).
	 */
	public static function render( bool $dismissible = false ): void {
		?>
		<p><strong><?php esc_html_e( 'PODStudio 3D is 100% free.', 'podstudio-3d' ); ?></strong>
			<?php esc_html_e( 'It is offered by AwiiDev and is not for sale: if someone charged you for it, you paid for a free product. The official version, the source code and the documentation are free here:', 'podstudio-3d' ); ?></p>
		<p>
			<a class="button button-primary" href="<?php echo esc_url( self::DOCS ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Documentation', 'podstudio-3d' ); ?></a>
			<a class="button" href="<?php echo esc_url( self::SOURCE ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Source code', 'podstudio-3d' ); ?></a>
			<a class="button-link" href="<?php echo esc_url( self::SITE ); ?>" target="_blank" rel="noopener">awiidev.site</a>
			<?php if ( $dismissible ) : ?>
				&nbsp;·&nbsp;<a class="button-link" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=podstudio_dismiss_free_notice' ), 'podstudio_dismiss_free_notice' ) ); ?>"><?php esc_html_e( 'Hide this message', 'podstudio-3d' ); ?></a>
			<?php endif; ?>
		</p>
		<?php
	}

	public function dismiss(): void {
		check_admin_referer( 'podstudio_dismiss_free_notice' );
		update_user_meta( get_current_user_id(), self::DISMISSED, 1 );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * @param string[] $links
	 * @return string[]
	 */
	public function row_meta( array $links, string $file ): array {
		if ( plugin_basename( PODSTUDIO_FILE ) !== $file ) {
			return $links;
		}
		$links[] = '<a href="' . esc_url( self::DOCS ) . '" target="_blank" rel="noopener">' . esc_html__( 'Documentation', 'podstudio-3d' ) . '</a>';
		$links[] = '<a href="' . esc_url( self::SOURCE ) . '" target="_blank" rel="noopener">' . esc_html__( 'Source code', 'podstudio-3d' ) . '</a>';
		$links[] = '<strong>' . esc_html__( '100% free', 'podstudio-3d' ) . '</strong>';
		return $links;
	}
}
