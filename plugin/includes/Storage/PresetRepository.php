<?php
/**
 * Presets (filters, recipes, column profiles, rule sets).
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Storage;

use LumoBulkEditorLite\Core\Helper;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom tables; names come from Tables::name().

/**
 * CRUD for presets.
 */
final class PresetRepository {

	public const KINDS = array( 'filter', 'recipe', 'columns', 'rules' );

	/**
	 * List presets visible to a user.
	 *
	 * @param string $kind    Kind.
	 * @param int    $user_id User id.
	 * @return array<int, array<string, mixed>>
	 */
	public static function visible( string $kind, int $user_id ): array {
		global $wpdb;
		$table = Tables::name( 'presets' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE kind = %s AND (user_id = %d OR shared = 1) ORDER BY name ASC", $kind, $user_id ), ARRAY_A );
		return array_map( array( __CLASS__, 'decode' ), (array) $rows );
	}

	/**
	 * Count presets of a kind for a user.
	 *
	 * @param string $kind    Kind.
	 * @param int    $user_id User id.
	 */
	public static function count( string $kind, int $user_id ): int {
		global $wpdb;
		$table = Tables::name( 'presets' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE kind = %s AND user_id = %d", $kind, $user_id ) );
	}

	/**
	 * Get one.
	 *
	 * @param int $id Id.
	 * @return array<string, mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$table = Tables::name( 'presets' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		return $row ? self::decode( $row ) : null;
	}

	/**
	 * Insert or update.
	 *
	 * @param array<string, mixed> $data kind, name, shared, data, id.
	 * @return int Id.
	 */
	public static function save( array $data ): int {
		global $wpdb;
		$table = Tables::name( 'presets' );
		$row   = array(
			'kind'       => (string) $data['kind'],
			'name'       => (string) $data['name'],
			'shared'     => empty( $data['shared'] ) ? 0 : 1,
			'data_json'  => Helper::json( $data['data'] ?? array() ),
			'updated_at' => Helper::now(),
		);
		if ( ! empty( $data['id'] ) ) {
			$wpdb->update( $table, $row, array( 'id' => (int) $data['id'] ) );
			return (int) $data['id'];
		}
		$row['user_id']    = get_current_user_id();
		$row['created_at'] = Helper::now();
		$wpdb->insert( $table, $row );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Delete.
	 *
	 * @param int $id Id.
	 */
	public static function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( Tables::name( 'presets' ), array( 'id' => $id ) );
	}

	/**
	 * Decode.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 */
	private static function decode( array $row ): array {
		return array(
			'id'         => (int) $row['id'],
			'kind'       => (string) $row['kind'],
			'name'       => (string) $row['name'],
			'user_id'    => (int) $row['user_id'],
			'shared'     => (bool) $row['shared'],
			'data'       => Helper::unjson( $row['data_json'] ),
			'updated_at' => (string) $row['updated_at'],
		);
	}
}
