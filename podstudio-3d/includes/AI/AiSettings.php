<?php
/**
 * AI configuration: which provider handles each operation, API keys, quotas and cost estimates.
 *
 * API keys are server-side only: stored in a non-autoloaded option (or, preferably, wp-config.php
 * constants, which take precedence) and never sent to the browser or written to logs.
 *
 * @package PODStudio
 */

namespace PODStudio\AI;

use PODStudio\License\LicenseManager;

defined( 'ABSPATH' ) || exit;

final class AiSettings {

	public const OPTION = 'podstudio_ai';

	/** Customer-facing operations, then merchant operations. */
	public const OPS = array( 'remove_bg', 'upscale', 'generate', 'model3d', 'photo_bg' );

	public const KEY_CONSTANTS = array(
		'stability' => 'PODSTUDIO_STABILITY_API_KEY',
		'removebg'  => 'PODSTUDIO_REMOVEBG_API_KEY',
		'openai'    => 'PODSTUDIO_OPENAI_API_KEY',
		'meshy'     => 'PODSTUDIO_MESHY_API_KEY',
	);

	/**
	 * Indicative cost per call in USD, editable by the merchant. Provider prices change: always check the
	 * provider's current price list; these figures only drive the estimates shown in the dashboard.
	 *
	 * @return array<string, float>
	 */
	public static function default_costs(): array {
		return array(
			'stability:remove_bg' => 0.02,
			'stability:upscale'   => 0.02,
			'stability:generate'  => 0.03,
			'stability:model3d'   => 0.10,
			'stability:photo_bg'  => 0.02,
			'removebg:remove_bg'  => 0.20,
			'removebg:photo_bg'   => 0.20,
			'openai:generate'     => 0.07,
			'meshy:model3d'       => 0.60,
			'mock:remove_bg'      => 0,
			'mock:upscale'        => 0,
			'mock:generate'       => 0,
			'mock:model3d'        => 0,
			'mock:photo_bg'       => 0,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'providers'        => array_fill_keys( self::OPS, 'none' ),
			'keys'             => array(),
			'customer_daily'   => 10,
			'guest_daily'      => 3,
			'global_daily'     => 200,
			'allow_guests'     => true,
			'generate_suffix'  => 'high quality illustration for print on a T-shirt, centered, clean edges',
			'blocked_words'    => '',
			'costs'            => self::default_costs(),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		$all    = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		$all['providers'] = array_merge( self::defaults()['providers'], (array) $all['providers'] );
		$all['costs']     = array_merge( self::default_costs(), (array) $all['costs'] );
		return $all;
	}

	public static function provider_for( string $op ): string {
		$p = (string) ( self::all()['providers'][ $op ] ?? 'none' );
		// The mock provider never runs outside a local development site.
		if ( 'mock' === $p && ! LicenseManager::is_development_site() ) {
			return 'none';
		}
		return $p;
	}

	public static function key( string $provider ): string {
		$const = self::KEY_CONSTANTS[ $provider ] ?? '';
		if ( $const && defined( $const ) && constant( $const ) ) {
			return (string) constant( $const );
		}
		return (string) ( self::all()['keys'][ $provider ] ?? '' );
	}

	public static function key_from_constant( string $provider ): bool {
		$const = self::KEY_CONSTANTS[ $provider ] ?? '';
		return $const && defined( $const ) && constant( $const );
	}

	/**
	 * Stores an API key from an admin screen other than the settings form (the product page). When no
	 * provider is chosen yet for an operation this provider supports, it becomes that provider.
	 *
	 * @param string[] $ops Operations to assign to this provider when they have none.
	 */
	public static function save_key( string $provider, string $key, array $ops = array() ): bool {
		$key = trim( $key );
		if ( ! isset( self::KEY_CONSTANTS[ $provider ] ) || ! preg_match( '/^[!-~]{8,300}$/', $key ) ) {
			return false;
		}
		$all                     = self::all();
		$all['keys'][ $provider ] = $key;
		foreach ( $ops as $op ) {
			if ( 'none' === ( $all['providers'][ $op ] ?? 'none' ) && in_array( $op, Providers\Registry::get( $provider )?->operations() ?? array(), true ) ) {
				$all['providers'][ $op ] = $provider;
			}
		}
		// Through the same sanitizer as the settings form (which may also run as the option filter).
		update_option( self::OPTION, self::sanitize( $all ), false );
		return self::key( $provider ) === $key || self::key_from_constant( $provider );
	}

	public static function cost( string $provider, string $op ): float {
		return (float) ( self::all()['costs'][ "$provider:$op" ] ?? 0 );
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $input ): array {
		$current   = self::all();
		$providers = array();
		foreach ( self::OPS as $op ) {
			$p                 = sanitize_key( (string) ( $input['providers'][ $op ] ?? 'none' ) );
			$allowed           = array_merge( array( 'none' ), Providers\Registry::ids_for( $op ) );
			$providers[ $op ]  = in_array( $p, $allowed, true ) ? $p : 'none';
		}
		$keys = (array) $current['keys'];
		foreach ( array_keys( self::KEY_CONSTANTS ) as $provider ) {
			$new = trim( (string) ( $input['keys'][ $provider ] ?? '' ) );
			if ( '__delete__' === $new ) {
				unset( $keys[ $provider ] );
			} elseif ( '' !== $new && preg_match( '/^[\x21-\x7E]{8,300}$/', $new ) ) {
				// Empty field = keep the stored key (the form never echoes keys back).
				$keys[ $provider ] = $new;
			}
		}
		$costs = array();
		foreach ( self::default_costs() as $k => $default ) {
			$v           = $input['costs'][ $k ] ?? $current['costs'][ $k ] ?? $default;
			$costs[ $k ] = round( max( 0, min( 100, (float) $v ) ), 4 );
		}
		$int = static fn( string $k, int $min, int $max ): int => max( $min, min( $max, (int) ( $input[ $k ] ?? $current[ $k ] ) ) );
		return array(
			'providers'       => $providers,
			'keys'            => $keys,
			'customer_daily'  => $int( 'customer_daily', 0, 1000 ),
			'guest_daily'     => $int( 'guest_daily', 0, 1000 ),
			'global_daily'    => $int( 'global_daily', 0, 100000 ),
			'allow_guests'    => ! empty( $input['allow_guests'] ),
			'generate_suffix' => substr( sanitize_text_field( (string) ( $input['generate_suffix'] ?? '' ) ), 0, 300 ),
			'blocked_words'   => substr( sanitize_textarea_field( (string) ( $input['blocked_words'] ?? '' ) ), 0, 5000 ),
			'costs'           => $costs,
		);
	}

	/**
	 * Operations available to customers in the studio right now.
	 *
	 * @return string[]
	 */
	public static function customer_ops(): array {
		$ops = array();
		foreach ( array( 'remove_bg', 'upscale', 'generate' ) as $op ) {
			$provider = self::provider_for( $op );
			if ( 'none' !== $provider && Providers\Registry::get( $provider )?->is_configured() ) {
				$ops[] = $op;
			}
		}
		return $ops;
	}
}
