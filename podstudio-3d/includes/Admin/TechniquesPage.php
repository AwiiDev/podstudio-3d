<?php
/**
 * Settings → Techniques & prices: the decoration techniques the shop offers and how each is priced.
 *
 * @package PODStudio
 */

namespace PODStudio\Admin;

use PODStudio\Pricing\Techniques;
use PODStudio\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

final class TechniquesPage {

	public const ACTION = 'podstudio_techniques';

	/** Field labels and help, in display order. */
	private static function fields(): array {
		return array(
			__( 'Price', 'podstudio-3d' )            => array(
				'flat'              => array( __( 'Fixed price per print area', 'podstudio-3d' ), '' ),
				'per_cm2'           => array( __( 'Price per cm² of design', 'podstudio-3d' ), __( 'Measured on the box around everything printed in the area.', 'podstudio-3d' ) ),
				'per_color'         => array( __( 'Price per colour', 'podstudio-3d' ), '' ),
				'per_1000_stitches' => array( __( 'Price per 1,000 stitches', 'podstudio-3d' ), __( 'Stitches are estimated from the covered area and the density below.', 'podstudio-3d' ) ),
				'per_text'          => array( __( 'Price per text', 'podstudio-3d' ), '' ),
				'per_image'         => array( __( 'Price per image', 'podstudio-3d' ), '' ),
				'per_graphic'       => array( __( 'Price per graphic (shape, icon, QR, drawing)', 'podstudio-3d' ), '' ),
				'min'               => array( __( 'Minimum per print area', 'podstudio-3d' ), '' ),
			),
			__( 'One-off costs per order', 'podstudio-3d' ) => array(
				'setup'           => array( __( 'Setup per print area', 'podstudio-3d' ), __( 'E.g. embroidery digitising. Shared across the quantity ordered.', 'podstudio-3d' ) ),
				'setup_per_color' => array( __( 'Setup per colour', 'podstudio-3d' ), __( 'E.g. one screen per colour in screen printing.', 'podstudio-3d' ) ),
			),
			__( 'Production limits', 'podstudio-3d' ) => array(
				'max_colors'     => array( __( 'Maximum colours (0 = no limit)', 'podstudio-3d' ), '' ),
				'max_width_mm'   => array( __( 'Maximum width, mm (0 = no limit)', 'podstudio-3d' ), '' ),
				'max_height_mm'  => array( __( 'Maximum height, mm (0 = no limit)', 'podstudio-3d' ), '' ),
				'photo_colors'   => array( __( 'Colours counted for a photo', 'podstudio-3d' ), '' ),
				'stitch_density' => array( __( 'Stitch density (stitches per mm²)', 'podstudio-3d' ), '' ),
			),
		);
	}

