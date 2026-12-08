<?php
/**
 * Backup CSV of affected fields before large jobs, and before/after exports.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\History;

use LumoBulkEditorLite\Columns\Access;
use LumoBulkEditorLite\Core\Helper;
use LumoBulkEditorLite\IO\SafeCell;
use LumoBulkEditorLite\Jobs\Processor;
use LumoBulkEditorLite\Storage\ChangeRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Files live in the private upload directory.
 */
final class Snapshot {

	/**
	 * Snapshot file path for a job.
	 *
	 * @param int $job_id Job id.
	 */
	public static function path( int $job_id ): string {
		return Helper::private_dir() . '/snapshot-' . $job_id . '-' . substr( wp_hash( 'snapshot' . $job_id ), 0, 12 ) . '.csv';
	}

	/**
	 * Append current values of items about to be written.
	 *
	 * @param array<string, mixed>             $job   Job.
	 * @param array<int, array<string, mixed>> $items Items.
	 */
	public static function append( array $job, array $items ): void {
		$ops  = (array) ( $job['ops']['ops'] ?? array() );
		$keys = Processor::keys_for( $ops );
		if ( ! $keys ) {
			return;
		}
		$file  = self::path( (int) $job['id'] );
		$fresh = ! file_exists( $file );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming append to a private CSV.
		$fh = fopen( $file, 'ab' );
		if ( ! $fh ) {
			return;
		}
		if ( $fresh ) {
			fwrite( $fh, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
			fputcsv( $fh, array_merge( array( 'id', 'parent_id' ), $keys ) );
		}
		foreach ( $items as $item ) {
			$p = wc_get_product( (int) $item['product_id'] );
			if ( ! $p ) {
				continue;
			}
			$vals = Access::read( $p, $keys );
			$row  = array( $p->get_id(), $p->get_parent_id() );
			foreach ( $keys as $k ) {
				$row[] = SafeCell::csv( $vals[ $k ] ?? '' );
			}
			fputcsv( $fh, $row );
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	}

	/**
	 * Build a before/after CSV of a job's changes and return the file path.
	 *
	 * @param int $job_id Job id.
	 */
	public static function changes_csv( int $job_id ): string {
		$file = Helper::private_dir() . '/changes-' . $job_id . '-' . Helper::token( 10 ) . '.csv';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$fh = fopen( $file, 'wb' );
		if ( ! $fh ) {
			return '';
		}
		fwrite( $fh, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		fputcsv( $fh, array( 'product_id', 'parent_id', 'field', 'before', 'after', 'changed_at', 'undone_at' ) );
		$after = 0;
		do {
			$rows = ChangeRepository::for_job(
				$job_id,
				array(
					'after_id' => $after,
					'limit'    => 2000,
				)
			);
			foreach ( $rows as $r ) {
				fputcsv(
					$fh,
					array(
						$r['product_id'],
						$r['parent_id'],
						$r['field_key'],
						SafeCell::csv( $r['old_value'] ),
						SafeCell::csv( $r['new_value'] ),
						$r['changed_at'],
						(string) $r['reverted_at'],
					)
				);
				$after = (int) $r['id'];
			}
		} while ( count( $rows ) === 2000 );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $file;
	}
}
