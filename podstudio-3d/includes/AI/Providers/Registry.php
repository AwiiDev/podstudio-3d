<?php
/**
 * Available AI provider adapters. Third parties can add their own with the podstudio_ai_providers filter.
 *
 * @package PODStudio
 */

namespace PODStudio\AI\Providers;

use PODStudio\License\LicenseManager;

defined( 'ABSPATH' ) || exit;

final class Registry {

	/** @var array<string, ProviderInterface>|null */
	private static ?array $providers = null;

	/**
	 * @return array<string, ProviderInterface>
	 */
	public static function all(): array {
		if ( null === self::$providers ) {
			$list = array( new StabilityProvider(), new RemoveBgProvider(), new OpenAIProvider(), new MeshyProvider() );
			if ( LicenseManager::is_development_site() ) {
				$list[] = new MockProvider();
			}
			/**
			 * Filters the AI providers. Each must implement ProviderInterface.
			 *
			 * @param ProviderInterface[] $list
			 */
			$list            = (array) apply_filters( 'podstudio_ai_providers', $list );
			self::$providers = array();
			foreach ( $list as $p ) {
				if ( $p instanceof ProviderInterface ) {
					self::$providers[ $p->id() ] = $p;
				}
			}
		}
		return self::$providers;
	}

	public static function get( string $id ): ?ProviderInterface {
		return self::all()[ $id ] ?? null;
	}

	/**
	 * @return string[]
	 */
	public static function ids_for( string $op ): array {
		$ids = array();
		foreach ( self::all() as $id => $p ) {
			if ( in_array( $op, $p->operations(), true ) ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}
}
