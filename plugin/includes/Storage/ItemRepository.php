<?php
/**
 * Job items table access.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Storage;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom tables; names come from Tables::name().

/**
 * Per-product status inside a job.
 */
final class ItemRepository {

	public const PENDING = 0;
	public const DONE    = 1;
	public const FAILED  = 2;
	public const SKIPPED = 3;

	/**
	 * Insert items in batches.
	 *
	 * @param int             $job_id    Job id.
	 * @param array<int, int> $items     product_id => parent_id.
	 * @param int             $seq_start Last sequence number already used.
	 * @return int Last sequence number written.
	 */
	public static function insert_many( int $job_id, array $items, int $seq_start = 0 ): int {
		global $wpdb;
		$table = Tables::name( 'job_items' );
		$seq   = $seq_start;
		foreach ( array_chunk( $items, 500, true ) as $chunk ) {
			$values = array();
			foreach ( $chunk as $product_id => $parent_id ) {
				++$seq;
				$values[] = $wpdb->prepare( '(%d,%d,%d,-1,%d,0,0,%s)', $job_id, (int) $product_id, (int) $parent_id, $seq, '' );
			}
			$wpdb->query( "INSERT IGNORE INTO {$table} (job_id, product_id, parent_id, rule_idx, seq, status, attempts, message) VALUES " . implode( ',', $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Built only from prepared fragments and integer ids.
		}
		return $seq;
	}

	/**
	 * Delete all items of a job (re-planning).
	 *
	 * @param int $job_id Job id.
	 */
	public static function delete_for_job( int $job_id ): void {
		global $wpdb;
		$wpdb->delete( Tables::name( 'job_items' ), array( 'job_id' => $job_id ) );
	}

	/**
	 * Map a raw row.
	 *
	 * @param array<string, mixed> $r Row.
	 * @return array{product_id:int,parent_id:int,rule_idx:int,seq:int,attempts:int}
	 */
	private static function map( array $r ): array {
		return array(
			'product_id' => (int) $r['product_id'],
			'parent_id'  => (int) $r['parent_id'],
			'rule_idx'   => isset( $r['rule_idx'] ) ? (int) $r['rule_idx'] : -1,
			'seq'        => isset( $r['seq'] ) ? (int) $r['seq'] : 0,
			'attempts'   => isset( $r['attempts'] ) ? (int) $r['attempts'] : 0,
		);
	}

	/**
	 * Next pending items.
	 *
	 * @param int $job_id Job id.
	 * @param int $limit  Limit.
	 * @return array<int, array{product_id:int,parent_id:int,attempts:int}>
	 */
	public static function next_pending( int $job_id, int $limit ): array {
		global $wpdb;
		$table = Tables::name( 'job_items' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT product_id, parent_id, rule_idx, seq, attempts FROM {$table} WHERE job_id = %d AND status = 0 ORDER BY seq ASC LIMIT %d", $job_id, $limit ), ARRAY_A );
		return array_map( array( __CLASS__, 'map' ), (array) $rows );
	}

	/**
	 * First N items regardless of status (preview).
	 *
	 * @param int $job_id Job id.
	 * @param int $limit  Limit.
	 * @return array<int, array{product_id:int,parent_id:int}>
	 */
	public static function first( int $job_id, int $limit ): array {
		global $wpdb;
		$table = Tables::name( 'job_items' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT product_id, parent_id, rule_idx, seq FROM {$table} WHERE job_id = %d ORDER BY seq ASC LIMIT %d", $job_id, $limit ), ARRAY_A );
		return array_map( array( __CLASS__, 'map' ), (array) $rows );
	}

	/**
	 * Items after a product id, for full dry runs in pages.
	 *
	 * @param int $job_id Job id.
	 * @param int $after  Last sequence number seen.
	 * @param int $limit  Limit.
	 * @return array<int, array{product_id:int,parent_id:int}>
	 */
	public static function page( int $job_id, int $after, int $limit ): array {
		global $wpdb;
		$table = Tables::name( 'job_items' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT product_id, parent_id, rule_idx, seq FROM {$table} WHERE job_id = %d AND seq > %d ORDER BY seq ASC LIMIT %d", $job_id, $after, $limit ), ARRAY_A );
		return array_map( array( __CLASS__, 'map' ), (array) $rows );
	}

	/**
	 * Set status for one item.
	 *
	 * @param int    $job_id     Job id.
	 * @param int    $product_id Product id.
	 * @param int    $status     Status.
	 * @param string $message    Reason or error.
	 */
	public static function mark( int $job_id, int $product_id, int $status, string $message = '' ): void {
		global $wpdb;
		$table = Tables::name( 'job_items' );
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = %d, attempts = attempts + 1, message = %s WHERE job_id = %d AND product_id = %d", $status, substr( $message, 0, 250 ), $job_id, $product_id ) );
	}

	/**
	 * Mark many items: one UPDATE per distinct status and message.
	 *
	 * @param int                                   $job_id Job id.
	 * @param array<int, array{0:int,1:int,2:string}> $marks  [product_id, status, message].
	 */
	public static function mark_many( int $job_id, array $marks ): void {
		global $wpdb;
		$table  = Tables::name( 'job_items' );
		$groups = array();
		foreach ( $marks as $m ) {
			$msg                                      = substr( (string) $m[2], 0, 250 );
			$groups[ (int) $m[1] . '|' . $msg ][]     = (int) $m[0];
		}
		foreach ( $groups as $key => $ids ) {
			list( $status, $msg ) = explode( '|', $key, 2 );
			foreach ( array_chunk( $ids, 500 ) as $chunk ) {
				$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = %d, attempts = attempts + 1, message = %s WHERE job_id = %d AND product_id IN (" . implode( ',', array_map( 'intval', $chunk ) ) . ')', (int) $status, $msg, $job_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Built only from prepared fragments and integer ids.
			}
		}
	}

	/**
	 * Counts by status.
	 *
	 * @param int $job_id Job id.
	 * @return array{pending:int,done:int,failed:int,skipped:int,total:int}
	 */
	public static function counts( int $job_id ): array {
		global $wpdb;
		$table = Tables::name( 'job_items' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS n FROM {$table} WHERE job_id = %d GROUP BY status", $job_id ), ARRAY_A );
		$out   = array(
			'pending' => 0,
			'done'    => 0,
			'failed'  => 0,
			'skipped' => 0,
			'total'   => 0,
		);
		$map   = array( 0 => 'pending', 1 => 'done', 2 => 'failed', 3 => 'skipped' );
		foreach ( (array) $rows as $r ) {
			$key = $map[ (int) $r['status'] ] ?? null;
			if ( $key ) {
				$out[ $key ] = (int) $r['n'];
			}
			$out['total'] += (int) $r['n'];
		}
		return $out;
	}

	/**
	 * Items with a status, for failed/skipped lists.
	 *
	 * @param int $job_id Job id.
	 * @param int $status Status.
	 * @param int $limit  Limit.
	 * @param int $offset Offset.
	 * @return array<int, array<string, mixed>>
	 */
	public static function by_status( int $job_id, int $status, int $limit = 100, int $offset = 0 ): array {
		global $wpdb;
		$table = Tables::name( 'job_items' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT product_id, parent_id, attempts, message FROM {$table} WHERE job_id = %d AND status = %d ORDER BY product_id ASC LIMIT %d OFFSET %d", $job_id, $status, $limit, $offset ), ARRAY_A );
	}

	/**
	 * Skipped reasons summary.
	 *
	 * @param int $job_id Job id.
	 * @return array<string, int>
	 */
	public static function skip_reasons( int $job_id ): array {
		global $wpdb;
		$table = Tables::name( 'job_items' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT message, COUNT(*) AS n FROM {$table} WHERE job_id = %d AND status = 3 GROUP BY message", $job_id ), ARRAY_A );
		$out   = array();
		foreach ( (array) $rows as $r ) {
			$out[ (string) $r['message'] ] = (int) $r['n'];
		}
		return $out;
	}

	/**
	 * Put failed items back to pending (up to max attempts).
	 *
	 * @param int $job_id       Job id.
	 * @param int $max_attempts Max attempts.
	 * @return int Rows reset.
	 */
	public static function reset_failed( int $job_id, int $max_attempts = 3 ): int {
		global $wpdb;
		$table = Tables::name( 'job_items' );
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 0, message = '' WHERE job_id = %d AND status = 2 AND attempts < %d", $job_id, $max_attempts ) );
	}

	/**
	 * Distinct parent ids touched in a job (for variable sync).
	 *
	 * @param int   $job_id Job id.
	 * @param int[] $ids    Product ids limiting the lookup.
	 * @return int[]
	 */
	public static function parents_of( int $job_id, array $ids ): array {
		global $wpdb;
		if ( ! $ids ) {
			return array();
		}
		$table = Tables::name( 'job_items' );
		$in    = implode( ',', array_map( 'intval', $ids ) );
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT parent_id FROM {$table} WHERE job_id = %d AND parent_id > 0 AND product_id IN ({$in})", $job_id ) ) );
	}
}
