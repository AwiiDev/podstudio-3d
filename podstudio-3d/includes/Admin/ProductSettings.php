<?php
/**
 * "PODStudio" tab in the WooCommerce product data box.
 *
 * @package PODStudio
 */

namespace PODStudio\Admin;

use PODStudio\Products\ProductConfig;
use PODStudio\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

final class ProductSettings {

	public function register(): void {
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'upload_mimes', array( $this, 'allow_glb' ) );
		add_filter( 'wp_check_filetype_and_ext', array( $this, 'check_glb' ), 10, 4 );
	}

	/**
	 * @param array<string, array<string, mixed>> $tabs
	 * @return array<string, array<string, mixed>>
	 */
	public function tab( $tabs ) {
		if ( ! Capabilities::current_user_can_manage() ) {
			return $tabs;
		}
		$tabs['podstudio'] = array(
			'label'    => __( 'PODStudio', 'podstudio-3d' ),
			'target'   => 'podstudio_product_data',
			'class'    => array( 'show_if_simple', 'show_if_variable' ),
			'priority' => 65,
		);
		return $tabs;
	}

	public function panel(): void {
		global $product_object;
		if ( ! Capabilities::current_user_can_manage() || ! $product_object instanceof \WC_Product ) {
			return;
		}
		$config = ProductConfig::for_product( $product_object );
		$zones  = $config['zones'] ? $config['zones'] : array();
		$colors = '';
		foreach ( $config['colors'] as $value => $hex ) {
			$colors .= $value . ' = ' . $hex . "\n";
		}
		$model_url = $config['model_id'] ? wp_get_attachment_url( $config['model_id'] ) : '';
		wp_nonce_field( 'podstudio_product', 'podstudio_product_nonce' );
		?>
		<div id="podstudio_product_data" class="panel woocommerce_options_panel hidden podstudio-product">
			<div class="options_group">
				<?php
				woocommerce_wp_checkbox(
					array(
						'id'          => 'podstudio_enabled',
						'name'        => 'podstudio[enabled]',
						'label'       => __( 'Enable customization', 'podstudio-3d' ),
						'description' => __( 'Shows the "Customize" button and the 2D/3D studio on this product.', 'podstudio-3d' ),
						'value'       => $config['enabled'] ? 'yes' : 'no',
					)
				);
				woocommerce_wp_checkbox(
					array(
						'id'          => 'podstudio_require_design',
						'name'        => 'podstudio[require_design]',
						'label'       => __( 'Require a design', 'podstudio-3d' ),
						'description' => __( 'The product can only be bought with a custom design.', 'podstudio-3d' ),
						'value'       => $config['require_design'] ? 'yes' : 'no',
					)
				);
				woocommerce_wp_text_input(
					array(
						'id'                => 'podstudio_base_fee',
						'name'              => 'podstudio[base_fee]',
						/* translators: %s: currency symbol */
						'label'             => sprintf( __( 'Base customization fee (%s)', 'podstudio-3d' ), get_woocommerce_currency_symbol() ),
						'value'             => wc_format_localized_price( (string) $config['base_fee'] ),
						'data_type'         => 'price',
						'desc_tip'          => true,
						'description'       => __( 'Added once to the product price when the design is not empty. Each print area can add its own fee.', 'podstudio-3d' ),
					)
				);
				?>
			</div>

			<div class="options_group podstudio-techniques">
				<p class="form-field">
					<label><?php esc_html_e( 'Decoration techniques', 'podstudio-3d' ); ?></label>
					<span class="podstudio-techniques__list">
						<?php foreach ( \PODStudio\Pricing\Techniques::all() as $tech ) : ?>
							<?php if ( ! $tech['enabled'] ) { continue; } ?>
							<label>
								<input type="checkbox" name="podstudio[techniques][]" value="<?php echo esc_attr( $tech['id'] ); ?>" <?php checked( in_array( $tech['id'], $config['techniques'], true ) ); ?> />
								<?php echo esc_html( $tech['name'] ); ?>
								<input type="radio" name="podstudio[default_technique]" value="<?php echo esc_attr( $tech['id'] ); ?>" <?php checked( $config['default_technique'], $tech['id'] ); ?> title="<?php esc_attr_e( 'Default technique', 'podstudio-3d' ); ?>" />
							</label>
						<?php endforeach; ?>
					</span>
					<span class="description">
						<?php
						printf(
							/* translators: %s: link to the techniques settings */
							esc_html__( 'Tick what you produce for this product; the radio button marks the default. Prices and limits are set in %s. None ticked: only the area fees above apply.', 'podstudio-3d' ),
							'<a href="' . esc_url( admin_url( 'admin.php?page=podstudio-settings&tab=techniques' ) ) . '">' . esc_html__( 'PODStudio → Settings → Techniques & prices', 'podstudio-3d' ) . '</a>'
						);
						?>
					</span>
				</p>
			</div>

			<div class="options_group podstudio-render">
				<h4><?php esc_html_e( '3D / 360° rotation', 'podstudio-3d' ); ?></h4>
				<p class="description podstudio-render__intro"><?php esc_html_e( 'Choose what customers turn around in the studio. AI is optional: without a key, upload a ready-made 3D file or a 360° photo sequence.', 'podstudio-3d' ); ?></p>
				<div class="podstudio-render__choices" role="radiogroup" aria-label="<?php esc_attr_e( '3D / 360° rotation', 'podstudio-3d' ); ?>">
					<?php
					$view_photos = count( array_filter( array_map( static fn( $z ) => (int) $z['photo_id'], $zones ) ) );
					$spin_count  = count( $config['spin_ids'] );
					/* translators: %d: number of photos, 2 or more */
					$photos_text = static fn( int $n ): string => 0 === $n ? __( 'No photos yet', 'podstudio-3d' ) : ( 1 === $n ? __( '1 photo', 'podstudio-3d' ) : sprintf( __( '%d photos', 'podstudio-3d' ), $n ) );
					$sources     = array(
						'auto'   => array(
							__( 'Automatic', 'podstudio-3d' ),
							__( 'The best one available: 3D model, otherwise the 360° sequence, otherwise the view photos.', 'podstudio-3d' ),
							__( 'Recommended', 'podstudio-3d' ),
							true,
						),
						'photos' => array(
							__( 'View photos', 'podstudio-3d' ),
							__( 'Rotation rebuilt from the front, back and side photos below. Free and instant; angles between two photos are approximated.', 'podstudio-3d' ),
							$photos_text( $view_photos ),
							$view_photos >= 2,
						),
						'spin'   => array(
							__( 'Real 360° sequence', 'podstudio-3d' ),
							__( '24 to 72 photos taken all around the product. Every angle shown is a real photo.', 'podstudio-3d' ),
							$photos_text( $spin_count ),
							$spin_count >= 8,
						),
						'model'  => array(
							__( '3D model', 'podstudio-3d' ),
							__( 'A ready-made GLB file, or one generated by AI from your photos (Meshy or Stability, optional).', 'podstudio-3d' ),
							$config['model_id'] ? __( 'File present', 'podstudio-3d' ) : __( 'No file yet', 'podstudio-3d' ),
							(bool) $config['model_id'],
						),
					);
					foreach ( $sources as $value => [ $title, $text, $badge, $ready ] ) :
						?>
						<label class="podstudio-render__choice">
							<input type="radio" name="podstudio[view_source]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $config['view_source'], $value ); ?> />
							<span class="podstudio-render__title"><?php echo esc_html( $title ); ?></span>
							<span class="podstudio-render__badge <?php echo $ready ? 'is-ready' : ''; ?>" data-badge="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $badge ); ?></span>
							<span class="podstudio-render__text"><?php echo esc_html( $text ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
				<p class="description podstudio-render__note" data-for="photos"><?php esc_html_e( 'Uses the photos of the views below (at least front and back; sides improve the result).', 'podstudio-3d' ); ?></p>

				<div class="podstudio-render__panel podstudio-spin" data-for="spin">
					<h5><?php esc_html_e( '360° photo sequence', 'podstudio-3d' ); ?></h5>
					<input type="hidden" name="podstudio[spin_ids]" id="podstudio_spin_ids" value="<?php echo esc_attr( implode( ',', $config['spin_ids'] ) ); ?>" />
					<div class="podstudio-spin__strip" id="podstudio_spin_strip">
						<?php foreach ( $config['spin_ids'] as $spin_id ) : ?>
							<?php echo wp_get_attachment_image( $spin_id, array( 48, 48 ), false, array( 'data-id' => (string) $spin_id ) ); ?>
						<?php endforeach; ?>
					</div>
					<button type="button" class="button podstudio-pick-spin"><?php esc_html_e( 'Choose the photos…', 'podstudio-3d' ); ?></button>
					<button type="button" class="button-link podstudio-reverse-spin"><?php esc_html_e( 'Reverse the order', 'podstudio-3d' ); ?></button>
					<button type="button" class="button-link podstudio-clear-spin"><?php esc_html_e( 'Remove', 'podstudio-3d' ); ?></button>
					<span class="description"><?php esc_html_e( 'For a 100% real rotation: 24 to 72 photos taken all around the product at equal steps (turntable or tripod), the first one from the front, then turning so that the wearer’s left side comes next. Every angle shown is then a real photo; designs are laid on each one. Sorted by file name.', 'podstudio-3d' ); ?></span>
				</div>

				<div class="podstudio-render__panel podstudio-render__model" data-for="model">
					<div class="podstudio-render__col">
						<h5><?php esc_html_e( 'Upload a ready-made 3D file', 'podstudio-3d' ); ?></h5>
						<input type="hidden" name="podstudio[model_id]" id="podstudio_model_id" value="<?php echo esc_attr( (string) $config['model_id'] ); ?>" />
						<input type="text" id="podstudio_model_url" readonly value="<?php echo esc_attr( (string) $model_url ); ?>" placeholder="<?php esc_attr_e( 'No 3D file', 'podstudio-3d' ); ?>" />
						<p>
							<button type="button" class="button podstudio-pick-model"><?php esc_html_e( 'Upload or choose a GLB…', 'podstudio-3d' ); ?></button>
							<button type="button" class="button-link podstudio-clear-model"><?php esc_html_e( 'Remove', 'podstudio-3d' ); ?></button>
						</p>
						<p class="description"><?php esc_html_e( 'glTF binary (.glb) of the real product, from your 3D artist, your supplier or a 3D scan app. Designs are projected onto it from each view direction. Meshes named "podstudio_fabric*" receive the variant colour; a mesh named "podstudio_zone_<id>" uses its own UVs instead of projection.', 'podstudio-3d' ); ?></p>
					</div>
					<div class="podstudio-render__col podstudio-ai3d">
						<h5><?php esc_html_e( 'Generate with AI', 'podstudio-3d' ); ?> <span class="podstudio-render__optional"><?php esc_html_e( 'optional', 'podstudio-3d' ); ?></span></h5>
						<div class="podstudio-ai3d__providers">
							<?php
							$ai3d     = \PODStudio\AI\AiRest::model3d_status();
							$selected = $ai3d['default'];
							if ( ! in_array( $selected, array_column( $ai3d['providers'], 'id' ), true ) ) {
								$configured = array_values( array_filter( $ai3d['providers'], static fn( $p ) => $p['configured'] ) );
								$selected   = $configured ? $configured[0]['id'] : 'meshy';
							}
							$hints = array(
								'meshy'     => __( 'Up to 4 view photos, textured model. A few minutes.', 'podstudio-3d' ),
								'stability' => __( 'Front photo only (Stable Fast 3D). Under a minute.', 'podstudio-3d' ),
							);
							foreach ( $ai3d['providers'] as $p ) :
								?>
								<label class="podstudio-ai3d__provider">
									<input type="radio" name="podstudio_ai3d_provider" value="<?php echo esc_attr( $p['id'] ); ?>" data-configured="<?php echo $p['configured'] ? '1' : '0'; ?>" data-constant="<?php echo $p['constant'] ? '1' : '0'; ?>" <?php checked( $selected, $p['id'] ); ?> />
									<strong><?php echo esc_html( $p['label'] ); ?></strong>
									<span class="podstudio-ai3d__state <?php echo $p['configured'] ? 'is-ready' : ''; ?>"><?php echo $p['configured'] ? esc_html__( 'Key saved', 'podstudio-3d' ) : esc_html__( 'No key', 'podstudio-3d' ); ?></span>
									<?php /* translators: %s: estimated price in USD */ ?>
									<span class="podstudio-ai3d__hint"><?php echo esc_html( ( $hints[ $p['id'] ] ?? '' ) . ' ' . sprintf( __( '≈ $%s per model.', 'podstudio-3d' ), number_format_i18n( $p['cost'], 2 ) ) ); ?></span>
								</label>
							<?php endforeach; ?>
						</div>
						<div class="podstudio-ai3d__key">
							<input type="password" id="podstudio_ai3d_key" autocomplete="new-password" placeholder="<?php esc_attr_e( 'Paste the API key', 'podstudio-3d' ); ?>" />
							<button type="button" class="button podstudio-ai3d-save"><?php esc_html_e( 'Save and test', 'podstudio-3d' ); ?></button>
							<p class="description"><?php esc_html_e( 'Your own account with the provider: you pay it directly. The key is stored on the server only and never shown again.', 'podstudio-3d' ); ?>
								<a class="podstudio-ai3d__signup" data-meshy="https://www.meshy.ai/api" data-stability="https://platform.stability.ai/account/keys" href="https://www.meshy.ai/api" target="_blank" rel="noopener"><?php esc_html_e( 'Get a key', 'podstudio-3d' ); ?></a>
							</p>
						</div>
						<p>
							<button type="button" class="button button-primary podstudio-ai-model"><?php esc_html_e( 'Generate the 3D model from the view photos', 'podstudio-3d' ); ?></button>
							<button type="button" class="button-link podstudio-ai3d-change"><?php esc_html_e( 'Change the key', 'podstudio-3d' ); ?></button>
						</p>
						<p class="podstudio-ai-status" aria-live="polite"></p>
					</div>
				</div>
			</div>

			<div class="options_group">
				<?php
				woocommerce_wp_text_input(
					array(
						'id'          => 'podstudio_color_attribute',
						'name'        => 'podstudio[color_attribute]',
						'label'       => __( 'Colour attribute', 'podstudio-3d' ),
						'value'       => $config['color_attribute'],
						'desc_tip'    => true,
						'description' => __( 'Attribute slug that holds the garment colour, e.g. pa_color.', 'podstudio-3d' ),
					)
				);
				woocommerce_wp_textarea_input(
					array(
						'id'          => 'podstudio_colors',
						'name'        => 'podstudio[colors_text]',
						'label'       => __( 'Colour swatches', 'podstudio-3d' ),
						'value'       => $colors,
						'placeholder' => "black = #111111\nwhite = #f5f5f5\nnavy = #1d2a44",
						'desc_tip'    => true,
						'description' => __( 'One per line: attribute value = hex colour. Used to tint the 3D model.', 'podstudio-3d' ),
						'rows'        => 4,
					)
				);
				woocommerce_wp_text_input(
					array(
						'id'    => 'podstudio_default_color',
						'name'  => 'podstudio[default_color]',
						'label' => __( 'Default colour', 'podstudio-3d' ),
						'value' => $config['default_color'],
						'type'  => 'color',
					)
				);
				?>
			</div>

			<div class="options_group podstudio-zones">
				<h4><?php esc_html_e( 'Product views and print areas', 'podstudio-3d' ); ?></h4>
				<p class="form-field">
					<label for="podstudio_product_type"><?php esc_html_e( 'Product type', 'podstudio-3d' ); ?></label>
					<select id="podstudio_product_type" name="podstudio[product_type]">
						<?php foreach ( ProductConfig::types() as $type => $label ) : ?>
							<option value="<?php echo esc_attr( $type ); ?>" <?php selected( $config['product_type'], $type ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="button" class="button podstudio-apply-preset" data-presets="<?php echo esc_attr( (string) wp_json_encode( array_map( array( ProductConfig::class, 'preset' ), array_combine( array_keys( ProductConfig::types() ), array_keys( ProductConfig::types() ) ) ) ) ); ?>"><?php esc_html_e( 'Load the views for this type', 'podstudio-3d' ); ?></button>
					<button type="button" class="button podstudio-add-zone"><?php esc_html_e( 'Add a view', 'podstudio-3d' ); ?></button>
				</p>
				<p class="form-field">
					<button type="button" class="button button-primary podstudio-split-sheet"><?php esc_html_e( 'Import a mockup sheet (automatic split)', 'podstudio-3d' ); ?></button>
					<?php echo wc_help_tip( __( 'One image showing several views of the product (front, back, side) on a plain or checkerboard background: each view is cut out automatically and can be assigned below.', 'podstudio-3d' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span class="podstudio-sheet-status" aria-live="polite"></span>
				</p>
				<div class="podstudio-sheet-result" hidden></div>
				<?php
				woocommerce_wp_checkbox(
					array(
						'id'          => 'podstudio_tint_photos',
						'name'        => 'podstudio[tint_photos]',
						'label'       => __( 'Tint photos with the variant colour', 'podstudio-3d' ),
						'description' => __( 'Use photos of a white or light product: they are recoloured for each colour variant.', 'podstudio-3d' ),
						'value'       => $config['tint_photos'] ? 'yes' : 'no',
					)
				);
				?>
				<p class="description podstudio-zones__help"><?php esc_html_e( 'For each view, choose a real photo of the product (front, back, side…) and drag the frame onto the printable part. "Whole product" lets customers design over the entire surface. Physical sizes must match what your print provider accepts.', 'podstudio-3d' ); ?></p>
				<div class="podstudio-zone-list">
					<?php foreach ( $zones as $i => $zone ) : ?>
						<?php $this->zone_card( (string) $i, $zone ); ?>
					<?php endforeach; ?>
				</div>
				<template id="podstudio-zone-template">
					<?php
					$this->zone_card(
						'__INDEX__',
						array( 'id' => '', 'name' => '', 'width_mm' => 300, 'height_mm' => 400, 'min_dpi' => 150, 'print_dpi' => 300, 'fee' => 0, 'placement' => 'front', 'mesh' => '', 'photo_id' => 0, 'area' => array( 'x' => 0.2, 'y' => 0.15, 'w' => 0.6, 'h' => 0.7 ) ) // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					);
					?>
				</template>
			</div>
		</div>
		<?php
	}

	/**
	 * One print area: product photo with a draggable print frame, and its physical settings.
	 *
	 * @param array<string, mixed> $zone
	 */
	private function zone_card( string $i, array $zone ): void {
		$name      = static fn( string $field ): string => 'podstudio[zones][' . $i . '][' . $field . ']';
		$photo_url = $zone['photo_id'] ? (string) wp_get_attachment_image_url( (int) $zone['photo_id'], 'large' ) : '';
		$area      = $zone['area'];
		$labels    = array(
			'front'        => __( 'Front', 'podstudio-3d' ),
			'back'         => __( 'Back', 'podstudio-3d' ),
			'left'         => __( 'Left side', 'podstudio-3d' ),
			'right'        => __( 'Right side', 'podstudio-3d' ),
			'top'          => __( 'Top', 'podstudio-3d' ),
			'left_sleeve'  => __( 'Left sleeve', 'podstudio-3d' ),
			'right_sleeve' => __( 'Right sleeve', 'podstudio-3d' ),
			'wrap'         => __( 'All around (mug, bottle)', 'podstudio-3d' ),
			'none'         => __( 'Not shown in 3D', 'podstudio-3d' ),
		);
		?>
		<div class="podstudio-zone">
			<div class="podstudio-zone__photo<?php echo $photo_url ? ' has-photo' : ''; ?>">
				<div class="podstudio-zone__stage">
					<img src="<?php echo esc_url( $photo_url ); ?>" alt="" />
					<div class="podstudio-zone__area" style="<?php echo esc_attr( sprintf( 'left:%.2f%%;top:%.2f%%;width:%.2f%%;height:%.2f%%', $area['x'] * 100, $area['y'] * 100, $area['w'] * 100, $area['h'] * 100 ) ); ?>">
						<span class="podstudio-zone__handle" aria-hidden="true"></span>
					</div>
					<span class="podstudio-zone__empty"><?php esc_html_e( 'No photo yet', 'podstudio-3d' ); ?></span>
				</div>
				<input type="hidden" class="podstudio-photo-id" name="<?php echo esc_attr( $name( 'photo_id' ) ); ?>" value="<?php echo esc_attr( (string) $zone['photo_id'] ); ?>" />
				<?php foreach ( array( 'x', 'y', 'w', 'h' ) as $k ) : ?>
					<input type="hidden" class="podstudio-area-<?php echo esc_attr( $k ); ?>" name="<?php echo esc_attr( $name( 'area' ) . '[' . $k . ']' ); ?>" value="<?php echo esc_attr( (string) $area[ $k ] ); ?>" />
				<?php endforeach; ?>
				<div class="podstudio-zone__photo-actions">
					<button type="button" class="button button-small podstudio-pick-photo"><?php esc_html_e( 'Choose photo…', 'podstudio-3d' ); ?></button>
					<button type="button" class="button button-small podstudio-full-area"><?php esc_html_e( 'Whole product', 'podstudio-3d' ); ?></button>
					<?php if ( 'none' !== \PODStudio\AI\AiSettings::provider_for( 'photo_bg' ) ) : ?>
						<button type="button" class="button button-small podstudio-ai-cutout"><?php esc_html_e( 'Cut out (AI)', 'podstudio-3d' ); ?></button>
					<?php endif; ?>
				</div>
			</div>
			<div class="podstudio-zone__fields">
				<label><?php esc_html_e( 'Name', 'podstudio-3d' ); ?> <input type="text" name="<?php echo esc_attr( $name( 'name' ) ); ?>" value="<?php echo esc_attr( $zone['name'] ); ?>" /></label>
				<label><?php esc_html_e( 'ID', 'podstudio-3d' ); ?> <input type="text" name="<?php echo esc_attr( $name( 'id' ) ); ?>" value="<?php echo esc_attr( $zone['id'] ); ?>" pattern="[a-z0-9_\-]{1,32}" required /></label>
				<label><?php esc_html_e( 'View', 'podstudio-3d' ); ?>
					<select name="<?php echo esc_attr( $name( 'placement' ) ); ?>">
						<?php foreach ( ProductConfig::PLACEMENTS as $placement ) : ?>
							<option value="<?php echo esc_attr( $placement ); ?>" <?php selected( $zone['placement'], $placement ); ?>><?php echo esc_html( $labels[ $placement ] ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><?php esc_html_e( 'Width (mm)', 'podstudio-3d' ); ?> <input type="number" name="<?php echo esc_attr( $name( 'width_mm' ) ); ?>" value="<?php echo esc_attr( (string) $zone['width_mm'] ); ?>" min="10" max="2000" step="0.1" /></label>
				<label><?php esc_html_e( 'Height (mm)', 'podstudio-3d' ); ?> <input type="number" name="<?php echo esc_attr( $name( 'height_mm' ) ); ?>" value="<?php echo esc_attr( (string) $zone['height_mm'] ); ?>" min="10" max="2000" step="0.1" /></label>
				<label><?php esc_html_e( 'Fee', 'podstudio-3d' ); ?> <input type="number" name="<?php echo esc_attr( $name( 'fee' ) ); ?>" value="<?php echo esc_attr( (string) $zone['fee'] ); ?>" min="0" step="0.01" /></label>
				<label><?php esc_html_e( 'Min. DPI', 'podstudio-3d' ); ?> <input type="number" name="<?php echo esc_attr( $name( 'min_dpi' ) ); ?>" value="<?php echo esc_attr( (string) $zone['min_dpi'] ); ?>" min="50" max="1200" /></label>
				<label><?php esc_html_e( 'Print DPI', 'podstudio-3d' ); ?> <input type="number" name="<?php echo esc_attr( $name( 'print_dpi' ) ); ?>" value="<?php echo esc_attr( (string) $zone['print_dpi'] ); ?>" min="72" max="1200" /></label>
				<label><?php esc_html_e( 'GLB mesh', 'podstudio-3d' ); ?> <input type="text" name="<?php echo esc_attr( $name( 'mesh' ) ); ?>" value="<?php echo esc_attr( $zone['mesh'] ); ?>" placeholder="<?php esc_attr_e( 'optional', 'podstudio-3d' ); ?>" /></label>
				<button type="button" class="button-link-delete podstudio-remove-zone"><?php esc_html_e( 'Remove this view', 'podstudio-3d' ); ?></button>
			</div>
		</div>
		<?php
	}

	public function save( \WC_Product $product ): void {
		if ( ! Capabilities::current_user_can_manage() ) {
			return;
		}
		$nonce = isset( $_POST['podstudio_product_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['podstudio_product_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'podstudio_product' ) ) {
			return;
		}
		$input = isset( $_POST['podstudio'] ) && is_array( $_POST['podstudio'] ) ? wp_unslash( $_POST['podstudio'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by ProductConfig::sanitize().

		$input['enabled']        = ( $input['enabled'] ?? '' ) === 'yes';
		$input['require_design'] = ( $input['require_design'] ?? '' ) === 'yes';
		$input['tint_photos']    = ( $input['tint_photos'] ?? '' ) === 'yes';
		foreach ( (array) ( $input['zones'] ?? array() ) as $k => $zone ) {
			$photo = (int) ( $zone['photo_id'] ?? 0 );
			// Only images from the media library may be used as product views.
			if ( $photo && ! wp_attachment_is_image( $photo ) ) {
				$input['zones'][ $k ]['photo_id'] = 0;
			}
		}
		$input['base_fee']       = wc_format_decimal( (string) ( $input['base_fee'] ?? '0' ) );
		$input['zones']          = array_values( (array) ( $input['zones'] ?? array() ) );
		$input['colors']         = array();
		foreach ( preg_split( '/\R/', (string) ( $input['colors_text'] ?? '' ) ) as $line ) {
			if ( preg_match( '/^\s*([^=]+?)\s*=\s*(#[0-9a-fA-F]{6})\s*$/', $line, $m ) ) {
				$input['colors'][ $m[1] ] = $m[2];
			}
		}
		$model_id = (int) ( $input['model_id'] ?? 0 );
		if ( $model_id && 'model/gltf-binary' !== get_post_mime_type( $model_id ) ) {
			$model_id = 0;
		}
		$input['model_id'] = $model_id;
		$input['spin_ids'] = array_values( array_filter( ProductConfig::spin_ids( $input['spin_ids'] ?? '' ), 'wp_attachment_is_image' ) );

		$product->update_meta_data( ProductConfig::META, ProductConfig::sanitize( $input ) );
	}

	public function assets( string $hook ): void {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || 'product' !== get_post_type() ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'podstudio-product-settings', PODSTUDIO_URL . 'admin/product-settings.js', array( 'jquery' ), PODSTUDIO_VERSION, true );
		wp_enqueue_style( 'podstudio-admin', PODSTUDIO_URL . 'admin/admin.css', array(), PODSTUDIO_VERSION );
		wp_localize_script(
			'podstudio-product-settings',
			'podstudioProduct',
			array(
				'restUrl'       => esc_url_raw( rest_url( 'podstudio/v1' ) ),
				'nonce'         => wp_create_nonce( 'wp_rest' ),
				'productId'     => (int) get_the_ID(),
				'aiWorking'     => __( 'AI at work… this can take a few minutes for 3D. You can keep editing.', 'podstudio-3d' ),
				'aiDone3d'      => __( '3D model generated and assigned to this product. Update the product to keep your other changes.', 'podstudio-3d' ),
				'aiDoneCutout'  => __( 'Photo cut out and assigned to this view.', 'podstudio-3d' ),
				'chooseSheet'   => __( 'Choose the mockup sheet', 'podstudio-3d' ),
				'splitting'     => __( 'Cutting out the views… (up to a minute for very large images)', 'podstudio-3d' ),
				'splitDone'     => __( '%d views found. Check the assignment, then apply.', 'podstudio-3d' ),
				'apply'         => __( 'Apply to the views', 'podstudio-3d' ),
				'mirror'        => __( 'Also create the opposite side by symmetry', 'podstudio-3d' ),
				'viewLabels'    => array(
					'front'        => __( 'Front', 'podstudio-3d' ),
					'back'         => __( 'Back', 'podstudio-3d' ),
					'left_sleeve'  => __( 'Left side', 'podstudio-3d' ),
					'right_sleeve' => __( 'Right side', 'podstudio-3d' ),
					''             => __( 'Ignore', 'podstudio-3d' ),
				),
				'aiNeedKey'     => __( 'Save the API key of this provider first (field above).', 'podstudio-3d' ),
				'keyTesting'    => __( 'Saving the key and testing the connection…', 'podstudio-3d' ),
				'keySaved'      => __( 'Key saved', 'podstudio-3d' ),
				'noKey'         => __( 'No key', 'podstudio-3d' ),
				'photoOne'      => __( '1 photo', 'podstudio-3d' ),
				/* translators: %d: number of photos, 2 or more */
				'photoCount'    => __( '%d photos', 'podstudio-3d' ),
				'noPhotos'      => __( 'No photos yet', 'podstudio-3d' ),
				'filePresent'   => __( 'File present', 'podstudio-3d' ),
				'noFile'        => __( 'No file yet', 'podstudio-3d' ),
				'chooseModel'   => __( 'Choose or upload a GLB 3D file', 'podstudio-3d' ),
				'chooseSpin'    => __( 'Choose the photos of the 360° sequence', 'podstudio-3d' ),
				'choosePhoto'   => __( 'Choose the product photo for this view', 'podstudio-3d' ),
				'confirmPreset' => __( 'Replace the current views with the ones for this product type? Photos already chosen are kept when the view exists.', 'podstudio-3d' ),
			)
		);
	}

	/**
	 * @param array<string, string> $mimes
	 * @return array<string, string>
	 */
	public function allow_glb( $mimes ) {
		if ( Capabilities::current_user_can_manage() ) {
			$mimes['glb'] = 'model/gltf-binary';
		}
		return $mimes;
	}

	/**
	 * PHP's fileinfo reports GLB as application/octet-stream; accept it only when the binary glTF
	 * magic header is present and the uploader may manage PODStudio.
	 *
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 */
	public function check_glb( $data, $file, $filename, $mimes ) {
		unset( $mimes );
		if ( ! empty( $data['ext'] ) || 'glb' !== strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) ) || ! Capabilities::current_user_can_manage() ) {
			return $data;
		}
		$fh = @fopen( (string) $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged
		if ( $fh ) {
			$magic = fread( $fh, 4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			if ( 'glTF' === $magic ) {
				return array(
					'ext'             => 'glb',
					'type'            => 'model/gltf-binary',
					'proper_filename' => $data['proper_filename'] ?? false,
				);
			}
		}
		return $data;
	}
}
