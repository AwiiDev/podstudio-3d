<?php
/**
 * Persistence for designs.
 *
 * Status lifecycle:
 *   draft    – editable working copy, autosaved by the studio (optimistic concurrency on `revision`);
 *   snapshot – immutable copy taken when the customer adds the design to the cart;
 *   ordered  – snapshot linked to a placed order (kept regardless of retention settings);
 *   archived – hidden from the default admin list.
 *
 * @package PODStudio
 */

namespace PODStudio\Designs;

use PODStudio\Support\Db;

defined( 'ABSPATH' ) || exit;

final class DesignRepository {

	public const STATUS_DRAFT    = 'draft';
	public const STATUS_SNAPSHOT = 'snapshot';
	public const STATUS_ORDERED  = 'ordered';
	public const STATUS_ARCHIVED = 'archived';

	/**
	 * @param array{user_id:int, token_hash:string} $owner
	 * @return array<string, mixed>
	 */
	public static function create_draft( int $product_id, int $variation_id, array $owner ): array {
		global $wpdb;
		$now = Db::now();
		$row = array(
			'uuid'             => wp_generate_uuid4(),
			'parent_id'        => 0,
			'product_id'       => $product_id,
			'variation_id'     => $variation_id,
			'owner_user_id'    => $owner['user_id'],
			'owner_token_hash' => $owner['token_hash'],
			'status'           => self::STATUS_DRAFT,
			'schema_version'   => DesignDocument::SCHEMA_VERSION,
			'revision'         => 0,
			'document'         => self::encode( DesignDocument::empty_document() ),
			'created_at'       => $now,
			'updated_at'       => $now,
		);
		$wpdb->insert( Db::designs(), $row, array( '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%d', '%d', '%s', '%s', '%s' ) );
		return self::find_by_uuid( $row['uuid'] );
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public static function find_by_uuid( string $uuid ): ?array {
		if ( ! wp_is_uuid( $uuid, 4 ) ) {
			return null;
		}
		global $wpdb;
		$table = Db::designs();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE uuid = %s", $uuid ), ARRAY_A );
		return $row ? self::hydrate( $row ) : null;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public static function find( int $id ): ?array {
		global $wpdb;
		$table = Db::designs();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		return $row ? self::hydrate( $row ) : null;
	}

	/**
	 * Saves a draft only if nobody saved since `$expected_revision` (compare-and-swap in one UPDATE).
	 *
	 * @param array<string, mixed>     $design
	 * @param array<string, mixed>     $document   Normalized document.
	 * @param array<string, mixed>     $validation
	 * @param array<int, int>          $file_ids   Upload row ids referenced by the document.
	 * @return int|null New revision, or null on a revision conflict.
	 */
	public static function save_draft( array $design, int $expected_revision, int $variation_id, array $document, array $validation, array $file_ids ): ?int {
		global $wpdb;
		$table   = Db::designs();
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET document = %s, validation = %s, variation_id = %d, revision = revision + 1, updated_at = %s WHERE id = %d AND revision = %d AND status = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::encode( $document ),
				wp_json_encode( $validation ),
				$variation_id,
				Db::now(),
				(int) $design['id'],
				$expected_revision,
				self::STATUS_DRAFT
			)
		);
		if ( 1 !== $updated ) {
			return null;
		}
		self::sync_assets( (int) $design['id'], $file_ids );
		return $expected_revision + 1;
	}

