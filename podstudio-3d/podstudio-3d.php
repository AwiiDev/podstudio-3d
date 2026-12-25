<?php
/**
 * Plugin Name:       PODStudio 3D
 * Plugin URI:        https://awiidev.site/docs/podstudio-3d
 * Description:       2D/3D product customization studio and print-on-demand production workflow for WooCommerce. 100% free, offered by AwiiDev: if someone sold it to you, the official version is free at awiidev.site.
 * Version:           0.2.0
 * Requires at least: 6.5
 * Requires PHP:      8.2
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.6
 * Author:            AwiiDev
 * Author URI:        https://awiidev.site
 * Text Domain:       podstudio-3d
 * Domain Path:       /languages
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package PODStudio
 */

defined( 'ABSPATH' ) || exit;

define( 'PODSTUDIO_VERSION', '0.2.0' );
define( 'PODSTUDIO_FILE', __FILE__ );
define( 'PODSTUDIO_DIR', plugin_dir_path( __FILE__ ) );
define( 'PODSTUDIO_URL', plugin_dir_url( __FILE__ ) );

require_once PODSTUDIO_DIR . 'includes/Autoloader.php';
\PODStudio\Autoloader::register();

register_activation_hook( __FILE__, array( \PODStudio\Install\Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \PODStudio\Install\Installer::class, 'deactivate' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action( 'plugins_loaded', array( \PODStudio\Plugin::class, 'boot' ), 20 );
