<?php
/**
 * Single design screen: previews, print files, validation report, actions.
 *
 * @package PODStudio
 */

namespace PODStudio\Admin;

use PODStudio\Designs\DesignDocument;
use PODStudio\Designs\DesignRepository;
use PODStudio\Designs\DesignService;
use PODStudio\Products\ProductConfig;
use PODStudio\Rest\RestRoutes;
use PODStudio\Storage\FileStore;

defined( 'ABSPATH' ) || exit;

final class DesignDetail {

	public function render( string $uuid ): void {
		$design = DesignRepository::find_by_uuid( $uuid );
		echo '<div class="wrap podstudio-admin">';
		printf( '<p><a href="%s">&larr; %s</a></p>', esc_url( admin_url( 'admin.php?page=' . AdminMenu::SLUG . '-designs' ) ), esc_html__( 'All designs', 'podstudio-3d' ) );
		if ( ! $design ) {
			echo '<h1>' . esc_html__( 'Design not found', 'podstudio-3d' ) . '</h1></div>';
			return;
		}
		$product = wc_get_product( (int) ( $design['variation_id'] ? $design['variation_id'] : $design['product_id'] ) );
		$parent  = wc_get_product( (int) $design['product_id'] );
		$zones   = $parent ? ProductConfig::zones_by_id( ProductConfig::for_product( $parent ) ) : array();
		$prints  = FileStore::renders_for( (int) $design['id'], (int) $design['revision'], FileStore::KIND_PRINT );
		$preview = FileStore::renders_for( (int) $design['id'], (int) $design['revision'], FileStore::KIND_PREVIEW )[ DesignService::PREVIEW_ZONE ] ?? null;
		$order   = (int) $design['order_id'] ? wc_get_order( (int) $design['order_id'] ) : null;
		$checks  = is_array( $design['validation'] ) ? $design['validation'] : null;
		?>
		<h1><?php echo esc_html( sprintf( /* translators: %s: short id */ __( 'Design #%s', 'podstudio-3d' ), strtoupper( substr( $design['uuid'], 0, 8 ) ) ) ); ?>
			<span class="podstudio-badge is-<?php echo esc_attr( $design['status'] ); ?>"><?php echo esc_html( $design['status'] ); ?></span></h1>

		<div class="podstudio-columns">
			<div class="podstudio-panel">
				<?php if ( $preview ) : ?>
					<img class="podstudio-preview" src="<?php echo esc_url( RestRoutes::file_url( $preview['uuid'] ) ); ?>" alt="" />
				<?php else : ?>
					<p><?php esc_html_e( 'No preview (preview images are generated when the design is added to the cart).', 'podstudio-3d' ); ?></p>
				<?php endif; ?>
				<table class="widefat striped">
					<tr><th><?php esc_html_e( 'Full ID', 'podstudio-3d' ); ?></th><td><code><?php echo esc_html( $design['uuid'] ); ?></code></td></tr>
					<tr><th><?php esc_html_e( 'Product', 'podstudio-3d' ); ?></th><td><?php echo $product ? esc_html( $product->get_name() ) : '—'; ?></td></tr>
					<tr><th><?php esc_html_e( 'Revision', 'podstudio-3d' ); ?></th><td><?php echo esc_html( (string) $design['revision'] ); ?> (schema v<?php echo esc_html( (string) $design['schema_version'] ); ?>)</td></tr>
					<tr><th><?php esc_html_e( 'Order', 'podstudio-3d' ); ?></th><td><?php echo $order ? '<a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( $order->get_order_number() ) . '</a>' : '—'; ?></td></tr>
					<?php if ( is_array( $design['pricing'] ) ) : ?>
						<tr><th><?php esc_html_e( 'Customization price', 'podstudio-3d' ); ?></th><td><?php echo wp_kses_post( wc_price( (float) $design['pricing']['total'] ) ); ?></td></tr>
					<?php endif; ?>
				</table>
			</div>

			<div class="podstudio-panel">
				<h2><?php esc_html_e( 'Print files', 'podstudio-3d' ); ?></h2>
				<?php $used = DesignDocument::used_zones( $design['document'] ); ?>
				<?php if ( ! $prints ) : ?>
					<p><?php esc_html_e( 'Print files are generated when the customer adds the design to the cart.', 'podstudio-3d' ); ?></p>
				<?php else : ?>
					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'Area', 'podstudio-3d' ); ?></th><th><?php esc_html_e( 'Pixels', 'podstudio-3d' ); ?></th><th>DPI</th><th></th></tr></thead>
						<tbody>
						<?php foreach ( $used as $zone_id ) : ?>
							<?php $f = $prints[ $zone_id ] ?? null; ?>
							<tr>
								<td><?php echo esc_html( $zones[ $zone_id ]['name'] ?? $zone_id ); ?></td>
								<?php if ( $f ) : ?>
									<td><?php echo esc_html( $f['width'] . ' × ' . $f['height'] ); ?></td>
									<td><?php echo isset( $zones[ $zone_id ] ) ? esc_html( (string) round( $f['width'] / ( $zones[ $zone_id ]['width_mm'] / 25.4 ) ) ) : '—'; ?></td>
									<td><a class="button button-small" href="<?php echo esc_url( Downloads::file_url( $f['uuid'] ) ); ?>"><?php esc_html_e( 'Download PNG', 'podstudio-3d' ); ?></a></td>
								<?php else : ?>
									<td colspan="3" class="podstudio-error"><?php esc_html_e( 'Missing', 'podstudio-3d' ); ?></td>
								<?php endif; ?>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>

