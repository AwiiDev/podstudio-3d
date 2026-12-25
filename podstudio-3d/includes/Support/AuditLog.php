<?php
/**
 * Administrative audit trail. Never pass secrets, API keys or licence keys in $context.
 *
 * @package PODStudio
 */

namespace PODStudio\Support;

defined( 'ABSPATH' ) || exit;

final class AuditLog {

	/**
	 * @param array<string, mixed> $context
	 */
	public static function record( string $action, string $object_type = '', string $object_id = '', array $context = array() ): void {
		global $wpdb;
		$wpdb->insert(
			Db::audit_log(),
			array(
				'user_id'     => get_current_user_id(),
				'action'      => substr( $action, 0, 64 ),
				'object_type' => substr( $object_type, 0, 32 ),
				'object_id'   => substr( $object_id, 0, 64 ),
				'context'     => $context ? wp_json_encode( $context ) : null,
				'created_at'  => Db::now(),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public static function recent( int $limit = 20 ): array {
		global $wpdb;
		$table = Db::audit_log();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", $limit ), ARRAY_A );
	}
}
