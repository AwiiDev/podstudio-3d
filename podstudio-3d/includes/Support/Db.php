<?php
/**
 * Table names and small DB helpers.
 *
 * @package PODStudio
 */

namespace PODStudio\Support;

defined( 'ABSPATH' ) || exit;

final class Db {

	public static function designs(): string {
		global $wpdb;
		return $wpdb->prefix . 'podstudio_designs';
	}

	public static function files(): string {
		global $wpdb;
		return $wpdb->prefix . 'podstudio_files';
	}

	public static function design_assets(): string {
		global $wpdb;
		return $wpdb->prefix . 'podstudio_design_assets';
	}

	public static function audit_log(): string {
		global $wpdb;
		return $wpdb->prefix . 'podstudio_audit_log';
	}

	public static function ai_jobs(): string {
		global $wpdb;
		return $wpdb->prefix . 'podstudio_ai_jobs';
	}

	public static function now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}
}
