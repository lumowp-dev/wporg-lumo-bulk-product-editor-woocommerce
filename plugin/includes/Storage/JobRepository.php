<?php
/**
 * Jobs table access.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Storage;

use LumoBulkEditorLite\Core\Helper;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom tables; names come from Tables::name().

/**
 * CRUD for lumobulk_jobs rows.
 */
final class JobRepository {

	/**
	 * Insert a job.
	 *
	 * @param array<string, mixed> $data Columns.
	 * @return int Job id.
	 */
	public static function insert( array $data ): int {
		global $wpdb;
		$row = array_merge(
			array(
				'type'       => 'bulk',
				'status'     => 'draft',
				'user_id'    => get_current_user_id(),
				'title'      => '',
				'summary'    => '',
				'scope'      => 'both',
				'created_at' => Helper::now(),
			),
			self::encode( $data )
		);
		$wpdb->insert( Tables::name( 'jobs' ), $row );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Get a job row with decoded JSON.
	 *
	 * @param int $id Job id.
	 * @return array<string, mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$table = Tables::name( 'jobs' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		return $row ? self::decode( $row ) : null;
	}

	/**
	 * Update columns.
	 *
	 * @param int                  $id   Job id.
	 * @param array<string, mixed> $data Columns.
	 */
	public static function update( int $id, array $data ): void {
		global $wpdb;
		$wpdb->update( Tables::name( 'jobs' ), self::encode( $data ), array( 'id' => $id ) );
	}

	/**
	 * Atomically add to counters.
	 *
	 * @param int               $id     Job id.
	 * @param array<string,int> $deltas processed/succeeded/failed/skipped deltas.
	 */
	public static function add_counts( int $id, array $deltas ): void {
		global $wpdb;
		$table = Tables::name( 'jobs' );
		$sets  = array();
		foreach ( array( 'processed', 'succeeded', 'failed', 'skipped' ) as $col ) {
			$n = isset( $deltas[ $col ] ) ? (int) $deltas[ $col ] : 0;
			if ( 0 !== $n ) {
				$sets[] = $wpdb->prepare( "{$col} = GREATEST(0, CAST({$col} AS SIGNED) + %d)", $n );
			}
		}
		if ( ! $sets ) {
			return;
		}
		$sets[] = $wpdb->prepare( 'heartbeat_at = %s', Helper::now() );
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET " . implode( ', ', $sets ) . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Built only from prepared fragments and integer ids.
	}

	/**
	 * List jobs.
	 *
	 * @param array<string, mixed> $args status, type, user_id, per_page, page.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public static function query( array $args = array() ): array {
		global $wpdb;
		$table = Tables::name( 'jobs' );
		$where = array( '1=1' );
		if ( ! empty( $args['status'] ) ) {
			$statuses = array_map( 'sanitize_key', (array) $args['status'] );
			$where[]  = "status IN ('" . implode( "','", array_map( 'esc_sql', $statuses ) ) . "')";
		}
		if ( ! empty( $args['type'] ) ) {
			$types   = array_map( 'sanitize_key', (array) $args['type'] );
			$where[] = "type IN ('" . implode( "','", array_map( 'esc_sql', $types ) ) . "')";
		}
		if ( ! empty( $args['exclude_type'] ) ) {
			$types   = array_map( 'sanitize_key', (array) $args['exclude_type'] );
			$where[] = "type NOT IN ('" . implode( "','", array_map( 'esc_sql', $types ) ) . "')";
		}
		if ( ! empty( $args['user_id'] ) ) {
			$where[] = $wpdb->prepare( 'user_id = %d', (int) $args['user_id'] );
		}
		$per   = max( 1, min( 100, (int) ( $args['per_page'] ?? 20 ) ) );
		$page  = max( 1, (int) ( $args['page'] ?? 1 ) );
		$sql_w = implode( ' AND ', $where );
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$sql_w}" );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$sql_w} ORDER BY id DESC LIMIT %d OFFSET %d", $per, ( $page - 1 ) * $per ), ARRAY_A );
		return array(
			'items' => array_map( array( __CLASS__, 'decode' ), (array) $rows ),
			'total' => $total,
		);
	}

	/**
	 * Ids of jobs that should still be progressing.
	 *
	 * @return int[]
	 */
	public static function active_ids(): array {
		global $wpdb;
		$table = Tables::name( 'jobs' );
		return array_map( 'intval', (array) $wpdb->get_col( "SELECT id FROM {$table} WHERE status IN ('queued','running')" ) );
	}

	/**
	 * Delete jobs finished before a date along with items.
	 *
	 * @param string $before GMT datetime.
	 * @return int[] Deleted job ids.
	 */
	public static function delete_finished_before( string $before ): array {
		global $wpdb;
		$table = Tables::name( 'jobs' );
		$ids   = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE created_at < %s AND status NOT IN ('queued','running','paused')", $before ) ) );
		if ( $ids ) {
			$in = implode( ',', $ids );
			$wpdb->query( "DELETE FROM {$table} WHERE id IN ({$in})" );
			$items = Tables::name( 'job_items' );
			$wpdb->query( "DELETE FROM {$items} WHERE job_id IN ({$in})" );
		}
		return $ids;
	}

	/**
	 * Encode JSON columns.
	 *
	 * @param array<string, mixed> $data Data.
	 * @return array<string, mixed>
	 */
	private static function encode( array $data ): array {
		foreach ( array( 'filter', 'ops', 'options' ) as $key ) {
			if ( array_key_exists( $key, $data ) ) {
				$data[ $key . '_json' ] = Helper::json( $data[ $key ] );
				unset( $data[ $key ] );
			}
		}
		return $data;
	}

	/**
	 * Decode JSON columns and cast numbers.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 */
	public static function decode( array $row ): array {
		foreach ( array( 'filter', 'ops', 'options' ) as $key ) {
			$row[ $key ] = Helper::unjson( $row[ $key . '_json' ] ?? '' );
			unset( $row[ $key . '_json' ] );
		}
		foreach ( array( 'id', 'user_id', 'total', 'processed', 'succeeded', 'failed', 'skipped', 'parent_job_id', 'schedule_id' ) as $col ) {
			if ( isset( $row[ $col ] ) ) {
				$row[ $col ] = (int) $row[ $col ];
			}
		}
		return $row;
	}
}
