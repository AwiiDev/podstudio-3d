<?php
/**
 * Plugin capabilities. Admin screens and admin-only REST routes check MANAGE, never a role name.
 *
 * @package PODStudio
 */

namespace PODStudio\Security;

defined( 'ABSPATH' ) || exit;

final class Capabilities {

	public const MANAGE = 'podstudio_manage';

	public static function grant(): void {
		foreach ( array( 'administrator', 'shop_manager' ) as $role_name ) {
			$role = get_role( $role_name );
			if ( $role && ! $role->has_cap( self::MANAGE ) ) {
				$role->add_cap( self::MANAGE );
			}
		}
	}

	public static function revoke(): void {
		foreach ( array( 'administrator', 'shop_manager' ) as $role_name ) {
			$role = get_role( $role_name );
			if ( $role ) {
				$role->remove_cap( self::MANAGE );
			}
		}
	}

	public static function current_user_can_manage(): bool {
		return current_user_can( self::MANAGE );
	}
}