				<h2><?php esc_html_e( 'Quality checks', 'podstudio-3d' ); ?></h2>
				<?php if ( ! $checks ) : ?>
					<p>—</p>
				<?php else : ?>
					<?php if ( ! $checks['errors'] && ! $checks['warnings'] ) : ?>
						<p class="podstudio-ok"><?php esc_html_e( 'No issues detected.', 'podstudio-3d' ); ?></p>
					<?php endif; ?>
					<ul class="podstudio-issues">
						<?php foreach ( $checks['errors'] as $issue ) : ?>
							<li class="is-error"><?php echo esc_html( $issue['message'] ); ?></li>
						<?php endforeach; ?>
						<?php foreach ( $checks['warnings'] as $issue ) : ?>
							<li class="is-warning"><?php echo esc_html( $issue['message'] ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="podstudio-actions">
					<input type="hidden" name="action" value="podstudio_design_action" />
					<input type="hidden" name="design" value="<?php echo esc_attr( $design['uuid'] ); ?>" />
					<?php wp_nonce_field( 'podstudio_design_action' ); ?>
					<?php if ( DesignRepository::STATUS_ARCHIVED !== $design['status'] ) : ?>
						<button class="button" name="do" value="archive"><?php esc_html_e( 'Archive', 'podstudio-3d' ); ?></button>
					<?php endif; ?>
					<?php if ( ! (int) $design['order_id'] ) : ?>
						<button class="button button-link-delete" name="do" value="delete" onclick="return confirm(<?php echo esc_attr( (string) wp_json_encode( __( 'Delete this design and its files permanently?', 'podstudio-3d' ) ) ); ?>);"><?php esc_html_e( 'Delete', 'podstudio-3d' ); ?></button>
					<?php endif; ?>
				</form>

				<?php if ( $used ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="podstudio-actions">
						<input type="hidden" name="action" value="podstudio_save_template" />
						<input type="hidden" name="design" value="<?php echo esc_attr( $design['uuid'] ); ?>" />
						<?php wp_nonce_field( 'podstudio_save_template' ); ?>
						<select name="zone">
							<?php foreach ( $used as $zone_id ) : ?>
								<option value="<?php echo esc_attr( $zone_id ); ?>"><?php echo esc_html( $zones[ $zone_id ]['name'] ?? $zone_id ); ?></option>
							<?php endforeach; ?>
						</select>
						<input type="text" name="name" placeholder="<?php esc_attr_e( 'Template name', 'podstudio-3d' ); ?>" />
						<button class="button"><?php esc_html_e( 'Save as template', 'podstudio-3d' ); ?></button>
					</form>
				<?php endif; ?>

				<details>
					<summary><?php esc_html_e( 'Source document (JSON)', 'podstudio-3d' ); ?></summary>
					<pre class="podstudio-json"><?php echo esc_html( (string) wp_json_encode( json_decode( DesignRepository::encode( $design['document'] ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); ?></pre>
				</details>
			</div>
		</div>
		</div>
		<?php
	}
}
