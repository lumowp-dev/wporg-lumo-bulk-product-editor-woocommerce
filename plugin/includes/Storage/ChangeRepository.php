<?php
/**
 * Changes (history) table access.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Storage;

use LumoBulkEditorLite\Core\Helper;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom tables; names come from Tables::name().

/**
 * Before/after diffs per product field.
 */
final class ChangeRepository {

	/**
	 * Rows collected during a job chunk, or null when inserts go straight to the table.
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	private static $buffer = null;

	/**
	 * Collect inserts until flush() (one INSERT per chunk).
	 */
	public static function begin_batch(): void {
		self::$buffer = array();
	}

	/**
	 * Write collected rows and stop collecting.
	 */
	public static function flush(): void {
		$rows         = (array) self::$buffer;
		self::$buffer = null;
		self::insert_many( $rows );
	}

	/**
	 * Drop collected rows (the chunk was rolled back).
	 */
	public static function discard(): void {
		self::$buffer = null;
	}

	/**
	 * Insert many change rows.
	 *
	 * @param array<int, array<string, mixed>> $rows History rows with optional removed attribute settings.
	 */
	public static function insert_many( array $rows ): void {
		global $wpdb;
		if ( ! $rows ) {
			return;
		}
		if ( null !== self::$buffer ) {
			$user = get_current_user_id();
			foreach ( $rows as $r ) {
				$r['user_id']   = (int) ( $r['user_id'] ?? $user );
				self::$buffer[] = $r;
			}
			return;
		}
		$table = Tables::name( 'changes' );
		$now   = Helper::now();
		$user  = get_current_user_id();
		foreach ( array_chunk( $rows, 200 ) as $chunk ) {
			$values = array();
			foreach ( $chunk as $r ) {
				$new_value = $r['new_value'] ?? null;
				if ( array() === $new_value && isset( $r['old_attribute_settings'] ) ) {
					// Keep the old value as a term list so older versions cannot treat settings as terms.
					$new_value = array( '_lumobulk_removed_attribute' => $r['old_attribute_settings'] );
				}
				$values[] = $wpdb->prepare(
					'(%d,%d,%d,%s,%s,%s,%s,%d,%s)',
					(int) ( $r['job_id'] ?? 0 ),
					(int) $r['product_id'],
					(int) ( $r['parent_id'] ?? 0 ),
					(string) $r['field_key'],
					self::serialize_value( $r['old_value'] ?? null ),
					self::serialize_value( $new_value ),
					(string) ( $r['source'] ?? 'job' ),
					(int) ( $r['user_id'] ?? $user ),
					$now
				);
			}
			$wpdb->query( "INSERT INTO {$table} (job_id, product_id, parent_id, field_key, old_value, new_value, source, user_id, changed_at) VALUES " . implode( ',', $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Built only from prepared fragments and integer ids.
		}
	}

	/**
	 * Changes of a job.
	 *
	 * @param int                  $job_id Job id.
	 * @param array<string, mixed> $args   product_id, field_key, limit, offset, only_active.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_job( int $job_id, array $args = array() ): array {
		global $wpdb;
		$table = Tables::name( 'changes' );
		$where = array( $wpdb->prepare( 'job_id = %d', $job_id ) );
		if ( ! empty( $args['product_id'] ) ) {
			$where[] = $wpdb->prepare( 'product_id = %d', (int) $args['product_id'] );
		}
		if ( ! empty( $args['field_key'] ) ) {
			$where[] = $wpdb->prepare( 'field_key = %s', (string) $args['field_key'] );
		}
		if ( ! empty( $args['only_active'] ) ) {
			$where[] = 'reverted_at IS NULL';
		}
		if ( isset( $args['after_id'] ) ) {
			$where[] = $wpdb->prepare( 'id > %d', (int) $args['after_id'] );
		}
		$limit  = max( 1, min( 5000, (int) ( $args['limit'] ?? 200 ) ) );
		$offset = max( 0, (int) ( $args['offset'] ?? 0 ) );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE " . implode( ' AND ', $where ) . ' ORDER BY id ASC LIMIT %d OFFSET %d', $limit, $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Built only from prepared fragments and integer ids.
		return array_map( array( __CLASS__, 'decode' ), (array) $rows );
	}

	/**
	 * Count changes of a job.
	 *
	 * @param int $job_id Job id.
	 */
	public static function count_for_job( int $job_id ): int {
		global $wpdb;
		$table = Tables::name( 'changes' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE job_id = %d", $job_id ) );
	}

	/**
	 * One change.
	 *
	 * @param int $id Change id.
	 * @return array<string, mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$table = Tables::name( 'changes' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		return $row ? self::decode( $row ) : null;
	}

	/**
	 * History of a product.
	 *
	 * @param int      $product_id Product id.
	 * @param int      $limit      Limit.
	 * @param string[] $fields     Optional field filter.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_product( int $product_id, int $limit = 50, array $fields = array() ): array {
		global $wpdb;
		$table = Tables::name( 'changes' );
		$where = $wpdb->prepare( 'product_id = %d', $product_id );
		if ( $fields ) {
			$where .= " AND field_key IN ('" . implode( "','", array_map( 'esc_sql', $fields ) ) . "')";
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d", $limit ), ARRAY_A );
		return array_map( array( __CLASS__, 'decode' ), (array) $rows );
	}

	/**
	 * Mark changes reverted.
	 *
	 * @param int[] $ids Change ids.
	 */
	public static function mark_reverted( array $ids ): void {
		global $wpdb;
		if ( ! $ids ) {
			return;
		}
		$table = Tables::name( 'changes' );
		$in    = implode( ',', array_map( 'intval', $ids ) );
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET reverted_at = %s WHERE id IN ({$in})", Helper::now() ) );
	}

	/**
	 * Delete rows older than a date.
	 *
	 * @param string $before GMT datetime.
	 */
	public static function delete_before( string $before ): int {
		global $wpdb;
		$table = Tables::name( 'changes' );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE changed_at < %s", $before ) );
	}

	/**
	 * Delete rows of given jobs.
	 *
	 * @param int[] $job_ids Job ids.
	 */
	public static function delete_for_jobs( array $job_ids ): void {
		global $wpdb;
		if ( ! $job_ids ) {
			return;
		}
		$table = Tables::name( 'changes' );
		$in    = implode( ',', array_map( 'intval', $job_ids ) );
		$wpdb->query( "DELETE FROM {$table} WHERE job_id IN ({$in})" );
	}

	/**
	 * Store scalars as-is, arrays as JSON with a marker.
	 *
	 * @param mixed $value Value.
	 */
	public static function serialize_value( $value ): string {
		if ( null === $value ) {
			return '';
		}
		if ( is_array( $value ) || is_object( $value ) ) {
			return 'json:' . Helper::json( $value );
		}
		if ( is_bool( $value ) ) {
			return $value ? '1' : '0';
		}
		return (string) $value;
	}

	/**
	 * Reverse of serialize_value.
	 *
	 * @param string|null $stored Stored value.
	 * @return mixed
	 */
	public static function unserialize_value( $stored ) {
		$stored = (string) $stored;
		if ( 0 === strpos( $stored, 'json:' ) ) {
			return Helper::unjson( substr( $stored, 5 ) );
		}
		return $stored;
	}

	/**
	 * Decode a row.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 */
	private static function decode( array $row ): array {
		$row['id']         = (int) $row['id'];
		$row['job_id']     = (int) $row['job_id'];
		$row['product_id'] = (int) $row['product_id'];
		$row['parent_id']  = (int) $row['parent_id'];
		$row['user_id']    = (int) $row['user_id'];
		$row['old_value']  = self::unserialize_value( $row['old_value'] );
		$row['new_value']  = self::unserialize_value( $row['new_value'] );
		if ( 0 === strpos( $row['field_key'], 'attr_' ) && is_array( $row['new_value'] ) ) {
			$settings = $row['new_value']['_lumobulk_removed_attribute'] ?? null;
			if ( is_array( $settings ) && isset( $settings['position'], $settings['visible'], $settings['variation'] ) ) {
				$row['old_attribute_settings'] = $settings;
				$row['new_value']              = array();
			}
		}
		return $row;
	}
}
