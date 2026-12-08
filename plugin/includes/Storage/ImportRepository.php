<?php
/**
 * Uploaded import files.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Storage;

use LumoBulkEditorLite\Core\Helper;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom tables; names come from Tables::name().

/**
 * CRUD for import_files.
 */
final class ImportRepository {

	/**
	 * Insert.
	 *
	 * @param array<string, mixed> $data path, original_name, rows_count.
	 */
	public static function insert( array $data ): int {
		global $wpdb;
		$wpdb->insert(
			Tables::name( 'import_files' ),
			array(
				'user_id'       => get_current_user_id(),
				'path'          => (string) $data['path'],
				'original_name' => (string) $data['original_name'],
				'rows_count'    => (int) ( $data['rows_count'] ?? 0 ),
				'status'        => 'uploaded',
				'created_at'    => Helper::now(),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Get.
	 *
	 * @param int $id Id.
	 * @return array<string, mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$table = Tables::name( 'import_files' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		$row['id']      = (int) $row['id'];
		$row['user_id'] = (int) $row['user_id'];
		$row['mapping'] = Helper::unjson( $row['mapping_json'] );
		unset( $row['mapping_json'] );
		return $row;
	}

	/**
	 * Update.
	 *
	 * @param int                  $id   Id.
	 * @param array<string, mixed> $data mapping (array), status, rows_count.
	 */
	public static function update( int $id, array $data ): void {
		global $wpdb;
		$row = array();
		if ( isset( $data['mapping'] ) ) {
			$row['mapping_json'] = Helper::json( $data['mapping'] );
		}
		foreach ( array( 'status', 'rows_count' ) as $col ) {
			if ( isset( $data[ $col ] ) ) {
				$row[ $col ] = $data[ $col ];
			}
		}
		if ( $row ) {
			$wpdb->update( Tables::name( 'import_files' ), $row, array( 'id' => $id ) );
		}
	}

	/**
	 * Rows older than a date (for cleanup).
	 *
	 * @param string $before GMT datetime.
	 * @return array<int, array<string, mixed>>
	 */
	public static function older_than( string $before ): array {
		global $wpdb;
		$table = Tables::name( 'import_files' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, path FROM {$table} WHERE created_at < %s", $before ), ARRAY_A );
	}

	/**
	 * Delete.
	 *
	 * @param int $id Id.
	 */
	public static function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( Tables::name( 'import_files' ), array( 'id' => $id ) );
	}
}
