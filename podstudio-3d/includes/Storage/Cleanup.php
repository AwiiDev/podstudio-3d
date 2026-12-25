<?php
/**
 * Retention: removes stale drafts, abandoned cart snapshots and orphaned uploads.
 * Designs linked to an order are never removed automatically.
 *
 * @package PODStudio
 */

namespace PODStudio\Storage;

use PODStudio\Designs\DesignRepository;
use PODStudio\Security\Ownership;
use PODStudio\Support\Db;
use PODStudio\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class Cleanup {

	private const BATCH = 200;

	public function register(): void {
		add_action( 'podstudio_daily_cleanup', array( self::class, 'run' ) );
		add_action( 'wp_login', array( $this, 'claim_on_login' ), 10, 2 );
	}

	/**
	 * @param string   $login
	 * @param \WP_User $user
	 */
	public function claim_on_login( $login, $user ): void {
		unset( $login );
		if ( $user instanceof \WP_User ) {
			Ownership::claim_guest_records( (int) $user->ID );
		}
	}

	public static function run(): void {
		global $wpdb;
		$designs = Db::designs();
		$files   = Db::files();
		$assets  = Db::design_assets();
		$cutoff  = gmdate( 'Y-m-d H:i:s', time() - (int) Settings::get( 'draft_retention_days' ) * DAY_IN_SECONDS );

		// Drafts and cart snapshots that never became an order.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$designs} WHERE status IN ('draft','snapshot') AND order_id = 0 AND updated_at < %s LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cutoff,
				self::BATCH
			)
		);
		foreach ( $ids as $id ) {
			DesignRepository::delete( (int) $id );
		}

		// Uploads no longer referenced by any design.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT f.* FROM {$files} f LEFT JOIN {$assets} a ON a.file_id = f.id WHERE f.kind = 'upload' AND a.file_id IS NULL AND f.created_at < %s LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cutoff,
				self::BATCH
			),
			ARRAY_A
		);
		foreach ( $rows as $row ) {
			FileStore::delete( $row );
		}

		// Renders of old draft revisions (only the latest revision's renders are ever used).
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT f.* FROM {$files} f JOIN {$designs} d ON d.id = f.design_id WHERE f.kind IN ('print','preview') AND d.status = 'draft' AND f.design_revision < d.revision AND f.created_at < %s LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ),
				self::BATCH
			),
			ARRAY_A
		);
		foreach ( $rows as $row ) {
			FileStore::delete( $row );
		}

		// Audit log older than a year.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Db::audit_log() . ' WHERE created_at < %s', gmdate( 'Y-m-d H:i:s', time() - YEAR_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}
}