	/**
	 * Creates the immutable snapshot that a cart line and, later, an order line point to.
	 *
	 * @param array<string, mixed>        $draft
	 * @param array<string, mixed>        $validation
	 * @param array<string, mixed>        $pricing
	 * @param array<int, array<string,mixed>> $renders File rows (print + preview) of the draft revision.
	 * @param array<int, int>             $file_ids Upload row ids referenced by the document.
	 * @return array<string, mixed>
	 */
	public static function create_snapshot( array $draft, int $variation_id, array $validation, array $pricing, array $renders, array $file_ids ): array {
		global $wpdb;
		$now  = Db::now();
		$uuid = wp_generate_uuid4();
		$wpdb->insert(
			Db::designs(),
			array(
				'uuid'             => $uuid,
				'parent_id'        => (int) $draft['id'],
				'product_id'       => (int) $draft['product_id'],
				'variation_id'     => $variation_id,
				'owner_user_id'    => (int) $draft['owner_user_id'],
				'owner_token_hash' => (string) $draft['owner_token_hash'],
				'status'           => self::STATUS_SNAPSHOT,
				'schema_version'   => DesignDocument::SCHEMA_VERSION,
				'revision'         => (int) $draft['revision'],
				'document'         => self::encode( $draft['document'] ),
				'validation'       => wp_json_encode( $validation ),
				'pricing'          => wp_json_encode( $pricing ),
				'created_at'       => $now,
				'updated_at'       => $now,
			),
			array( '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
		);
		$snapshot_id = (int) $wpdb->insert_id;

		// Renders move to the snapshot: the draft keeps evolving, the snapshot must not.
		$files = Db::files();
		foreach ( $renders as $render ) {
			$wpdb->update( $files, array( 'design_id' => $snapshot_id ), array( 'id' => (int) $render['id'] ), array( '%d' ), array( '%d' ) );
		}
		self::sync_assets( $snapshot_id, $file_ids );

		return self::find( $snapshot_id );
	}

	public static function mark_ordered( int $design_id, int $order_id ): void {
		global $wpdb;
		$wpdb->update(
			Db::designs(),
			array(
				'status'     => self::STATUS_ORDERED,
				'order_id'   => $order_id,
				'updated_at' => Db::now(),
			),
			array( 'id' => $design_id ),
			array( '%s', '%d', '%s' ),
			array( '%d' )
		);
	}

	public static function set_status( int $design_id, string $status ): void {
		global $wpdb;
		$wpdb->update( Db::designs(), array( 'status' => $status, 'updated_at' => Db::now() ), array( 'id' => $design_id ), array( '%s', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
	}

	/**
	 * Deletes a design, its renders, and asset links. Uploads are cleaned separately once orphaned.
	 */
	public static function delete( int $design_id ): void {
		global $wpdb;
		$files = Db::files();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$files} WHERE design_id = %d AND kind <> 'upload'", $design_id ), ARRAY_A );
		foreach ( $rows as $row ) {
			\PODStudio\Storage\FileStore::delete( $row );
		}
		$wpdb->delete( Db::design_assets(), array( 'design_id' => $design_id ), array( '%d' ) );
		$wpdb->delete( Db::designs(), array( 'id' => $design_id ), array( '%d' ) );
	}

	/**
	 * @param array<string, mixed> $doc
	 */
	public static function encode( array $doc ): string {
		$zones = array();
		foreach ( (array) ( $doc['zones'] ?? array() ) as $id => $zone ) {
			$zones[ $id ] = array( 'objects' => array_values( (array) ( $zone['objects'] ?? array() ) ) );
		}
		return (string) wp_json_encode(
			array(
				'schemaVersion' => DesignDocument::SCHEMA_VERSION,
				'zones'         => (object) $zones,
			)
		);
	}

	/**
	 * Public representation for the studio and REST responses (no owner data).
	 *
	 * @param array<string, mixed> $design
	 * @return array<string, mixed>
	 */
	public static function to_public( array $design ): array {
		return array(
			'id'          => $design['uuid'],
			'status'      => $design['status'],
			'productId'   => (int) $design['product_id'],
			'variationId' => (int) $design['variation_id'],
			'revision'    => (int) $design['revision'],
			'document'    => json_decode( self::encode( $design['document'] ) ),
			'validation'  => $design['validation'],
			'updatedAt'   => mysql_to_rfc3339( $design['updated_at'] ),
		);
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private static function hydrate( array $row ): array {
		$doc               = json_decode( (string) $row['document'], true );
		$row['document']   = is_array( $doc ) ? $doc : DesignDocument::empty_document();
		$row['validation'] = $row['validation'] ? json_decode( (string) $row['validation'], true ) : null;
		$row['pricing']    = $row['pricing'] ? json_decode( (string) $row['pricing'], true ) : null;
		return $row;
	}

	/**
	 * @param array<int, int> $file_ids
	 */
	private static function sync_assets( int $design_id, array $file_ids ): void {
		global $wpdb;
		$table = Db::design_assets();
		$wpdb->delete( $table, array( 'design_id' => $design_id ), array( '%d' ) );
		foreach ( array_unique( array_map( 'intval', $file_ids ) ) as $file_id ) {
			$wpdb->insert( $table, array( 'design_id' => $design_id, 'file_id' => $file_id ), array( '%d', '%d' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		}
	}
}
