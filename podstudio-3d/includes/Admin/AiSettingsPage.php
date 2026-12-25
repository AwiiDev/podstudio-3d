<?php
/**
 * Settings → AI: providers per operation, API keys, connection tests, quotas, costs and usage.
 *
 * @package PODStudio
 */

namespace PODStudio\Admin;

use PODStudio\AI\AiSettings;
use PODStudio\AI\Providers\Registry;
use PODStudio\Security\Capabilities;
use PODStudio\Support\Db;

defined( 'ABSPATH' ) || exit;

final class AiSettingsPage {

	public function render(): void {
		$s      = AiSettings::all();
		$name   = static fn( string $k ): string => AiSettings::OPTION . '[' . $k . ']';
		$labels = array(
			'remove_bg' => __( 'Background removal (customers)', 'podstudio-3d' ),
			'upscale'   => __( 'Image enhancement ×4 (customers)', 'podstudio-3d' ),
			'generate'  => __( 'Image generation from text (customers)', 'podstudio-3d' ),
			'model3d'   => __( '3D model from product photos (merchant)', 'podstudio-3d' ),
			'photo_bg'  => __( 'Product photo cut-out (merchant)', 'podstudio-3d' ),
		);
		$result = get_transient( 'podstudio_ai_test_' . get_current_user_id() );
		if ( $result ) {
			delete_transient( 'podstudio_ai_test_' . get_current_user_id() );
			printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $result['ok'] ? 'success' : 'error' ), esc_html( $result['message'] ) );
		}
		?>
		<p class="description" style="max-width:860px"><?php esc_html_e( 'AI features are optional and use your own accounts with the providers below: you pay them directly. Customer images are sent to a provider only when the customer clicks an AI button. The studio, cart and orders keep working if a provider is down.', 'podstudio-3d' ); ?></p>
		<form method="post" action="options.php">
			<?php settings_fields( 'podstudio_ai' ); ?>
			<h2><?php esc_html_e( 'Providers', 'podstudio-3d' ); ?></h2>
			<table class="form-table" role="presentation">
				<?php foreach ( AiSettings::OPS as $op ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( $labels[ $op ] ); ?></th>
						<td>
							<select name="<?php echo esc_attr( $name( 'providers' ) . '[' . $op . ']' ); ?>">
								<option value="none"><?php esc_html_e( 'Disabled', 'podstudio-3d' ); ?></option>
								<?php foreach ( Registry::ids_for( $op ) as $id ) : ?>
									<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $s['providers'][ $op ], $id ); ?>><?php echo esc_html( Registry::get( $id )->label() ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
				<?php endforeach; ?>
			</table>

			<h2><?php esc_html_e( 'API keys', 'podstudio-3d' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Keys are stored server-side and never shown again. For better security define them in wp-config.php instead (constant names below); constants take precedence.', 'podstudio-3d' ); ?></p>
			<table class="form-table" role="presentation">
				<?php foreach ( AiSettings::KEY_CONSTANTS as $provider => $const ) : ?>
					<?php $p = Registry::get( $provider ); ?>
					<tr>
						<th scope="row"><?php echo esc_html( $p ? $p->label() : $provider ); ?></th>
						<td>
							<?php if ( AiSettings::key_from_constant( $provider ) ) : ?>
								<code><?php echo esc_html( $const ); ?></code> — <?php esc_html_e( 'defined in wp-config.php', 'podstudio-3d' ); ?>
							<?php else : ?>
								<?php $has = '' !== AiSettings::key( $provider ); ?>
								<input type="password" class="regular-text" autocomplete="new-password" name="<?php echo esc_attr( $name( 'keys' ) . '[' . $provider . ']' ); ?>" placeholder="<?php echo esc_attr( $has ? __( 'Saved — leave empty to keep', 'podstudio-3d' ) : __( 'Not set', 'podstudio-3d' ) ); ?>" />
								<?php if ( $has ) : ?>
									<label><input type="checkbox" name="<?php echo esc_attr( $name( 'keys' ) . '[' . $provider . ']' ); ?>" value="__delete__" /> <?php esc_html_e( 'Delete', 'podstudio-3d' ); ?></label>
								<?php endif; ?>
								<p class="description"><code><?php echo esc_html( $const ); ?></code></p>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</table>

			<h2><?php esc_html_e( 'Limits', 'podstudio-3d' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><?php esc_html_e( 'Per logged-in customer, per day', 'podstudio-3d' ); ?></th><td><input type="number" min="0" name="<?php echo esc_attr( $name( 'customer_daily' ) ); ?>" value="<?php echo esc_attr( (string) $s['customer_daily'] ); ?>" class="small-text" /></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Per guest, per day', 'podstudio-3d' ); ?></th><td><input type="number" min="0" name="<?php echo esc_attr( $name( 'guest_daily' ) ); ?>" value="<?php echo esc_attr( (string) $s['guest_daily'] ); ?>" class="small-text" /> <label><input type="checkbox" name="<?php echo esc_attr( $name( 'allow_guests' ) ); ?>" value="1" <?php checked( $s['allow_guests'] ); ?> /> <?php esc_html_e( 'Allow guests', 'podstudio-3d' ); ?></label></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Whole shop, per day', 'podstudio-3d' ); ?></th><td><input type="number" min="0" name="<?php echo esc_attr( $name( 'global_daily' ) ); ?>" value="<?php echo esc_attr( (string) $s['global_daily'] ); ?>" class="small-text" /></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Added to every generation prompt', 'podstudio-3d' ); ?></th><td><input type="text" class="large-text" name="<?php echo esc_attr( $name( 'generate_suffix' ) ); ?>" value="<?php echo esc_attr( (string) $s['generate_suffix'] ); ?>" /></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Blocked words', 'podstudio-3d' ); ?></th><td><textarea class="large-text" rows="3" name="<?php echo esc_attr( $name( 'blocked_words' ) ); ?>" placeholder="<?php esc_attr_e( 'One per line or comma-separated (brands, offensive terms…)', 'podstudio-3d' ); ?>"><?php echo esc_textarea( (string) $s['blocked_words'] ); ?></textarea></td></tr>
			</table>

			<h2><?php esc_html_e( 'Estimated cost per call (USD)', 'podstudio-3d' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Indicative values used for the usage estimate below. Provider prices change: check their current price lists and adjust.', 'podstudio-3d' ); ?></p>
			<table class="widefat striped" style="max-width:560px">
				<tbody>
				<?php foreach ( $s['costs'] as $key => $cost ) : ?>
					<?php [ $provider, $op ] = explode( ':', $key ); ?>
					<?php if ( 'mock' === $provider && ! Registry::get( 'mock' ) ) { continue; } ?>
					<tr><td><?php echo esc_html( ( Registry::get( $provider ) ? Registry::get( $provider )->label() : $provider ) . ' — ' . $labels[ $op ] ); ?></td><td><input type="number" min="0" step="0.001" class="small-text" name="<?php echo esc_attr( $name( 'costs' ) . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( (string) $cost ); ?>" /></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php submit_button(); ?>
		</form>

		<h2><?php esc_html_e( 'Test connections', 'podstudio-3d' ); ?></h2>
		<p>
			<?php foreach ( Registry::all() as $id => $provider ) : ?>
				<?php if ( ! $provider->is_configured() || 'mock' === $id ) { continue; } ?>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=podstudio_ai_test&provider=' . $id ), 'podstudio_ai_test' ) ); ?>"><?php echo esc_html( $provider->label() ); ?></a>
			<?php endforeach; ?>
		</p>

		<h2><?php esc_html_e( 'Usage, last 30 days', 'podstudio-3d' ); ?></h2>
		<?php $this->usage(); ?>
		<?php
	}

	private function usage(): void {
		global $wpdb;
		$table = Db::ai_jobs();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT op, provider, status, COUNT(*) AS n, SUM(cost) AS cost FROM {$table} WHERE created_at > %s GROUP BY op, provider, status ORDER BY op, provider", gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ), ARRAY_A );
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No AI calls yet.', 'podstudio-3d' ) . '</p>';
			return;
		}
		$total = 0.0;
		echo '<table class="widefat striped" style="max-width:720px"><thead><tr><th>' . esc_html__( 'Operation', 'podstudio-3d' ) . '</th><th>' . esc_html__( 'Provider', 'podstudio-3d' ) . '</th><th>' . esc_html__( 'Status', 'podstudio-3d' ) . '</th><th>' . esc_html__( 'Calls', 'podstudio-3d' ) . '</th><th>' . esc_html__( 'Estimated cost', 'podstudio-3d' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$cost   = 'failed' === $r['status'] ? 0.0 : (float) $r['cost'];
			$total += $cost;
			printf( '<tr><td>%s</td><td>%s</td><td>%s</td><td>%d</td><td>$%s</td></tr>', esc_html( $r['op'] ), esc_html( $r['provider'] ), esc_html( $r['status'] ), (int) $r['n'], esc_html( number_format( $cost, 2 ) ) );
		}
		printf( '</tbody><tfoot><tr><th colspan="4">%s</th><th>$%s</th></tr></tfoot></table>', esc_html__( 'Total (estimate)', 'podstudio-3d' ), esc_html( number_format( $total, 2 ) ) );
	}

	public static function handle_test(): void {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'podstudio-3d' ), 403 );
		}
		check_admin_referer( 'podstudio_ai_test' );
		$provider = Registry::get( isset( $_GET['provider'] ) ? sanitize_key( wp_unslash( $_GET['provider'] ) ) : '' );
		$result   = $provider ? $provider->test() : new \WP_Error( 'x', __( 'Unknown provider.', 'podstudio-3d' ) );
		set_transient(
			'podstudio_ai_test_' . get_current_user_id(),
			array(
				'ok'      => true === $result,
				/* translators: %s: provider name */
				'message' => true === $result ? sprintf( __( '%s: connection OK.', 'podstudio-3d' ), $provider->label() ) : $result->get_error_message(),
			),
			60
		);
		wp_safe_redirect( admin_url( 'admin.php?page=' . AdminMenu::SLUG . '-settings&tab=ai' ) );
		exit;
	}
}
