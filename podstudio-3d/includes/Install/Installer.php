<?php
/**
 * Database schema, capabilities and storage bootstrap.
 *
 * @package PODStudio
 */

namespace PODStudio\Install;

use PODStudio\Security\Capabilities;
use PODStudio\Storage\FileStore;
use PODStudio\Support\Db;

defined( 'ABSPATH' ) || exit;

final class Installer {

	public const DB_VERSION = '2';

	public static function activate(): void {
		self::install();
		Capabilities::grant();
		FileStore::ensure_root();
		if ( ! wp_next_scheduled( 'podstudio_daily_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'podstudio_daily_cleanup' );
		}
		if ( ! wp_next_scheduled( 'podstudio_license_refresh' ) ) {
			wp_schedule_event( time() + 10 * MINUTE_IN_SECONDS, 'twicedaily', 'podstudio_license_refresh' );
		}
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'podstudio_daily_cleanup' );
		wp_clear_scheduled_hook( 'podstudio_license_refresh' );
	}

	public static function maybe_upgrade(): void {
		if ( get_option( 'podstudio_db_version' ) !== self::DB_VERSION ) {
			self::install();
			Capabilities::grant();
		}
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$designs = Db::designs();
		$files   = Db::files();
		$assets  = Db::design_assets();
		$audit   = Db::audit_log();
		$ai      = Db::ai_jobs();

		// dbDelta is whitespace sensitive: one column per line, two spaces after PRIMARY KEY.
		dbDelta(
			"CREATE TABLE {$designs} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid char(36) NOT NULL,
  parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
  product_id bigint(20) unsigned NOT NULL DEFAULT 0,
  variation_id bigint(20) unsigned NOT NULL DEFAULT 0,
  owner_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  owner_token_hash char(64) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'draft',
  schema_version smallint(5) unsigned NOT NULL DEFAULT 1,
  revision int(10) unsigned NOT NULL DEFAULT 0,
  document longtext NOT NULL,
  validation longtext NULL,
  pricing longtext NULL,
  order_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uuid (uuid),
  KEY owner_user_id (owner_user_id),
  KEY owner_token_hash (owner_token_hash),
  KEY status_updated (status,updated_at),
  KEY product_id (product_id),
  KEY order_id (order_id)
) {$charset};

CREATE TABLE {$files} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid char(36) NOT NULL,
  design_id bigint(20) unsigned NOT NULL DEFAULT 0,
  design_revision int(10) unsigned NOT NULL DEFAULT 0,
  owner_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  owner_token_hash char(64) NOT NULL DEFAULT '',
  kind varchar(20) NOT NULL,
  zone_id varchar(64) NOT NULL DEFAULT '',
  path varchar(255) NOT NULL,
  mime varchar(50) NOT NULL,
  width int(10) unsigned NOT NULL DEFAULT 0,
  height int(10) unsigned NOT NULL DEFAULT 0,
  bytes bigint(20) unsigned NOT NULL DEFAULT 0,
  sha256 char(64) NOT NULL DEFAULT '',
  meta longtext NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uuid (uuid),
  KEY design_kind (design_id,kind),
  KEY owner_user_id (owner_user_id),
  KEY owner_token_hash (owner_token_hash),
  KEY kind_created (kind,created_at)
) {$charset};

CREATE TABLE {$assets} (
  design_id bigint(20) unsigned NOT NULL,
  file_id bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (design_id,file_id),
  KEY file_id (file_id)
) {$charset};

CREATE TABLE {$audit} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  action varchar(64) NOT NULL,
  object_type varchar(32) NOT NULL DEFAULT '',
  object_id varchar(64) NOT NULL DEFAULT '',
  context longtext NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY action_created (action,created_at),
  KEY created_at (created_at)
) {$charset};

CREATE TABLE {$ai} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid char(36) NOT NULL,
  owner_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  owner_token_hash char(64) NOT NULL DEFAULT '',
  scope varchar(10) NOT NULL DEFAULT 'customer',
  op varchar(20) NOT NULL,
  provider varchar(20) NOT NULL,
  status varchar(12) NOT NULL DEFAULT 'queued',
  input longtext NULL,
  provider_ref varchar(191) NOT NULL DEFAULT '',
  output longtext NULL,
  error varchar(255) NOT NULL DEFAULT '',
  cost decimal(10,4) NOT NULL DEFAULT 0,
  attempts smallint(5) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uuid (uuid),
  KEY owner_user_created (owner_user_id,created_at),
  KEY owner_token_created (owner_token_hash,created_at),
  KEY status_updated (status,updated_at),
  KEY created_at (created_at)
) {$charset};"
		);

		update_option( 'podstudio_db_version', self::DB_VERSION, false );
	}
}
