<?php
/**
 * Saves spreadsheet edits (small batches) with conflict checks and history.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Jobs;

use LumoBulkEditorLite\Columns\Access;
use LumoBulkEditorLite\Columns\Registry;
use LumoBulkEditorLite\Core\Capabilities;
use LumoBulkEditorLite\Core\Helper;
use LumoBulkEditorLite\Storage\JobRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Each save is recorded as an "inline" job so it can be undone like any other change.
 */
final class InlineSaver {

	public const MAX_ROWS = 100;

	/**
	 * Save rows.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows: id, changes (field => value), loaded (date_modified seen by the client).
	 * @return array{job_id: int, results: array<int, array<string, mixed>>}
	 */
	public static function save( array $rows ): array {
		$rows   = array_slice( $rows, 0, self::MAX_ROWS );
		$job_id = JobRepository::insert(
			array(
				'type'       => 'inline',
				'status'     => 'running',
				'title'      => __( 'Spreadsheet edits', 'lumo-bulk-product-editor-woocommerce' ),
				'filter'     => array(),
				'ops'        => array(),
				'total'      => count( $rows ),
				'started_at' => Helper::now(),
			)
		);
		$job  = (array) JobRepository::get( $job_id );
		$proc = new Processor( $job );

		$results  = array();
		$ok       = 0;
		$failed   = 0;
		$parents  = array();
		$written  = array();
		if ( ! function_exists( 'wp_check_post_lock' ) ) {
			require_once ABSPATH . 'wp-admin/includes/post.php';
		}
		$deferred = wp_defer_term_counting();
		wp_defer_term_counting( true );
		try {
			foreach ( $rows as $row ) {
				try {
					$res = self::save_row( $proc, is_array( $row ) ? $row : array() );
				} catch ( \Throwable $e ) {
					$res = array(
						'id'     => (int) ( $row['id'] ?? 0 ),
						'ok'     => false,
						'error'  => substr( $e->getMessage(), 0, 200 ),
						'parent' => 0,
						'values' => array(),
					);
				}
				$results[] = $res;
				if ( $res['ok'] ) {
					++$ok;
					$written[] = (int) $res['id'];
					if ( ! empty( $res['parent'] ) ) {
						$parents[] = (int) $res['parent'];
					}
				} else {
					++$failed;
				}
			}
			Sync::after_chunk( $written, $parents );
		} finally {
			wp_defer_term_counting( $deferred );
		}

		JobRepository::update(
			$job_id,
			array(
				'status'      => $failed ? 'done_with_errors' : 'done',
				'processed'   => count( $rows ),
				'succeeded'   => $ok,
				'failed'      => $failed,
				'finished_at' => Helper::now(),
			)
		);

		// Hook: lumobulk/jobs/finished. Fires when a job finishes (done or done_with_errors).
		do_action( 'lumobulk/jobs/finished', JobRepository::get( $job_id ) );

		return array(
			'job_id'  => $job_id,
			'results' => $results,
		);
	}

	/**
	 * Save one row.
	 *
	 * @param Processor            $proc Processor.
	 * @param array<string, mixed> $row  Row.
	 * @return array<string, mixed>
	 */
	private static function save_row( Processor $proc, array $row ): array {
		$id      = (int) ( $row['id'] ?? 0 );
		$changes = isset( $row['changes'] ) && is_array( $row['changes'] ) ? $row['changes'] : array();
		$out     = array(
			'id'     => $id,
			'ok'     => false,
			'error'  => '',
			'parent' => 0,
			'values' => array(),
		);
		$product = wc_get_product( $id );
		if ( ! $product || ! $changes ) {
			$out['error'] = $product ? 'no_changes' : 'not_found';
			return $out;
		}
		$out['parent'] = $product->get_parent_id();

		$lock_user = wp_check_post_lock( $id );
		if ( $lock_user ) {
			$user         = get_userdata( (int) $lock_user );
			$out['error'] = 'locked:' . ( $user ? $user->display_name : '' );
			return $out;
		}
		if ( ! empty( $row['loaded'] ) ) {
			$mod = $product->get_date_modified( 'edit' );
			if ( $mod && $mod->date_i18n( 'Y-m-d H:i' ) !== (string) $row['loaded'] && $mod->getTimestamp() > strtotime( (string) $row['loaded'] . ' ' . wp_timezone_string() ) + 60 ) {
				$out['error'] = 'conflict';
				return $out;
			}
		}

		$ops = array();
		foreach ( $changes as $key => $value ) {
			$key = (string) $key;
			$col = Registry::get( $key );
			if ( ! $col || ! empty( $col['read_only'] ) ) {
				$out['error'] = 'read_only:' . $key;
				return $out;
			}
			if ( ! Capabilities::can_write_field( $key ) ) {
				$out['error'] = 'forbidden:' . $key;
				return $out;
			}
			$ops[] = array(
				'field' => $key,
				'op'    => 'image' === $col['type'] && is_string( $value ) && preg_match( '#^https?://#', $value ) ? 'from_url' : ( in_array( $col['type'], array( 'terms', 'ids', 'downloads' ), true ) ? 'set' : ( ( '' === $value || null === $value ) && ! in_array( $col['type'], array( 'text', 'html', 'enum', 'bool' ), true ) ? 'clear' : 'set' ) ),
				'value' => $value,
			);
		}

		$tmp_job = $proc->job();
		$tmp_job['ops'] = array( 'ops' => $ops );
		$eval = ( new Processor( $tmp_job ) )->evaluate(
			array(
				'product_id' => $id,
				'parent_id'  => $product->get_parent_id(),
				'seq'        => 1,
			)
		);
		if ( $eval['error'] ) {
			$out['error'] = (string) $eval['error'];
			return $out;
		}
		if ( $eval['skip'] && 'unchanged' !== $eval['skip'] ) {
			$out['error'] = (string) $eval['skip'];
			return $out;
		}
		try {
			if ( $eval['changes'] ) {
				$proc->write( $product, $eval['changes'], 'inline' );
			}
		} catch ( \Throwable $e ) {
			$out['error'] = substr( $e->getMessage(), 0, 200 );
			return $out;
		}
		$fresh         = wc_get_product( $id );
		$out['ok']     = true;
		$out['values'] = $fresh ? Access::read( $fresh, array_merge( array_keys( $changes ), array( 'price', 'discount_percent', 'date_modified', 'stock_status' ) ) ) : array();
		return $out;
	}
}
