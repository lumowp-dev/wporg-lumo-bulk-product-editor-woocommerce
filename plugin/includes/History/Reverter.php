<?php
/**
 * Undo jobs, products or single fields.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\History;

use LumoBulkEditorLite\Columns\Access;
use LumoBulkEditorLite\Engine\Applier;
use LumoBulkEditorLite\Jobs\Processor;
use LumoBulkEditorLite\Jobs\StateMachine;
use LumoBulkEditorLite\Storage\ChangeRepository;
use LumoBulkEditorLite\Storage\ItemRepository;
use LumoBulkEditorLite\Storage\JobRepository;
use LumoBulkEditorLite\Storage\Tables;

defined( 'ABSPATH' ) || exit;

/**
 * Creates "revert" jobs and restores old values when nothing changed since.
 */
final class Reverter {

	/**
	 * Create a revert job.
	 *
	 * @param int                  $source_job Job to undo.
	 * @param array<string, mixed> $args       product_id, field_key, change_id, force.
	 * @return array<string, mixed>|\WP_Error Revert job.
	 */
	public static function create( int $source_job, array $args = array() ) {
		$source = JobRepository::get( $source_job );
		if ( ! $source ) {
			return new \WP_Error( 'lumobulk_not_found', __( 'Job not found.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 404 ) );
		}
		if ( in_array( $source['status'], array( 'queued', 'running' ), true ) ) {
			return new \WP_Error( 'lumobulk_busy', __( 'Pause or wait for this job to finish before undoing it.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 409 ) );
		}
		if ( 'reverted' === $source['status'] ) {
			return new \WP_Error( 'lumobulk_done', __( 'This change was already undone.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 409 ) );
		}
		$filter = array(
			'product_id' => (int) ( $args['product_id'] ?? 0 ),
			'field_key'  => sanitize_key( (string) ( $args['field_key'] ?? '' ) ),
			'change_id'  => (int) ( $args['change_id'] ?? 0 ),
			'force'      => ! empty( $args['force'] ),
		);
		if ( '' === $filter['field_key'] && ! empty( $args['field_key'] ) ) {
			$filter['field_key'] = substr( preg_replace( '/[^A-Za-z0-9_:\-.]/', '', (string) $args['field_key'] ), 0, 100 );
		}

		$products = self::affected_products( $source_job, $filter );
		if ( ! $products ) {
			return new \WP_Error( 'lumobulk_nothing', __( 'There is nothing left to undo for this change.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 409 ) );
		}

		$title = sprintf(
			/* translators: %s: title of the change being undone */
			__( 'Undo: %s', 'lumo-bulk-product-editor-woocommerce' ),
			'' !== $source['title'] ? $source['title'] : '#' . $source_job
		);
		$id = JobRepository::insert(
			array(
				'type'          => 'revert',
				'status'        => 'draft',
				'title'         => mb_substr( $title, 0, 250 ),
				'filter'        => array(),
				'ops'           => array(),
				'options'       => array_merge( $filter, array( 'source_job' => $source_job ) ),
				'parent_job_id' => $source_job,
			)
		);
		$seq = ItemRepository::insert_many( $id, $products );
		JobRepository::update( $id, array( 'total' => $seq ) );
		return (array) JobRepository::get( $id );
	}

	/**
	 * Products with active changes in a job.
	 *
	 * @param int                  $job_id Job id.
	 * @param array<string, mixed> $filter product_id, field_key, change_id.
	 * @return array<int, int> product_id => parent_id
	 */
	private static function affected_products( int $job_id, array $filter ): array {
		global $wpdb;
		$table = Tables::name( 'changes' );
		$where = array( $wpdb->prepare( 'job_id = %d', $job_id ), 'reverted_at IS NULL' );
		if ( $filter['product_id'] ) {
			$where[] = $wpdb->prepare( 'product_id = %d', $filter['product_id'] );
		}
		if ( '' !== $filter['field_key'] ) {
			$where[] = $wpdb->prepare( 'field_key = %s', $filter['field_key'] );
		}
		if ( $filter['change_id'] ) {
			$where[] = $wpdb->prepare( 'id = %d', $filter['change_id'] );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Built only from prepared fragments and integer ids.
		$rows = $wpdb->get_results( "SELECT product_id, MAX(parent_id) AS parent_id FROM {$table} WHERE " . implode( ' AND ', $where ) . ' GROUP BY product_id ORDER BY product_id ASC', ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r['product_id'] ] = (int) $r['parent_id'];
		}
		return $out;
	}

	/**
	 * Runner handler for one product.
	 *
	 * @param array<string, mixed> $job  Revert job.
	 * @param array<string, mixed> $item Item.
	 * @param Processor            $proc Processor bound to the revert job.
	 * @return array{status: int, message: string, parent: int}
	 */
	public static function handle( array $job, array $item, Processor $proc ): array {
		$opts    = (array) $job['options'];
		$pid     = (int) $item['product_id'];
		$parent  = (int) $item['parent_id'];
		$changes = ChangeRepository::for_job(
			(int) ( $opts['source_job'] ?? 0 ),
			array(
				'product_id'  => $pid,
				'field_key'   => (string) ( $opts['field_key'] ?? '' ),
				'only_active' => true,
				'limit'       => 500,
			)
		);
		if ( ! empty( $opts['change_id'] ) ) {
			$changes = array_values(
				array_filter(
					$changes,
					static function ( $c ) use ( $opts ) {
						return (int) $c['id'] === (int) $opts['change_id'];
					}
				)
			);
		}
		if ( ! $changes ) {
			return array(
				'status'  => ItemRepository::SKIPPED,
				'message' => 'unchanged',
				'parent'  => $parent,
			);
		}

		$lifecycle = array_filter(
			$changes,
			static function ( $c ) {
				return '_lifecycle' === $c['field_key'];
			}
		);
		if ( $lifecycle ) {
			return self::undo_lifecycle( $job, reset( $lifecycle ), $parent );
		}

		$product = wc_get_product( $pid );
		if ( ! $product ) {
			return array(
				'status'  => ItemRepository::FAILED,
				'message' => 'not_found',
				'parent'  => $parent,
			);
		}

		$keys      = array_values( array_unique( array_column( $changes, 'field_key' ) ) );
		$current   = Access::read( $product, $keys );
		$restore   = array();
		$attribute_settings = array();
		$ids       = array();
		$conflicts = 0;
		foreach ( $changes as $c ) {
			$key = $c['field_key'];
			if ( ! array_key_exists( $key, $current ) ) {
				continue;
			}
			$removed_attribute = $c['old_attribute_settings'] ?? null;
			$matches           = Applier::same( $current[ $key ], $c['new_value'] );
			if ( $removed_attribute && null !== Access::attribute_settings( $product, $key ) ) {
				$matches = false;
			}
			if ( ! empty( $opts['force'] ) || $matches ) {
				$restore[ $key ] = $c['old_value'];
				$ids[]           = (int) $c['id'];
				if ( $removed_attribute ) {
					$attribute_settings[ $key ] = $removed_attribute;
				}
			} else {
				++$conflicts;
			}
		}
		if ( ! $restore ) {
			return array(
				'status'  => ItemRepository::SKIPPED,
				'message' => 'conflict',
				'parent'  => $parent,
			);
		}
		$proc->write( $product, $restore, 'revert', false, $attribute_settings );
		ChangeRepository::mark_reverted( $ids );

		// Hook: lumobulk/history/reverted. Fires after a product's changes are undone.
		do_action( 'lumobulk/history/reverted', $product, $restore, $job );

		return array(
			'status'  => ItemRepository::DONE,
			'message' => $conflicts ? 'partial_conflict' : '',
			'parent'  => $parent,
		);
	}

	/**
	 * Undo trash, restore and duplicate actions.
	 *
	 * @param array<string, mixed> $job    Revert job.
	 * @param array<string, mixed> $change Change row.
	 * @param int                  $parent Parent id.
	 * @return array{status: int, message: string, parent: int}
	 */
	private static function undo_lifecycle( array $job, array $change, int $parent ): array {
		$pid = (int) $change['product_id'];
		$new = (string) $change['new_value'];
		$out = array(
			'status'  => ItemRepository::DONE,
			'message' => '',
			'parent'  => $parent,
		);
		if ( 'trash' === $new ) {
			wp_untrash_post( $pid );
			$old = (string) $change['old_value'];
			if ( '' !== $old && 'trash' !== $old ) {
				wp_update_post(
					array(
						'ID'          => $pid,
						'post_status' => $old,
					)
				);
			}
		} elseif ( 0 === strpos( $new, 'duplicated:' ) ) {
			foreach ( array_filter( array_map( 'intval', explode( ',', substr( $new, 11 ) ) ) ) as $copy ) {
				$p = wc_get_product( $copy );
				if ( $p ) {
					$p->delete( false );
				}
			}
		} elseif ( 'deleted' === $new ) {
			return array_merge( $out, array( 'status' => ItemRepository::SKIPPED, 'message' => 'cannot_undo_delete' ) );
		} else {
			$p = wc_get_product( $pid );
			if ( $p ) {
				$p->delete( false );
			}
		}
		ChangeRepository::mark_reverted( array( (int) $change['id'] ) );
		unset( $job );
		return $out;
	}

	/**
	 * After a whole-job revert finishes cleanly, mark the source job reverted.
	 *
	 * @param array<string, mixed>|null $job Finished job.
	 */
	public static function on_finished( $job ): void {
		if ( ! is_array( $job ) || 'revert' !== $job['type'] ) {
			return;
		}
		$opts = (array) $job['options'];
		if ( ! empty( $opts['product_id'] ) || ! empty( $opts['field_key'] ) || ! empty( $opts['change_id'] ) ) {
			return;
		}
		$source = JobRepository::get( (int) ( $opts['source_job'] ?? 0 ) );
		if ( ! $source ) {
			return;
		}
		$left = ChangeRepository::for_job(
			(int) $source['id'],
			array(
				'only_active' => true,
				'limit'       => 1,
			)
		);
		if ( ! $left && StateMachine::can( $source['status'], 'reverted' ) ) {
			JobRepository::update( (int) $source['id'], array( 'status' => 'reverted' ) );
		}
	}
}
