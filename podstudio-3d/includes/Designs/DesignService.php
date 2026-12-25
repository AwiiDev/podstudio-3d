<?php
/**
 * Use cases around designs: save, attach renders, finalize into the cart.
 *
 * Every method re-checks ownership and recomputes validation and prices on the server.
 *
 * @package PODStudio
 */

namespace PODStudio\Designs;

use InvalidArgumentException;
use PODStudio\Products\Pricing;
use PODStudio\Products\ProductConfig;
use PODStudio\Security\Ownership;
use PODStudio\Storage\FileStore;
use PODStudio\Support\Settings;
use RuntimeException;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class DesignService {

	public const PREVIEW_ZONE = 'mockup';

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public static function load_accessible( string $uuid ) {
		$design = DesignRepository::find_by_uuid( $uuid );
		// Same response for "missing" and "not yours", so UUIDs cannot be probed.
		if ( ! $design || ! Ownership::can_access( $design ) ) {
			return new WP_Error( 'podstudio_not_found', __( 'Design not found.', 'podstudio-3d' ), array( 'status' => 404 ) );
		}
		return $design;
	}

	/**
	 * @param array<string, mixed> $design
	 * @return array<string, mixed>|WP_Error Config of the design's product.
	 */
	public static function config_for( array $design ) {
		$config = ProductConfig::enabled_for( (int) $design['product_id'] );
		if ( ! $config ) {
			return new WP_Error( 'podstudio_product_unavailable', __( 'Customization is not available for this product.', 'podstudio-3d' ), array( 'status' => 409 ) );
		}
		return $config;
	}

	/**
	 * @param array<string, mixed> $design
	 * @param mixed                $raw_document
	 * @return array<string, mixed>|WP_Error
	 */
	public static function save( array $design, int $expected_revision, int $variation_id, $raw_document ) {
		if ( DesignRepository::STATUS_DRAFT !== $design['status'] ) {
			return new WP_Error( 'podstudio_locked', __( 'This design can no longer be edited.', 'podstudio-3d' ), array( 'status' => 409 ) );
		}
		$config = self::config_for( $design );
		if ( is_wp_error( $config ) ) {
			return $config;
		}
		$variation_id = self::valid_variation( (int) $design['product_id'], $variation_id );

		$zones = ProductConfig::zones_by_id( $config );
		try {
			$document = DesignDocument::normalize( $raw_document, $zones );
		} catch ( InvalidArgumentException $e ) {
			return new WP_Error( 'podstudio_invalid_document', __( 'The design could not be saved because it contains invalid data.', 'podstudio-3d' ), array( 'status' => 400, 'reason' => $e->getMessage() ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		}
		if ( strlen( DesignRepository::encode( $document ) ) > DesignDocument::MAX_JSON_BYTES ) {
			return new WP_Error( 'podstudio_too_large', __( 'This design is too large.', 'podstudio-3d' ), array( 'status' => 413 ) );
		}

		$files = self::accessible_uploads( $design, DesignDocument::referenced_files( $document ) );
		if ( count( $files ) !== count( DesignDocument::referenced_files( $document ) ) ) {
			// A referenced image is missing or belongs to someone else: refuse instead of storing a dangling reference.
			return new WP_Error( 'podstudio_invalid_image', __( 'An image in your design is not available.', 'podstudio-3d' ), array( 'status' => 400 ) );
		}
		$validation = self::with_technique_issues( DesignDocument::validate( $document, $zones, $files, (bool) Settings::get( 'block_low_dpi' ) ), $config, $document );

		$revision = DesignRepository::save_draft( $design, $expected_revision, $variation_id, $document, $validation, array_map( static fn( $f ) => (int) $f['id'], array_values( $files ) ) );
		if ( null === $revision ) {
			$current = DesignRepository::find( (int) $design['id'] );
			return new WP_Error(
				'podstudio_conflict',
				__( 'This design was changed somewhere else (another tab or device).', 'podstudio-3d' ),
				array(
					'status'          => 409,
					'currentRevision' => $current ? (int) $current['revision'] : null,
				)
			);
		}
		return array(
			'revision'   => $revision,
			'validation' => $validation,
			'pricing'    => Pricing::surcharge( $config, $document ),
		);
	}

	/**
	 * Stores a PNG produced by the studio for the current draft revision.
	 *
	 * @param array<string, mixed> $design
	 * @return array<string, mixed>|WP_Error
	 */
	public static function attach_render( array $design, int $revision, string $kind, string $zone_id, string $tmp_path ) {
		if ( DesignRepository::STATUS_DRAFT !== $design['status'] ) {
			return new WP_Error( 'podstudio_locked', __( 'This design can no longer be edited.', 'podstudio-3d' ), array( 'status' => 409 ) );
		}
		if ( (int) $design['revision'] !== $revision ) {
			return new WP_Error( 'podstudio_conflict', __( 'The design changed while it was being exported. Please try again.', 'podstudio-3d' ), array( 'status' => 409 ) );
		}
		$config = self::config_for( $design );
		if ( is_wp_error( $config ) ) {
			return $config;
		}
		$zones      = ProductConfig::zones_by_id( $config );
		$max_pixels = 0;

		try {
			if ( FileStore::KIND_PRINT === $kind ) {
				if ( ! isset( $zones[ $zone_id ] ) ) {
					return new WP_Error( 'podstudio_unknown_zone', __( 'Unknown print area.', 'podstudio-3d' ), array( 'status' => 400 ) );
				}
				$expected   = ProductConfig::print_pixels( $zones[ $zone_id ] );
				$max_pixels = $expected[0] * $expected[1];
				$info       = FileStore::inspect_image( $tmp_path, self::max_render_bytes(), $max_pixels );
				// Browsers cap canvas size, so a smaller render is accepted if the aspect ratio matches;
				// its real resolution is recorded and surfaced as a warning.
				$scale = $info['width'] / $expected[0];
				if ( $info['width'] > $expected[0] || $info['width'] < 64 || abs( $info['height'] - $expected[1] * $scale ) > 2 ) {
					return new WP_Error( 'podstudio_bad_render', __( 'The print file does not match the print area dimensions.', 'podstudio-3d' ), array( 'status' => 400 ) );
				}
			} elseif ( FileStore::KIND_PREVIEW === $kind ) {
				$zone_id = self::PREVIEW_ZONE;
				$info    = FileStore::inspect_image( $tmp_path, 8 * MB_IN_BYTES );
				if ( $info['width'] > 2048 || $info['height'] > 2048 ) {
					return new WP_Error( 'podstudio_bad_render', __( 'The preview image is too large.', 'podstudio-3d' ), array( 'status' => 400 ) );
				}
			} else {
				return new WP_Error( 'podstudio_bad_kind', __( 'Unknown file type.', 'podstudio-3d' ), array( 'status' => 400 ) );
			}
			$row = FileStore::store_render( $tmp_path, $design, $kind, $zone_id, null, self::max_render_bytes(), $max_pixels );
		} catch ( RuntimeException $e ) {
			return new WP_Error( 'podstudio_upload_failed', $e->getMessage(), array( 'status' => 400 ) );
		}

		return array(
			'id'     => $row['uuid'],
			'kind'   => $kind,
			'zone'   => $zone_id,
			'width'  => (int) $row['width'],
			'height' => (int) $row['height'],
		);
	}

	/**
	 * Validates the current draft, freezes it as a snapshot and adds it to the WooCommerce cart.
	 *
	 * @param array<string, mixed>  $design
	 * @param array<string, string> $attributes Variation attributes chosen by the customer.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function add_to_cart( array $design, int $revision, int $variation_id, int $quantity, array $attributes ) {
		if ( DesignRepository::STATUS_DRAFT !== $design['status'] ) {
			return new WP_Error( 'podstudio_locked', __( 'This design can no longer be edited.', 'podstudio-3d' ), array( 'status' => 409 ) );
		}
		if ( (int) $design['revision'] !== $revision ) {
			return new WP_Error( 'podstudio_conflict', __( 'Your latest changes are not saved yet. Please try again.', 'podstudio-3d' ), array( 'status' => 409 ) );
		}
		$config = self::config_for( $design );
		if ( is_wp_error( $config ) ) {
			return $config;
		}

		$product = wc_get_product( (int) $design['product_id'] );
		if ( ! $product ) {
			return new WP_Error( 'podstudio_product_unavailable', __( 'This product is no longer available.', 'podstudio-3d' ), array( 'status' => 409 ) );
		}
		$variation_attributes = array();
		if ( $product->is_type( 'variable' ) ) {
			$variation_id = self::valid_variation( (int) $product->get_id(), $variation_id );
			if ( ! $variation_id ) {
				return new WP_Error( 'podstudio_choose_variation', __( 'Please choose your product options (size, colour…).', 'podstudio-3d' ), array( 'status' => 400 ) );
			}
			foreach ( wc_get_product_variation_attributes( $variation_id ) as $key => $value ) {
				if ( '' === $value ) {
					// "Any …" attribute: the customer's choice is required.
					$value = isset( $attributes[ $key ] ) ? wc_clean( (string) $attributes[ $key ] ) : '';
					if ( '' === $value ) {
						return new WP_Error( 'podstudio_choose_variation', __( 'Please choose your product options (size, colour…).', 'podstudio-3d' ), array( 'status' => 400 ) );
					}
				}
				$variation_attributes[ $key ] = $value;
			}
		} else {
			$variation_id = 0;
		}
		$purchasable = $variation_id ? wc_get_product( $variation_id ) : $product;
		if ( ! $purchasable || ! $purchasable->is_purchasable() || ! $purchasable->is_in_stock() || ! $purchasable->has_enough_stock( $quantity ) ) {
			return new WP_Error( 'podstudio_not_purchasable', __( 'This product option is not available in the requested quantity.', 'podstudio-3d' ), array( 'status' => 409 ) );
		}

		$zones    = ProductConfig::zones_by_id( $config );
		$document = $design['document'];
		$refs     = DesignDocument::referenced_files( $document );
		$files    = self::accessible_uploads( $design, $refs );
		$check    = self::with_technique_issues( DesignDocument::validate( $document, $zones, $files, (bool) Settings::get( 'block_low_dpi' ) ), $config, $document );
		if ( ! $check['valid'] ) {
			return new WP_Error( 'podstudio_invalid_design', __( 'Please fix the issues in your design first.', 'podstudio-3d' ), array( 'status' => 422, 'validation' => $check ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		}

		$prints   = FileStore::renders_for( (int) $design['id'], $revision, FileStore::KIND_PRINT );
		$previews = FileStore::renders_for( (int) $design['id'], $revision, FileStore::KIND_PREVIEW );
		$used     = DesignDocument::used_zones( $document );
		foreach ( $used as $zone_id ) {
			if ( ! isset( $prints[ $zone_id ] ) ) {
				return new WP_Error( 'podstudio_missing_print', __( 'The print files are missing. Please try again.', 'podstudio-3d' ), array( 'status' => 409 ) );
			}
			$expected = ProductConfig::print_pixels( $zones[ $zone_id ] );
			if ( (int) $prints[ $zone_id ]['width'] < $expected[0] ) {
				$dpi                = (int) floor( $prints[ $zone_id ]['width'] / ( $zones[ $zone_id ]['width_mm'] / 25.4 ) );
				$check['warnings'][] = array(
					'code'     => 'render_downscaled',
					'zone'     => $zone_id,
					'objectId' => '',
					/* translators: 1: print area name, 2: DPI */
					'message'  => sprintf( __( 'The print file for "%1$s" was generated at %2$d DPI because of browser limits.', 'podstudio-3d' ), $zones[ $zone_id ]['name'], $dpi ),
					'data'     => (object) array( 'dpi' => $dpi ),
				);
			}
		}
		// Renders of zones that are no longer used are not part of the order.
		$renders = array_values( array_intersect_key( $prints, array_flip( $used ) ) );
		if ( isset( $previews[ self::PREVIEW_ZONE ] ) ) {
			$renders[] = $previews[ self::PREVIEW_ZONE ];
		}

		$pricing  = Pricing::surcharge( $config, $document, $quantity );
		$snapshot = DesignRepository::create_snapshot( $design, $variation_id, $check, $pricing, $renders, array_map( static fn( $f ) => (int) $f['id'], array_values( $files ) ) );

		if ( ! function_exists( 'wc_load_cart' ) ) {
			DesignRepository::delete( (int) $snapshot['id'] );
			return new WP_Error( 'podstudio_cart_unavailable', __( 'The cart is not available.', 'podstudio-3d' ), array( 'status' => 500 ) );
		}
		wc_load_cart();
		$key = WC()->cart->add_to_cart(
			(int) $product->get_id(),
			$quantity,
			$variation_id,
			$variation_attributes,
			array(
				\PODStudio\Woo\CartIntegration::ITEM_KEY => array(
					'design' => $snapshot['uuid'],
				),
			)
		);
		if ( ! $key ) {
			$notices = function_exists( 'wc_get_notices' ) ? wc_get_notices( 'error' ) : array();
			wc_clear_notices();
			DesignRepository::delete( (int) $snapshot['id'] );
			$message = $notices ? wp_strip_all_tags( (string) ( $notices[0]['notice'] ?? '' ) ) : __( 'The product could not be added to the cart.', 'podstudio-3d' );
			return new WP_Error( 'podstudio_cart_failed', $message, array( 'status' => 409 ) );
		}
		WC()->cart->calculate_totals();

		return array(
			'designId'   => $snapshot['uuid'],
			'cartUrl'    => wc_get_cart_url(),
			'cartKey'    => $key,
			'validation' => $check,
			'pricing'    => $pricing,
		);
	}

	/**
	 * Upload rows referenced by a document that the design's owner may use.
	 *
	 * @param array<string, mixed> $design
	 * @param string[]             $uuids
	 * @return array<string, array<string, mixed>> Keyed by uuid.
	 */
	public static function accessible_uploads( array $design, array $uuids ): array {
		$rows = FileStore::find_many_by_uuid( $uuids );
		$out  = array();
		foreach ( $rows as $uuid => $row ) {
			$same_owner = ( (int) $design['owner_user_id'] > 0 )
				? (int) $row['owner_user_id'] === (int) $design['owner_user_id']
				: ( '' !== $design['owner_token_hash'] && hash_equals( (string) $design['owner_token_hash'], (string) $row['owner_token_hash'] ) );
			if ( FileStore::KIND_UPLOAD === $row['kind'] && $same_owner ) {
				$out[ $uuid ] = $row;
			}
		}
		return $out;
	}

	/**
	 * Returns $variation_id when it is a variation of $product_id, 0 otherwise.
	 */
	public static function valid_variation( int $product_id, int $variation_id ): int {
		if ( $variation_id <= 0 ) {
			return 0;
		}
		$variation = wc_get_product( $variation_id );
		return ( $variation && $variation->is_type( 'variation' ) && $variation->get_parent_id() === $product_id ) ? $variation_id : 0;
	}

	/**
	 * Adds the production limits of the chosen decoration techniques to a validation result.
	 *
	 * @param array<string, mixed> $validation
	 * @param array<string, mixed> $config
	 * @param array<string, mixed> $document
	 * @return array<string, mixed>
	 */
	private static function with_technique_issues( array $validation, array $config, array $document ): array {
		$issues = Pricing::technique_issues( $config, $document );
		if ( $issues ) {
			$validation['errors'] = array_merge( $validation['errors'], $issues );
			$validation['valid']  = false;
		}
		return $validation;
	}

	private static function max_render_bytes(): int {
		return (int) min( wp_max_upload_size(), 80 * MB_IN_BYTES );
	}
}
