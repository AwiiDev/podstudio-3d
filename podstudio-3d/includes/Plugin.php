<?php
/**
 * Plugin bootstrap: wires every module once WordPress and WooCommerce are loaded.
 *
 * @package PODStudio
 */

namespace PODStudio;

use PODStudio\Admin\AdminMenu;
use PODStudio\Admin\OrderAdmin;
use PODStudio\Admin\ProductSettings;
use PODStudio\Frontend\StudioLoader;
use PODStudio\Install\Installer;
use PODStudio\License\LicenseManager;
use PODStudio\Production\ProductionQueue;
use PODStudio\Rest\RestRoutes;
use PODStudio\Storage\Cleanup;
use PODStudio\Woo\CartIntegration;
use PODStudio\Woo\OrderIntegration;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	private static bool $booted = false;

	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		add_action(
			'init',
			static function () {
				load_plugin_textdomain( 'podstudio-3d', false, dirname( plugin_basename( PODSTUDIO_FILE ) ) . '/languages' );
			}
		);

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( self::class, 'missing_woocommerce_notice' ) );
			return;
		}

		Installer::maybe_upgrade();

		$license = LicenseManager::instance();
		$license->register();
		( new \PODStudio\License\Updater( $license ) )->register();

		( new RestRoutes() )->register();
		( new \PODStudio\AI\AiService() )->register();
		( new \PODStudio\AI\AiRest() )->register();
		( new \PODStudio\Templates\Templates() )->register();
		( new \PODStudio\Fonts\Fonts() )->register();
		( new \PODStudio\Emoji\EmojiLibrary() )->register();
		( new \PODStudio\Admin\ViewSheetController() )->register();
		( new ProductSettings() )->register();
		( new CartIntegration() )->register();
		( new OrderIntegration() )->register();
		( new ProductionQueue() )->register();
		( new Cleanup() )->register();

		if ( is_admin() ) {
			( new AdminMenu( $license ) )->register();
			( new \PODStudio\Admin\FreeNotice() )->register();
			( new OrderAdmin() )->register();
		} else {
			( new StudioLoader( $license ) )->register();
		}
	}

	public static function missing_woocommerce_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'PODStudio 3D requires WooCommerce to be installed and active.', 'podstudio-3d' ) . '</p></div>';
	}
}