	public static function handle_save(): void {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'podstudio-3d' ), 403 );
		}
		check_admin_referer( self::ACTION );
		if ( isset( $_POST['reset'] ) ) {
			delete_option( Techniques::OPTION );
		} else {
			$raw = isset( $_POST['techniques'] ) && is_array( $_POST['techniques'] ) ? wp_unslash( $_POST['techniques'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by Techniques::sanitize().
			$list = array();
			foreach ( $raw as $row ) {
				if ( ! is_array( $row ) || ! empty( $row['delete'] ) ) {
					continue;
				}
				$row['enabled']         = ! empty( $row['enabled'] );
				$row['allow_photos']    = ! empty( $row['allow_photos'] );
				$row['allow_gradients'] = ! empty( $row['allow_gradients'] );
				$list[]                 = $row;
			}
			update_option( Techniques::OPTION, Techniques::sanitize( $list ), false );
		}
		wp_safe_redirect( add_query_arg( 'updated', '1', admin_url( 'admin.php?page=' . AdminMenu::SLUG . '-settings&tab=techniques' ) ) );
		exit;
	}

	public function render(): void {
		$list = Techniques::all();
		if ( isset( $_GET['updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Techniques saved.', 'podstudio-3d' ) . '</p></div>';
		}
		?>
		<p class="description podstudio-tech-intro">
			<?php esc_html_e( 'The customer picks one of these techniques for each print area; the price is computed live in the studio and again by the server. Offer them per product in Product data → PODStudio. Products without any technique keep the simple area fees.', 'podstudio-3d' ); ?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="podstudio-techs">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
			<?php wp_nonce_field( self::ACTION ); ?>
			<div class="podstudio-techs__list">
				<?php
				foreach ( $list as $i => $t ) {
					$this->card( (string) $i, $t );
				}
				?>
			</div>
			<template id="podstudio-tech-template">
				<?php $this->card( '__i__', Techniques::sanitize_one( array( 'id' => '', 'name' => '' ) ), true ); ?>
			</template>
			<p>
				<button type="button" class="button podstudio-tech-add"><?php esc_html_e( 'Add a technique', 'podstudio-3d' ); ?></button>
			</p>
			<p class="submit">
				<?php submit_button( __( 'Save techniques', 'podstudio-3d' ), 'primary', 'submit', false ); ?>
				<button type="submit" name="reset" value="1" class="button-link podstudio-tech-reset" onclick="return confirm(<?php echo esc_attr( wp_json_encode( __( 'Replace all techniques with the default catalogue?', 'podstudio-3d' ) ) ); ?>);"><?php esc_html_e( 'Restore the default catalogue', 'podstudio-3d' ); ?></button>
			</p>
		</form>
		<script>
			( function () {
				var list = document.querySelector( '.podstudio-techs__list' );
				var tpl = document.getElementById( 'podstudio-tech-template' );
				document.querySelector( '.podstudio-tech-add' ).addEventListener( 'click', function () {
					var n = list.children.length + Date.now() % 1000;
					var wrap = document.createElement( 'div' );
					wrap.innerHTML = tpl.innerHTML.replace( /__i__/g, String( n ) );
					var card = wrap.firstElementChild;
					list.appendChild( card );
					card.open = true;
					card.querySelector( 'input[type=text]' ).focus();
				} );
			} )();
		</script>
		<?php
	}

	/**
	 * @param array<string, mixed> $t
	 */
	private function card( string $i, array $t, bool $open = false ): void {
		$name     = static fn( string $field ): string => 'techniques[' . $i . '][' . $field . ']';
		$pairs    = static fn( array $rows, string $k, string $v ): string => implode( "\n", array_map( static fn( $r ) => ( $r[ $k ] + 0 ) . ' = ' . ( $r[ $v ] + 0 ), $rows ) );
		$currency = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol() ) : '';
		?>
		<details class="podstudio-tech" <?php echo $open ? 'open' : ''; ?>>
			<summary>
				<span class="podstudio-tech__name"><?php echo esc_html( '' !== $t['name'] ? $t['name'] : __( 'New technique', 'podstudio-3d' ) ); ?></span>
				<code><?php echo esc_html( $t['id'] ); ?></code>
				<?php if ( ! $t['enabled'] ) : ?>
					<span class="podstudio-tech__off"><?php esc_html_e( 'Disabled', 'podstudio-3d' ); ?></span>
				<?php endif; ?>
				<span class="podstudio-tech__summary"><?php echo esc_html( $t['description'] ); ?></span>
			</summary>
			<div class="podstudio-tech__grid">
				<label><?php esc_html_e( 'Name', 'podstudio-3d' ); ?> <input type="text" name="<?php echo esc_attr( $name( 'name' ) ); ?>" value="<?php echo esc_attr( $t['name'] ); ?>" required /></label>
				<label><?php esc_html_e( 'Identifier', 'podstudio-3d' ); ?> <input type="text" name="<?php echo esc_attr( $name( 'id' ) ); ?>" value="<?php echo esc_attr( $t['id'] ); ?>" pattern="[a-z0-9_-]{1,32}" required /></label>
				<label class="podstudio-tech__wide"><?php esc_html_e( 'Description shown to customers', 'podstudio-3d' ); ?> <input type="text" name="<?php echo esc_attr( $name( 'description' ) ); ?>" value="<?php echo esc_attr( $t['description'] ); ?>" maxlength="240" /></label>
				<label><?php esc_html_e( 'Icon', 'podstudio-3d' ); ?>
					<select name="<?php echo esc_attr( $name( 'icon' ) ); ?>">
						<?php foreach ( array( 'layers', 'shirt', 'grid', 'sparkle', 'text', 'wand', 'shapes', 'magic', 'cube' ) as $icon ) : ?>
							<option value="<?php echo esc_attr( $icon ); ?>" <?php selected( $t['icon'], $icon ); ?>><?php echo esc_html( $icon ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<div class="podstudio-tech__checks">
					<label><input type="checkbox" name="<?php echo esc_attr( $name( 'enabled' ) ); ?>" value="1" <?php checked( $t['enabled'] ); ?> /> <?php esc_html_e( 'Enabled', 'podstudio-3d' ); ?></label>
					<label><input type="checkbox" name="<?php echo esc_attr( $name( 'allow_photos' ) ); ?>" value="1" <?php checked( $t['allow_photos'] ); ?> /> <?php esc_html_e( 'Photos possible', 'podstudio-3d' ); ?></label>
					<label><input type="checkbox" name="<?php echo esc_attr( $name( 'allow_gradients' ) ); ?>" value="1" <?php checked( $t['allow_gradients'] ); ?> /> <?php esc_html_e( 'Gradients and glows possible', 'podstudio-3d' ); ?></label>
				</div>
			</div>
			<?php foreach ( self::fields() as $group => $fields ) : ?>
				<h4><?php echo esc_html( $group ); ?></h4>
				<div class="podstudio-tech__grid">
					<?php foreach ( $fields as $field => [ $label, $help ] ) : ?>
						<label title="<?php echo esc_attr( $help ); ?>">
							<?php echo esc_html( $label ); ?>
							<span class="podstudio-tech__input">
								<input type="number" step="any" min="0" name="<?php echo esc_attr( $name( $field ) ); ?>" value="<?php echo esc_attr( (string) ( $t[ $field ] + 0 ) ); ?>" />
								<?php if ( isset( Techniques::PRICE_FIELDS[ $field ] ) ) : ?>
									<em><?php echo esc_html( $currency ); ?></em>
								<?php endif; ?>
							</span>
						</label>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>
			<div class="podstudio-tech__grid">
				<label>
					<?php esc_html_e( 'Size tiers (replace the price per cm²)', 'podstudio-3d' ); ?>
					<textarea rows="4" name="<?php echo esc_attr( $name( 'tiers' ) ); ?>" placeholder="<?php echo esc_attr( "100 = 5\n300 = 8\n900 = 12" ); ?>"><?php echo esc_textarea( $pairs( $t['tiers'], 'max_cm2', 'price' ) ); ?></textarea>
					<small><?php esc_html_e( 'One per line: up to N cm² = price.', 'podstudio-3d' ); ?></small>
				</label>
				<label>
					<?php esc_html_e( 'Quantity discounts', 'podstudio-3d' ); ?>
					<textarea rows="4" name="<?php echo esc_attr( $name( 'discounts' ) ); ?>" placeholder="<?php echo esc_attr( "10 = 5\n50 = 15" ); ?>"><?php echo esc_textarea( $pairs( $t['discounts'], 'min_qty', 'percent' ) ); ?></textarea>
					<small><?php esc_html_e( 'One per line: from N units = % off.', 'podstudio-3d' ); ?></small>
				</label>
			</div>
			<p><label class="podstudio-tech__delete"><input type="checkbox" name="<?php echo esc_attr( $name( 'delete' ) ); ?>" value="1" /> <?php esc_html_e( 'Delete this technique when saving', 'podstudio-3d' ); ?></label></p>
		</details>
		<?php
	}
}
