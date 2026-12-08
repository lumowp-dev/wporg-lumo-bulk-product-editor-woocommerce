<?php
/**
 * Job lifecycle: create, plan, preview, dry run, start, pause, resume, cancel, retry.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Jobs;

use LumoBulkEditorLite\Columns\Registry;
use LumoBulkEditorLite\Core\Capabilities;
use LumoBulkEditorLite\Core\Helper;
use LumoBulkEditorLite\Engine\EngineException;
use LumoBulkEditorLite\Query\Builder;
use LumoBulkEditorLite\Storage\ItemRepository;
use LumoBulkEditorLite\Storage\JobRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Entry points used by REST, CLI, schedules and tests.
 */
final class JobService {

	public const PREVIEW_SIZE = 50;

	/**
	 * Create and plan a bulk job.
	 *
	 * @param array<string, mixed> $filter  Filter DSL.
	 * @param array<string, mixed> $ops     { ops: [...] } or a lifecycle action.
	 * @param array<string, mixed> $args    title, summary, type, options, schedule_id.
	 * @return array<string, mixed> Job row.
	 * @throws EngineException On invalid input.
	 */
	public static function create( array $filter, array $ops, array $args = array() ): array {
		$ops     = self::validate_ops( $ops );
		$builder = new Builder( $filter );
		$type    = ! empty( $ops['lifecycle'] ) ? 'lifecycle' : (string) ( $args['type'] ?? 'bulk' );
		$id      = JobRepository::insert(
			array(
				'type'        => $type,
				'status'      => 'draft',
				'title'       => mb_substr( sanitize_text_field( (string) ( $args['title'] ?? '' ) ), 0, 250 ),
				'summary'     => mb_substr( sanitize_textarea_field( (string) ( $args['summary'] ?? '' ) ), 0, 2000 ),
				'filter'      => $builder->filter(),
				'ops'         => $ops,
				'scope'       => $builder->filter()['scope'],
				'options'     => isset( $args['options'] ) && is_array( $args['options'] ) ? $args['options'] : array(),
				'schedule_id' => (int) ( $args['schedule_id'] ?? 0 ),
			)
		);
		self::plan( $id, $builder );
		return (array) JobRepository::get( $id );
	}

	/**
	 * Resolve product items for a job.
	 *
	 * @param int     $job_id  Job id.
	 * @param Builder $builder Builder of the job filter.
	 */
	public static function plan( int $job_id, Builder $builder ): void {
		ItemRepository::delete_for_job( $job_id );
		$seq = 0;
		$builder->each(
			static function ( array $rows ) use ( $job_id, &$seq ) {
				$map = array();
				foreach ( $rows as $r ) {
					$map[ $r['id'] ] = $r['parent'];
				}
				$seq = ItemRepository::insert_many( $job_id, $map, $seq );
			}
		);

		JobRepository::update( $job_id, array( 'total' => $seq ) );
	}

	/**
	 * Validate ops before storing.
	 *
	 * @param array<string, mixed> $ops Ops payload.
	 * @return array<string, mixed>
	 * @throws EngineException On invalid ops.
	 */
	public static function validate_ops( array $ops ): array {
		if ( ! empty( $ops['lifecycle'] ) ) {
			$action = (string) $ops['lifecycle'];
			if ( ! in_array( $action, array( 'trash', 'restore', 'delete', 'duplicate' ), true ) ) {
				throw new EngineException( 'invalid_lifecycle' );
			}
			if ( in_array( $action, array( 'delete', 'trash' ), true ) && ! Capabilities::can( Capabilities::DELETE_PRODUCTS, 'lifecycle' ) ) {
				throw new EngineException( 'forbidden:delete' );
			}
			return array(
				'lifecycle' => $action,
				'copies'    => max( 1, min( 20, (int) ( $ops['copies'] ?? 1 ) ) ),
			);
		}
		return array( 'ops' => self::validate_op_list( (array) ( $ops['ops'] ?? array() ) ) );
	}

