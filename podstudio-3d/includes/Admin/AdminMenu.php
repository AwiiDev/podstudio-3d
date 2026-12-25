<?php
/**
 * Admin screens: dashboard, designs, settings (incl. licence and diagnostics).
 *
 * @package PODStudio
 */

namespace PODStudio\Admin;

use PODStudio\Designs\DesignRepository;
use PODStudio\License\LicenseManager;
use PODStudio\Security\Capabilities;
use PODStudio\Storage\FileStore;
use PODStudio\Support\AuditLog;
use PODStudio\Support\Db;
use PODStudio\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class AdminMenu {

	public const SLUG = 'podstudio';

	public function __construct( private LicenseManager $license ) {}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_podstudio_license', array( $this, 'handle_license' ) );
		add_action( 'admin_post_podstudio_design_action', array( $this, 'handle_design_action' ) );
		add_action( 'admin_notices', array( $this, 'license_notice' ) );
		( new Downloads() )->register();
		add_action( 'admin_post_podstudio_ai_test', array( AiSettingsPage::class, 'handle_test' ) );
		add_action( 'admin_post_' . TechniquesPage::ACTION, array( TechniquesPage::class, 'handle_save' ) );
	}

	public function menu(): void {
		add_menu_page( 'PODStudio 3D', 'PODStudio', Capabilities::MANAGE, self::SLUG, array( $this, 'dashboard' ), 'dashicons-art', 56 );
		add_submenu_page( self::SLUG, __( 'Dashboard', 'podstudio-3d' ), __( 'Dashboard', 'podstudio-3d' ), Capabilities::MANAGE, self::SLUG, array( $this, 'dashboard' ) );
		add_submenu_page( self::SLUG, __( 'Designs', 'podstudio-3d' ), __( 'Designs', 'podstudio-3d' ), Capabilities::MANAGE, self::SLUG . '-designs', array( $this, 'designs' ) );
		add_submenu_page( self::SLUG, __( 'Settings', 'podstudio-3d' ), __( 'Settings', 'podstudio-3d' ), Capabilities::MANAGE, self::SLUG . '-settings', array( $this, 'settings' ) );
	}

	public function register_settings(): void {
		register_setting(
			'podstudio_settings',
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
			)
		);
		register_setting(
			'podstudio_ai',
			\PODStudio\AI\AiSettings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( \PODStudio\AI\AiSettings::class, 'sanitize' ),
			)
		);
		// Keys must never be autoloaded on every page.
		add_action(
			'add_option_' . \PODStudio\AI\AiSettings::OPTION,
			static function () {
				global $wpdb;
				$wpdb->update( $wpdb->options, array( 'autoload' => 'off' ), array( 'option_name' => \PODStudio\AI\AiSettings::OPTION ) );
			}
		);
	}

	public function assets( string $hook ): void {
		if ( false === strpos( $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_style( 'podstudio-admin', PODSTUDIO_URL . 'admin/admin.css', array(), PODSTUDIO_VERSION );
	}

	public function license_notice(): void {
		if ( ! Capabilities::current_user_can_manage() ) {
			return;
		}
		$state = $this->license->state();
		if ( in_array( $state['state'], array( LicenseManager::STATE_ACTIVE, LicenseManager::STATE_DEVELOPMENT ), true ) ) {
			return;
		}
		$class = LicenseManager::STATE_GRACE === $state['state'] ? 'notice-warning' : 'notice-error';
		printf(
			'<div class="notice %1$s"><p><strong>PODStudio 3D:</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
			esc_attr( $class ),
			esc_html( $state['message'] ),
			esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-settings&tab=license' ) ),
			esc_html__( 'Manage licence', 'podstudio-3d' )
		);
	}

	public function dashboard(): void {
		global $wpdb;
		$designs = Db::designs();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$counts  = (array) $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM {$designs} GROUP BY status", OBJECT_K );
		$orders  = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT order_id) FROM {$designs} WHERE order_id > 0" );
		$week    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$designs} WHERE status = 'draft' AND created_at > %s", gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS ) ) );
		// phpcs:enable
		$n       = static fn( string $status ): int => isset( $counts[ $status ] ) ? (int) $counts[ $status ]->n : 0;
		$errors  = $this->production_errors();
		$license = $this->license->state();
		?>
		<div class="wrap podstudio-admin">
			<h1>PODStudio 3D</h1>
			<div class="podstudio-cards">
				<?php
				$this->card( __( 'Designs in progress', 'podstudio-3d' ), (string) $n( 'draft' ), sprintf( /* translators: %d: count */ __( '%d started this week', 'podstudio-3d' ), $week ) );
				$this->card( __( 'Added to cart (not ordered)', 'podstudio-3d' ), (string) $n( 'snapshot' ) );
				$this->card( __( 'Ordered designs', 'podstudio-3d' ), (string) $n( 'ordered' ), sprintf( /* translators: %d: count */ __( 'in %d orders', 'podstudio-3d' ), $orders ) );
				$this->card( __( 'Production errors', 'podstudio-3d' ), (string) count( $errors ), '', $errors ? 'is-error' : '' );
				$this->card( __( 'Licence', 'podstudio-3d' ), ucfirst( $license['state'] ), $license['message'], in_array( $license['state'], array( 'active', 'development' ), true ) ? '' : 'is-warning' );
				?>
			</div>

			<div class="podstudio-columns">
				<div class="podstudio-panel">
					<h2><?php esc_html_e( 'Production', 'podstudio-3d' ); ?></h2>
					<?php if ( ! $errors ) : ?>
						<p><?php esc_html_e( 'No production errors.', 'podstudio-3d' ); ?></p>
					<?php else : ?>
						<ul>
							<?php foreach ( $errors as $e ) : ?>
								<li><a href="<?php echo esc_url( $e['url'] ); ?>"><?php echo esc_html( $e['label'] ); ?></a> — <?php echo esc_html( $e['message'] ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
					<h3><?php esc_html_e( 'Print providers', 'podstudio-3d' ); ?></h3>
					<p><?php esc_html_e( 'Manual export (ZIP of print files + manifest) is available on each order. Automatic provider connectors are not part of this version.', 'podstudio-3d' ); ?></p>
				</div>
				<div class="podstudio-panel">
					<h2><?php esc_html_e( 'Recent activity', 'podstudio-3d' ); ?></h2>
					<?php $recent = AuditLog::recent( 12 ); ?>
					<?php if ( ! $recent ) : ?>
						<p><?php esc_html_e( 'No activity recorded yet.', 'podstudio-3d' ); ?></p>
					<?php else : ?>
						<table class="widefat striped">
							<tbody>
							<?php foreach ( $recent as $row ) : ?>
								<tr>
									<td><?php echo esc_html( wp_date( 'Y-m-d H:i', strtotime( $row['created_at'] . ' UTC' ) ) ); ?></td>
									<td><code><?php echo esc_html( $row['action'] ); ?></code></td>
									<td><?php echo esc_html( $row['object_id'] ? substr( $row['object_id'], 0, 8 ) : '' ); ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	private function card( string $label, string $value, string $hint = '', string $class = '' ): void {
		printf(
			'<div class="podstudio-card %4$s"><span class="podstudio-card__label">%1$s</span><span class="podstudio-card__value">%2$s</span><span class="podstudio-card__hint">%3$s</span></div>',
			esc_html( $label ),
			esc_html( $value ),
			esc_html( $hint ),
			esc_attr( $class )
		);
	}

	/**
	 * Orders (last 60 days, max 50) whose design lines failed production preparation.
	 *
	 * @return array<int, array{label:string, url:string, message:string}>
	 */
	private function production_errors(): array {
		global $wpdb;
		$designs = Db::designs();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$order_ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT order_id FROM {$designs} WHERE order_id > 0 AND updated_at > %s ORDER BY order_id DESC LIMIT 50", gmdate( 'Y-m-d H:i:s', time() - 60 * DAY_IN_SECONDS ) ) );
		$out       = array();
		foreach ( $order_ids as $order_id ) {
			$order = wc_get_order( (int) $order_id );
			if ( ! $order ) {
				continue;
			}
			foreach ( $order->get_items() as $item ) {
				$state = $item->get_meta( \PODStudio\Woo\OrderIntegration::META_PRODUCTION );
				if ( is_array( $state ) && 'error' === ( $state['status'] ?? '' ) ) {
					$out[] = array(
						/* translators: %s: order number */
						'label'   => sprintf( __( 'Order #%s', 'podstudio-3d' ), $order->get_order_number() ),
						'url'     => $order->get_edit_order_url(),
						'message' => implode( ' ', (array) ( $state['errors'] ?? array() ) ),
					);
				}
			}
		}
		return $out;
	}

	public function designs(): void {
		$uuid = isset( $_GET['design'] ) ? sanitize_text_field( wp_unslash( $_GET['design'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $uuid ) {
			( new DesignDetail() )->render( $uuid );
			return;
		}
		$table = new DesignsListTable();
		$table->prepare_items();
		?>
		<div class="wrap podstudio-admin">
			<h1><?php esc_html_e( 'Designs', 'podstudio-3d' ); ?></h1>
			<?php $table->views(); ?>
			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG . '-designs' ); ?>" />
				<?php $table->search_box( __( 'Search by design ID', 'podstudio-3d' ), 'podstudio-design' ); ?>
				<?php $table->display(); ?>
			</form>
		</div>
		<?php
	}

	public function handle_design_action(): void {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'podstudio-3d' ), 403 );
		}
		check_admin_referer( 'podstudio_design_action' );
		$uuid   = isset( $_POST['design'] ) ? sanitize_text_field( wp_unslash( $_POST['design'] ) ) : '';
		$action = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$design = DesignRepository::find_by_uuid( $uuid );
		if ( ! $design ) {
			wp_die( esc_html__( 'Design not found.', 'podstudio-3d' ), 404 );
		}
		if ( 'archive' === $action ) {
			DesignRepository::set_status( (int) $design['id'], DesignRepository::STATUS_ARCHIVED );
		} elseif ( 'delete' === $action ) {
			if ( (int) $design['order_id'] > 0 ) {
				wp_die( esc_html__( 'Designs linked to an order cannot be deleted from here.', 'podstudio-3d' ), 409 );
			}
			DesignRepository::delete( (int) $design['id'] );
		}
		AuditLog::record( 'design_' . $action, 'design', $uuid );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '-designs' ) );
		exit;
	}

	public function settings(): void {
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tabs = array(
			'general'     => __( 'General', 'podstudio-3d' ),
			'techniques'  => __( 'Techniques & prices', 'podstudio-3d' ),
			'ai'          => __( 'AI', 'podstudio-3d' ),
			'license'     => __( 'Licence', 'podstudio-3d' ),
			'diagnostics' => __( 'Diagnostics', 'podstudio-3d' ),
		);
		?>
		<div class="wrap podstudio-admin">
			<h1><?php esc_html_e( 'PODStudio settings', 'podstudio-3d' ); ?></h1>
			<nav class="nav-tab-wrapper">
				<?php foreach ( $tabs as $key => $label ) : ?>
					<a class="nav-tab <?php echo $tab === $key ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-settings&tab=' . $key ) ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php
			if ( 'ai' === $tab ) {
				( new AiSettingsPage() )->render();
			} elseif ( 'techniques' === $tab ) {
				( new TechniquesPage() )->render();
			} elseif ( 'license' === $tab ) {
				$this->license_tab();
			} elseif ( 'diagnostics' === $tab ) {
				$this->diagnostics_tab();
			} else {
				$this->general_tab();
			}
			?>
		</div>
		<?php
	}

	private function general_tab(): void {
		$s    = Settings::all();
		$name = static fn( string $k ): string => Settings::OPTION . '[' . $k . ']';
		?>
		<form method="post" action="options.php">
			<?php settings_fields( 'podstudio_settings' ); ?>
			<table class="form-table" role="presentation">
				<tr><th colspan="2"><h2><?php esc_html_e( 'Studio', 'podstudio-3d' ); ?></h2></th></tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Guest designs', 'podstudio-3d' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo esc_attr( $name( 'guest_designs' ) ); ?>" value="1" <?php checked( $s['guest_designs'] ); ?> /> <?php esc_html_e( 'Allow visitors without an account to create designs', 'podstudio-3d' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Theme', 'podstudio-3d' ); ?></th>
					<td>
						<select name="<?php echo esc_attr( $name( 'studio_theme' ) ); ?>">
							<option value="dark" <?php selected( $s['studio_theme'], 'dark' ); ?>><?php esc_html_e( 'Dark', 'podstudio-3d' ); ?></option>
							<option value="light" <?php selected( $s['studio_theme'], 'light' ); ?>><?php esc_html_e( 'Light', 'podstudio-3d' ); ?></option>
						</select>
						<input type="color" name="<?php echo esc_attr( $name( 'accent_color' ) ); ?>" value="<?php echo esc_attr( $s['accent_color'] ); ?>" aria-label="<?php esc_attr_e( 'Accent colour', 'podstudio-3d' ); ?>" />
					</td>
				</tr>
				<tr><th colspan="2"><h2><?php esc_html_e( 'Printing', 'podstudio-3d' ); ?></h2></th></tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Default print DPI', 'podstudio-3d' ); ?></th>
					<td><input type="number" min="72" max="1200" name="<?php echo esc_attr( $name( 'default_print_dpi' ) ); ?>" value="<?php echo esc_attr( (string) $s['default_print_dpi'] ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Low resolution', 'podstudio-3d' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo esc_attr( $name( 'block_low_dpi' ) ); ?>" value="1" <?php checked( $s['block_low_dpi'] ); ?> /> <?php esc_html_e( 'Block the add to cart when an image is below the minimum DPI (otherwise a warning is shown)', 'podstudio-3d' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Production', 'podstudio-3d' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo esc_attr( $name( 'auto_prepare_production' ) ); ?>" value="1" <?php checked( $s['auto_prepare_production'] ); ?> /> <?php esc_html_e( 'Check print files and build the production manifest when an order is paid', 'podstudio-3d' ); ?></label></td>
				</tr>
				<tr><th colspan="2"><h2><?php esc_html_e( 'Limits & storage', 'podstudio-3d' ); ?></h2></th></tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Max upload size (MB)', 'podstudio-3d' ); ?></th>
					<td><input type="number" min="1" max="100" name="<?php echo esc_attr( $name( 'max_upload_mb' ) ); ?>" value="<?php echo esc_attr( (string) $s['max_upload_mb'] ); ?>" />
					<p class="description"><?php /* translators: %s: size */ printf( esc_html__( 'The server currently accepts up to %s per request.', 'podstudio-3d' ), esc_html( size_format( wp_max_upload_size() ) ) ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Max image size (megapixels)', 'podstudio-3d' ); ?></th>
					<td><input type="number" min="1" max="150" name="<?php echo esc_attr( $name( 'max_upload_megapixels' ) ); ?>" value="<?php echo esc_attr( (string) $s['max_upload_megapixels'] ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Rate limits (per hour)', 'podstudio-3d' ); ?></th>
					<td>
						<label><?php esc_html_e( 'Uploads', 'podstudio-3d' ); ?> <input type="number" min="1" name="<?php echo esc_attr( $name( 'uploads_per_hour' ) ); ?>" value="<?php echo esc_attr( (string) $s['uploads_per_hour'] ); ?>" class="small-text" /></label>
						<label><?php esc_html_e( 'New designs', 'podstudio-3d' ); ?> <input type="number" min="1" name="<?php echo esc_attr( $name( 'designs_per_hour' ) ); ?>" value="<?php echo esc_attr( (string) $s['designs_per_hour'] ); ?>" class="small-text" /></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Keep unordered designs for (days)', 'podstudio-3d' ); ?></th>
					<td><input type="number" min="1" max="3650" name="<?php echo esc_attr( $name( 'draft_retention_days' ) ); ?>" value="<?php echo esc_attr( (string) $s['draft_retention_days'] ); ?>" />
					<p class="description"><?php esc_html_e( 'Drafts, abandoned cart designs and unused uploads are deleted after this delay. Ordered designs are kept.', 'podstudio-3d' ); ?></p></td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<?php
	}

	private function license_tab(): void {
		$state = $this->license->state();
		$error = get_transient( 'podstudio_license_error_' . get_current_user_id() );
		if ( $error ) {
			delete_transient( 'podstudio_license_error_' . get_current_user_id() );
			echo '<div class="notice notice-error"><p>' . esc_html( (string) $error ) . '</p></div>';
		}
		?>
		<div class="podstudio-panel podstudio-license is-<?php echo esc_attr( $state['state'] ); ?>">
			<h2><?php esc_html_e( 'Licence', 'podstudio-3d' ); ?>: <?php echo esc_html( ucfirst( $state['state'] ) ); ?></h2>
			<p><?php echo esc_html( $state['message'] ); ?></p>
			<?php if ( $state['license_hint'] ) : ?>
				<p><?php esc_html_e( 'Key', 'podstudio-3d' ); ?>: <code><?php echo esc_html( $state['license_hint'] ); ?></code></p>
			<?php endif; ?>
			<?php if ( $state['expires_at'] ) : ?>
				<p><?php esc_html_e( 'Current authorization valid until', 'podstudio-3d' ); ?>: <?php echo esc_html( wp_date( 'Y-m-d H:i', $state['expires_at'] ) ); ?> <?php esc_html_e( '(renewed automatically)', 'podstudio-3d' ); ?></p>
			<?php endif; ?>
			<?php if ( $state['last_error'] ) : ?>
				<p class="podstudio-error"><?php echo esc_html( $state['last_error'] ); ?></p>
			<?php endif; ?>
			<?php if ( '' === LicenseManager::server_url() ) : ?>
				<p class="description"><?php esc_html_e( 'No licence server is configured (PODSTUDIO_LICENSE_SERVER, HTTPS required).', 'podstudio-3d' ); ?></p>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="podstudio_license" />
				<?php wp_nonce_field( 'podstudio_license' ); ?>
				<?php if ( in_array( $state['state'], array( 'active', 'grace', 'expired' ), true ) ) : ?>
					<button class="button" name="do" value="refresh"><?php esc_html_e( 'Check now', 'podstudio-3d' ); ?></button>
					<button class="button button-link-delete" name="do" value="deactivate"><?php esc_html_e( 'Deactivate on this site', 'podstudio-3d' ); ?></button>
				<?php else : ?>
					<label for="podstudio-license-key"><?php esc_html_e( 'Purchase code / licence key', 'podstudio-3d' ); ?></label><br />
					<input type="password" id="podstudio-license-key" name="license_key" class="regular-text" autocomplete="off" required />
					<button class="button button-primary" name="do" value="activate"><?php esc_html_e( 'Activate', 'podstudio-3d' ); ?></button>
				<?php endif; ?>
			</form>
		</div>
		<?php
	}

	public function handle_license(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'podstudio-3d' ), 403 );
		}
		check_admin_referer( 'podstudio_license' );
		$do     = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$result = true;
		if ( 'activate' === $do ) {
			$key    = isset( $_POST['license_key'] ) ? sanitize_text_field( wp_unslash( $_POST['license_key'] ) ) : '';
			$result = $this->license->activate( $key );
		} elseif ( 'deactivate' === $do ) {
			$result = $this->license->deactivate();
		} elseif ( 'refresh' === $do ) {
			$this->license->refresh();
		}
		if ( is_wp_error( $result ) ) {
			set_transient( 'podstudio_license_error_' . get_current_user_id(), $result->get_error_message(), 60 );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '-settings&tab=license' ) );
		exit;
	}

	private function diagnostics_tab(): void {
		$checks = Diagnostics::run();
		?>
		<table class="widefat striped podstudio-diagnostics">
			<thead><tr><th><?php esc_html_e( 'Check', 'podstudio-3d' ); ?></th><th><?php esc_html_e( 'Status', 'podstudio-3d' ); ?></th><th><?php esc_html_e( 'Details', 'podstudio-3d' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $checks as $c ) : ?>
				<tr>
					<td><?php echo esc_html( $c['label'] ); ?></td>
					<td><span class="podstudio-status is-<?php echo esc_attr( $c['status'] ); ?>"><?php echo esc_html( strtoupper( $c['status'] ) ); ?></span></td>
					<td><?php echo esc_html( $c['detail'] ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
