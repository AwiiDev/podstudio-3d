<?php
/**
 * Plugin-wide settings with typed defaults and sanitization.
 *
 * @package PODStudio
 */

namespace PODStudio\Support;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION = 'podstudio_settings';

	/**
	 * Fonts bundled with the studio (all SIL Open Font License). The server rejects any other family.
	 */
	public const FONTS = array( 'Inter', 'Oswald', 'Bebas Neue', 'Roboto Slab', 'Pacifico', 'Permanent Marker', 'Lobster', 'Playfair Display' );

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'guest_designs'           => true,
			'max_upload_mb'           => 15,
			'max_upload_megapixels'   => 40,
			'draft_retention_days'    => 30,
			'default_print_dpi'       => 300,
			'block_low_dpi'           => false,
			'auto_prepare_production' => true,
			'uploads_per_hour'        => 60,
			'designs_per_hour'        => 30,
			'studio_theme'            => 'dark',
			'accent_color'            => '#5E17EB',
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * @return mixed
	 */
	public static function get( string $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $input ): array {
		$d   = self::defaults();
		$int = static fn( string $k, int $min, int $max ): int => max( $min, min( $max, (int) ( $input[ $k ] ?? $d[ $k ] ) ) );

		$accent = sanitize_hex_color( (string) ( $input['accent_color'] ?? '' ) );

		return array(
			'guest_designs'           => ! empty( $input['guest_designs'] ),
			'max_upload_mb'           => $int( 'max_upload_mb', 1, 100 ),
			'max_upload_megapixels'   => $int( 'max_upload_megapixels', 1, 150 ),
			'draft_retention_days'    => $int( 'draft_retention_days', 1, 3650 ),
			'default_print_dpi'       => $int( 'default_print_dpi', 72, 1200 ),
			'block_low_dpi'           => ! empty( $input['block_low_dpi'] ),
			'auto_prepare_production' => ! empty( $input['auto_prepare_production'] ),
			'uploads_per_hour'        => $int( 'uploads_per_hour', 1, 10000 ),
			'designs_per_hour'        => $int( 'designs_per_hour', 1, 10000 ),
			'studio_theme'            => in_array( $input['studio_theme'] ?? '', array( 'dark', 'light' ), true ) ? $input['studio_theme'] : 'dark',
			'accent_color'            => $accent ? $accent : $d['accent_color'],
		);
	}
}