	/**
	 * Validate a flat op list.
	 *
	 * @param array<int, mixed> $list Ops.
	 * @return array<int, array<string, mixed>>
	 * @throws EngineException On invalid ops.
	 */
	private static function validate_op_list( array $list ): array {
		if ( ! $list ) {
			throw new EngineException( 'no_ops' );
		}
		$out = array();
		foreach ( $list as $op ) {
			if ( ! is_array( $op ) ) {
				continue;
			}
			$field = (string) ( $op['field'] ?? '' );
			$code  = sanitize_key( (string) ( $op['op'] ?? '' ) );
			$col   = Registry::get( $field );
			if ( ! in_array( $code, array( 'clear_sale', 'swap_regular_sale' ), true ) ) {
				if ( ! $col ) {
					throw new EngineException( 'unknown_field:' . $field ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Error code, not output; Messages maps it to translated text.
				}
				if ( ! empty( $col['read_only'] ) ) {
					throw new EngineException( 'read_only:' . $field ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Error code, not output; Messages maps it to translated text.
				}
				if ( ! in_array( $code, $col['ops'], true ) ) {
					throw new EngineException( 'unknown_op:' . $code ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Error code, not output; Messages maps it to translated text.
				}
			} else {
				$field = 'sale_price';
			}
			if ( ! Capabilities::can_write_field( $field ) ) {
				throw new EngineException( 'forbidden:' . $field ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Error code, not output; Messages maps it to translated text.
			}
			$clean = array(
				'field' => $field,
				'op'    => $code,
				'value' => self::clean_value( $op['value'] ?? '' ),
			);
			foreach ( array( 'value2', 'case_sensitive' ) as $extra ) {
				if ( isset( $op[ $extra ] ) ) {
					$clean[ $extra ] = self::clean_value( $op[ $extra ] );
				}
			}
			if ( ! empty( $op['rounding'] ) && is_array( $op['rounding'] ) ) {
				$clean['rounding'] = array(
					'step'   => preg_replace( '/[^0-9.]/', '', (string) ( $op['rounding']['step'] ?? '' ) ),
					'mode'   => in_array( $op['rounding']['mode'] ?? '', array( 'up', 'down', 'nearest' ), true ) ? $op['rounding']['mode'] : 'nearest',
					'ending' => preg_replace( '/[^0-9.]/', '', (string) ( $op['rounding']['ending'] ?? '' ) ),
				);
			}
			if ( ! empty( $op['guards'] ) && is_array( $op['guards'] ) ) {
				$clean['guards'] = array(
					'min'          => preg_replace( '/[^0-9.]/', '', (string) ( $op['guards']['min'] ?? '' ) ),
					'max'          => preg_replace( '/[^0-9.]/', '', (string) ( $op['guards']['max'] ?? '' ) ),
					'skip_on_sale' => ! empty( $op['guards']['skip_on_sale'] ),
				);
			}
			$out[] = $clean;
		}
		return $out;
	}

	/**
	 * Clean an op value (scalar, list, or small map).
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function clean_value( $value ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( array_slice( $value, 0, 500, true ) as $k => $v ) {
				$out[ is_int( $k ) ? $k : sanitize_key( (string) $k ) ] = self::clean_value( $v );
			}
			return $out;
		}
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return $value;
		}
		return wp_kses_post( (string) $value );
	}

	/**
	 * Preview: first items evaluated in memory plus quick totals.
	 *
	 * @param int $job_id Job id.
	 * @return array<string, mixed>
	 */
	public static function preview( int $job_id ): array {
		$job = JobRepository::get( $job_id );
		if ( ! $job ) {
			return array();
		}
		$proc  = new Processor( $job );
		$rows  = array();
		$stats = array(
			'changed'     => 0,
			'unchanged'   => 0,
			'skipped'     => array(),
			'errors'      => 0,
			'price_drops' => 0,
		);
		foreach ( ItemRepository::first( $job_id, self::PREVIEW_SIZE ) as $item ) {
			$eval  = $proc->evaluate( $item );
			$row   = self::diff_row( $item, $eval );
			$rows[] = $row;
			self::tally( $stats, $eval, $row );
		}
		if ( in_array( $job['status'], array( 'draft', 'previewed' ), true ) ) {
			JobRepository::update( $job_id, array( 'status' => 'previewed' ) );
		}
		return array(
			'job'    => self::public_job( (array) JobRepository::get( $job_id ) ),
			'rows'   => $rows,
			'sample' => $stats,
		);
	}

	/**
	 * Dry run one page of items (the client calls repeatedly with the returned cursor).
	 *
	 * @param int $job_id Job id.
	 * @param int $after  Last seq processed.
	 * @param int $limit  Page size.
	 * @return array{stats: array<string, mixed>, next: int, done: bool}
	 */
	public static function dry_run( int $job_id, int $after, int $limit = 200 ): array {
		$job   = JobRepository::get( $job_id );
		$stats = array(
			'changed'     => 0,
			'unchanged'   => 0,
			'skipped'     => array(),
			'errors'      => 0,
			'price_drops' => 0,
		);
		if ( ! $job ) {
			return array(
				'stats' => $stats,
				'next'  => $after,
				'done'  => true,
			);
		}
		$proc  = new Processor( $job );
		$items = ItemRepository::page( $job_id, $after, max( 10, min( 500, $limit ) ) );
		foreach ( $items as $item ) {
			$eval = $proc->evaluate( $item );
			self::tally( $stats, $eval, self::diff_row( $item, $eval ) );
			$after = (int) $item['seq'];
		}
		return array(
			'stats' => $stats,
			'next'  => $after,
			'done'  => count( $items ) < max( 10, min( 500, $limit ) ),
		);
	}

	/**
	 * Diff row for previews.
	 *
	 * @param array<string, mixed> $item Item.
	 * @param array<string, mixed> $eval Evaluation.
	 * @return array<string, mixed>
	 */
	private static function diff_row( array $item, array $eval ): array {
		$p      = $eval['product'];
		$fields = array();
		$drop   = false;
		foreach ( $eval['changes'] as $key => $new ) {
			$old      = $eval['before'][ $key ] ?? null;
			$col      = Registry::get( $key );
			$is_drop  = $col && 'price' === $col['type'] && is_numeric( $old ) && is_numeric( $new ) && (float) $new < (float) $old;
			$drop     = $drop || $is_drop;
			$fields[] = array(
				'key'  => $key,
				'old'  => $old,
				'new'  => $new,
				'drop' => $is_drop,
			);
		}
		return array(
			'id'     => (int) $item['product_id'],
			'parent' => (int) $item['parent_id'],
			'name'   => $p ? wp_strip_all_tags( $p->get_name() ) : '#' . (int) $item['product_id'],
			'sku'    => $p ? $p->get_sku() : '',
			'type'   => $p ? $p->get_type() : '',
			'fields' => $fields,
			'skip'   => $eval['skip'],
			'error'  => $eval['error'],
			'drop'   => $drop,
		);
	}

	/**
	 * Add one evaluation to stats.
	 *
	 * @param array<string, mixed> $stats Stats.
	 * @param array<string, mixed> $eval  Evaluation.
	 * @param array<string, mixed> $row   Diff row.
	 */
	private static function tally( array &$stats, array $eval, array $row ): void {
		if ( $eval['error'] ) {
			++$stats['errors'];
		} elseif ( $eval['skip'] ) {
			if ( 'unchanged' === $eval['skip'] ) {
				++$stats['unchanged'];
			} else {
				$stats['skipped'][ $eval['skip'] ] = ( $stats['skipped'][ $eval['skip'] ] ?? 0 ) + 1;
			}
		} else {
			++$stats['changed'];
			if ( $row['drop'] ) {
				++$stats['price_drops'];
			}
		}
	}

	/**
	 * Start (queue) a job.
	 *
	 * @param int  $job_id Job id.
	 * @param int  $typed  Typed confirmation count.
	 * @param bool $force  Skip the typed check (schedules, CLI).
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function start( int $job_id, int $typed = 0, bool $force = false ) {
		$job = JobRepository::get( $job_id );
		if ( ! $job ) {
			return new \WP_Error( 'lumobulk_not_found', __( 'Job not found.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 404 ) );
		}
		if ( ! StateMachine::can( $job['status'], 'queued' ) ) {
			return new \WP_Error( 'lumobulk_bad_state', __( 'This job cannot be started in its current state.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 409 ) );
		}
		if ( ! Runner::runs( (string) $job['type'] ) ) {
			return new \WP_Error( 'lumobulk_bad_state', __( 'This job was created by Lumo Bulk Editor Pro and can only run there.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 409 ) );
		}
		$threshold = (int) \LumoBulkEditorLite\Core\Settings::get( 'safety', 'confirm_threshold' );
		if ( ! $force && $job['total'] > $threshold && $typed !== $job['total'] ) {
			return new \WP_Error( 'lumobulk_confirm', __( 'Please type the number of products to confirm this large change.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 400 ) );
		}
		$holder = Lock::read();
		if ( Runner::writes( (string) $job['type'] ) && $holder['job'] && $holder['job'] !== $job_id && $holder['expires'] > time() ) {
			$other = JobRepository::get( $holder['job'] );
			if ( $other && 'running' === $other['status'] ) {
				return new \WP_Error( 'lumobulk_busy', __( 'Another change is running right now. Please wait for it to finish or pause it first.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 409, 'job' => $holder['job'] ) );
			}
		}
		if ( 0 === (int) $job['total'] ) {
			JobRepository::update(
				$job_id,
				array(
					'status'      => 'done',
					'finished_at' => Helper::now(),
				)
			);

			// Hook: lumobulk/jobs/finished. Fires when a job finishes (done or done_with_errors).
			do_action( 'lumobulk/jobs/finished', JobRepository::get( $job_id ) );
			return self::public_job( (array) JobRepository::get( $job_id ) );
		}
		JobRepository::update( $job_id, array( 'status' => 'queued' ) );
		Runner::enqueue( $job_id );
		return self::public_job( (array) JobRepository::get( $job_id ) );
	}

	/**
	 * Change status (pause, resume, cancel).
	 *
	 * @param int    $job_id Job id.
	 * @param string $action pause|resume|cancel|retry.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function control( int $job_id, string $action ) {
		$job = JobRepository::get( $job_id );
		if ( ! $job ) {
			return new \WP_Error( 'lumobulk_not_found', __( 'Job not found.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 404 ) );
		}
		$target = array(
			'pause'  => 'paused',
			'resume' => 'queued',
			'cancel' => 'cancelled',
			'retry'  => 'queued',
		);
		if ( ! isset( $target[ $action ] ) || ! StateMachine::can( $job['status'], $target[ $action ] ) ) {
			return new \WP_Error( 'lumobulk_bad_state', __( 'This action is not available right now.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 409 ) );
		}
		if ( 'queued' === $target[ $action ] && ! Runner::runs( (string) $job['type'] ) ) {
			return new \WP_Error( 'lumobulk_bad_state', __( 'This job was created by Lumo Bulk Editor Pro and can only run there.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 409 ) );
		}
		if ( 'retry' === $action ) {
			$reset = ItemRepository::reset_failed( $job_id );
			if ( $reset < 1 ) {
				return new \WP_Error( 'lumobulk_nothing', __( 'There are no failed products left to retry.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 409 ) );
			}
			JobRepository::add_counts(
				$job_id,
				array(
					'failed'    => -$reset,
					'processed' => -$reset,
				)
			);
		}
		$data = array( 'status' => $target[ $action ] );
		if ( 'cancel' === $action ) {
			$data['finished_at'] = Helper::now();
			Lock::release( $job_id );
		}
		JobRepository::update( $job_id, $data );
		if ( 'queued' === $target[ $action ] ) {
			Runner::enqueue( $job_id );
		}
		return self::public_job( (array) JobRepository::get( $job_id ) );
	}

	/**
	 * Job data for clients.
	 *
	 * @param array<string, mixed> $job Job row.
	 * @return array<string, mixed>
	 */
	public static function public_job( array $job ): array {
		if ( ! $job ) {
			return array();
		}
		$user = get_userdata( (int) $job['user_id'] );
		unset( $job['options']['formula_vars'] );
		$job['user_name'] = $user ? $user->display_name : '';
		$job['progress']  = $job['total'] > 0 ? round( min( 100, $job['processed'] / $job['total'] * 100 ), 1 ) : 0;
		$job['skip_reasons'] = in_array( $job['status'], array( 'running', 'queued', 'paused', 'draft', 'previewed' ), true ) ? array() : ItemRepository::skip_reasons( (int) $job['id'] );
		return $job;
	}
}
