<?php
/**
 * Adds the "Customize" button on enabled product pages and loads the studio there only.
 *
 * Only a small module (the loader) is enqueued with the page; React, Konva and Three.js are fetched
 * when the customer opens the studio. Boot data is public product information, so the page stays
 * cacheable for guests; the REST nonce is only added for logged-in users.
 *
 * @package PODStudio
 */

namespace PODStudio\Frontend;

use PODStudio\License\LicenseManager;
use PODStudio\Products\ProductConfig;
use PODStudio\Rest\RestRoutes;
use PODStudio\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class StudioLoader {

	private ?array $boot = null;

	public function __construct( private LicenseManager $license ) {}

	public function register(): void {
		add_action( 'woocommerce_after_add_to_cart_button', array( $this, 'button' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_footer', array( $this, 'boot_data' ), 5 );
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public static function manifest(): ?array {
		static $manifest = false;
		if ( false === $manifest ) {
			$file     = PODSTUDIO_DIR . 'assets/build/.vite/manifest.json';
			$data     = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$manifest = is_array( $data ) ? $data : null;
		}
		return $manifest;
	}

	private function current_config(): ?array {
		if ( ! is_product() || ! $this->license->studio_enabled() ) {
			return null;
		}
		return ProductConfig::enabled_for( (int) get_queried_object_id() );
	}

	/**
	 * Builds the boot data once per request. Block themes render the template (and therefore the
	 * add-to-cart hooks) before wp_enqueue_scripts, so both entry points call this.
	 */
	private function prepare(): bool {
		if ( null !== $this->boot ) {
			return true;
		}
		$config   = $this->current_config();
		$manifest = self::manifest();
		if ( ! $config || ! $manifest || empty( $manifest['src/loader.ts']['file'] ) ) {
			return false;
		}
		$this->boot = $this->build_boot( (int) get_queried_object_id(), $config );
		return true;
	}

	public function enqueue(): void {
		if ( ! $this->prepare() ) {
			return;
		}
		$manifest = self::manifest();
		wp_enqueue_script_module( 'podstudio-loader', PODSTUDIO_URL . 'assets/build/' . $manifest['src/loader.ts']['file'], array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- hashed file name.
		wp_register_style( 'podstudio-button', false, array(), PODSTUDIO_VERSION );
		wp_enqueue_style( 'podstudio-button' );
		wp_add_inline_style( 'podstudio-button', '.podstudio-open{margin-inline-start:8px}.podstudio-open[disabled]{opacity:.6;cursor:progress}' );
	}

	public function button(): void {
		if ( ! $this->prepare() ) {
			return;
		}
		printf(
			'<button type="button" class="button alt podstudio-open" data-podstudio-open>%s</button>',
			esc_html__( 'Customize', 'podstudio-3d' )
		);
	}

	public function boot_data(): void {
		if ( null === $this->boot ) {
			return;
		}
		// JSON in a non-executable script element; wp_json_encode escapes "</" so it cannot break out.
		printf(
			'<script type="application/json" id="podstudio-boot">%s</script><div id="podstudio-root"></div>',
			wp_json_encode( $this->boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		);
	}

	/**
	 * Adds the product photo of a view (largest size up to 2048 px) to the public zone data.
	 *
	 * @param array<string, mixed> $zone
	 * @return array<string, mixed>
	 */
	public static function zone_with_photo( array $zone ): array {
		$zone['photo'] = null;
		if ( $zone['photo_id'] ) {
			$src = wp_get_attachment_image_src( (int) $zone['photo_id'], '2048x2048' );
			if ( ! $src ) {
				$src = wp_get_attachment_image_src( (int) $zone['photo_id'], 'full' );
			}
			if ( $src ) {
				$zone['photo'] = array(
					'url'    => $src[0],
					'width'  => (int) $src[1],
					'height' => (int) $src[2],
				);
			}
		}
		unset( $zone['photo_id'] );
		return $zone;
	}

	/**
	 * @param array<string, mixed> $config
	 * @return array<string, mixed>
	 */
	private function build_boot( int $product_id, array $config ): array {
		$product  = wc_get_product( $product_id );
		$manifest = self::manifest();
		$settings = Settings::all();

		$attributes = array();
		$variations = array();
		if ( $product && $product->is_type( 'variable' ) ) {
			/** @var \WC_Product_Variable $product */
			foreach ( $product->get_variation_attributes() as $name => $options ) {
				$key  = 'attribute_' . sanitize_title( $name );
				$opts = array();
				foreach ( $options as $value ) {
					$label = $value;
					if ( taxonomy_exists( $name ) ) {
						$term  = get_term_by( 'slug', $value, $name );
						$label = $term ? $term->name : $value;
					}
					$opts[] = array(
						'value' => $value,
						'label' => $label,
					);
				}
				$attributes[] = array(
					'key'     => $key,
					'label'   => wc_attribute_label( $name, $product ),
					'options' => $opts,
				);
			}
			foreach ( $product->get_available_variations( 'objects' ) as $variation ) {
				$variations[] = array(
					'id'          => $variation->get_id(),
					'attributes'  => $variation->get_variation_attributes(),
					'price'       => (float) wc_get_price_to_display( $variation ),
					'inStock'     => $variation->is_in_stock(),
					'purchasable' => $variation->is_purchasable(),
				);
			}
		}

		$view      = ProductConfig::view_assets( $config );
		$model_url = $view['model_id'] ? wp_get_attachment_url( $view['model_id'] ) : '';
		$css       = array();
		foreach ( (array) ( $manifest['src/loader.ts']['css'] ?? array() ) as $file ) {
			$css[] = PODSTUDIO_URL . 'assets/build/' . $file;
		}

		return array(
			'version'  => PODSTUDIO_VERSION,
			'restUrl'  => esc_url_raw( rest_url( RestRoutes::NS ) ),
			'nonce'    => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
			'loggedIn' => is_user_logged_in(),
			'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
			'cartUrl'  => wc_get_cart_url(),
			'shopName' => get_bloginfo( 'name' ),
			'logo'     => has_custom_logo() ? wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'medium' ) : '',
			'product'  => array(
				'id'         => $product_id,
				'name'       => $product ? $product->get_name() : '',
				'type'       => $product ? $product->get_type() : 'simple',
				'price'      => $product ? (float) wc_get_price_to_display( $product ) : 0,
				'image'      => $product ? wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_thumbnail' ) : '',
				'attributes' => $attributes,
				'variations' => $variations,
			),
			'config'   => array(
				'baseFee'        => (float) $config['base_fee'],
				'productType'    => $config['product_type'],
				'tintPhotos'     => $config['tint_photos'],
				// "large" keeps 36+ frames light enough to turn smoothly.
				'spin'           => array_values( array_filter( array_map( static fn( $id ) => (string) wp_get_attachment_image_url( $id, 'large' ), $view['spin_ids'] ) ) ),
				'zones'          => array_map( array( self::class, 'zone_with_photo' ), $config['zones'] ),
				'techniques'     => array_values( \PODStudio\Pricing\Techniques::for_product( $config ) ),
				'defaultTechnique' => $config['default_technique'],
				'colorAttribute' => 'attribute_' . $config['color_attribute'],
				'colors'         => (object) $config['colors'],
				'defaultColor'   => $config['default_color'],
				'modelUrl'       => $model_url ? $model_url : '',
			),
			'currency' => array(
				'symbol'    => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
				'position'  => get_option( 'woocommerce_currency_pos', 'left' ),
				'decimals'  => wc_get_price_decimals(),
				'decimal'   => wc_get_price_decimal_separator(),
				'thousand'  => wc_get_price_thousand_separator(),
			),
			'settings' => array(
				'theme'       => $settings['studio_theme'],
				'accent'      => $settings['accent_color'],
				'maxUploadMb' => min( (int) $settings['max_upload_mb'], (int) floor( wp_max_upload_size() / MB_IN_BYTES ) ),
				'blockLowDpi' => (bool) $settings['block_low_dpi'],
				'devMode'     => LicenseManager::STATE_DEVELOPMENT === $this->license->state()['state'],
			),
			'css'      => $css,
			'fonts'    => array_map(
				static fn( $f ) => array(
					'family' => $f['family'],
					'css'    => $f['css'],
				),
				\PODStudio\Fonts\Fonts::custom()
			),
			'emoji'    => \PODStudio\Emoji\EmojiLibrary::boot(),
			'i18n'     => StudioStrings::all(),
		);
	}
}
