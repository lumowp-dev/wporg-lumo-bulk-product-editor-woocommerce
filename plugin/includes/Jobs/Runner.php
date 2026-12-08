<?php
/**
 * Background chunk runner on Action Scheduler.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Jobs;

use LumoBulkEditorLite\Core\Features;
use LumoBulkEditorLite\Core\Helper;
use LumoBulkEditorLite\Core\Settings;
use LumoBulkEditorLite\Storage\ChangeRepository;
use LumoBulkEditorLite\Storage\ItemRepository;
use LumoBulkEditorLite\Storage\JobRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Processes items until the time or memory budget is used, then re-queues itself.
 */
final class Runner {

	public const HOOK  = 'lumobulk/jobs/run_chunk';
	public const GROUP = 'lumobulk';

	/**
	 * Item handlers by job type.
	 *
	 * @var array<string, callable>
	 */
	private static $handlers = array();

	/**
	 * Module boot.
	 */
	public function boot(): void {
		add_action( self::HOOK, array( __CLASS__, 'run_chunk' ), 10, 1 );
		add_action( 'action_scheduler_after_process_queue', array( __CLASS__, 'cleanup_actions' ) );
		add_action( 'lumobulk/jobs/finished', array( \LumoBulkEditorLite\IO\Exporter::class, 'on_finished' ), 5 );
		self::register_handler( 'lifecycle', array( Lifecycle::class, 'handle' ) );
		self::register_handler( 'revert', array( \LumoBulkEditorLite\History\Reverter::class, 'handle' ) );
		self::register_handler( 'export', array( \LumoBulkEditorLite\IO\Exporter::class, 'handle' ) );
		if ( Features::enabled( 'import' ) ) {
			self::register_handler( 'import', array( \LumoBulkEditorLite\IO\Importer::class, 'handle' ) );
		}
	}

	/**
	 * Register a handler for a job type.
	 *
	 * @param string   $type    Job type.
	 * @param callable $handler fn( array $job, array $item, Processor $proc, bool $fast ): array{status,message,parent}.
	 */
	public static function register_handler( string $type, $handler ): void {
		self::$handlers[ $type ] = $handler;
	}

	/**
	 * Whether this edition can run a job type.
	 *
	 * @param string $type Job type.
	 */
	public static function runs( string $type ): bool {
		return isset( self::$handlers[ $type ] ) || in_array( $type, array( 'bulk', 'inline' ), true );
	}

	/**
	 * Queue the next chunk.
	 *
	 * @param int $job_id Job id.
	 */
	public static function enqueue( int $job_id ): void {
		if ( ! function_exists( 'as_enqueue_async_action' ) ) {
			return;
		}
		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( self::HOOK, array( 'job_id' => $job_id ), self::GROUP ) ) {
			return;
		}
		as_enqueue_async_action( self::HOOK, array( 'job_id' => $job_id ), self::GROUP );
	}

	/**
	 * Run one chunk of a job.
	 *
	 * @param int  $job_id  Job id.
	 * @param bool $requeue Queue the next chunk when items remain.
	 * @return array{processed: int, remaining: int, status: string}
	 */
	public static function run_chunk( $job_id, bool $requeue = true ): array {
		$job_id = (int) ( is_array( $job_id ) ? ( $job_id['job_id'] ?? 0 ) : $job_id );
		$job    = JobRepository::get( $job_id );
		$none   = array(
			'processed' => 0,
			'remaining' => 0,
			'status'    => $job ? (string) $job['status'] : 'missing',
		);
		if ( ! $job || ! in_array( $job['status'], array( 'queued', 'running' ), true ) ) {
			return $none;
		}
		// Job types this edition cannot run (left by another edition) stay untouched.
		if ( ! self::runs( (string) $job['type'] ) ) {
			return $none;
		}

		if ( ! self::claim_worker( $job_id ) ) {
			return $none;
		}
		$exclusive = self::writes( (string) $job['type'] );
		$lock      = $exclusive ? Lock::acquire( $job_id ) : true;
		if ( true !== $lock ) {
			self::release_worker( $job_id );
			// Another job holds the lock; try again shortly.
			if ( $requeue && function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action( time() + 30, self::HOOK, array( 'job_id' => $job_id ), self::GROUP );
			}
			return $none;
		}

		if ( 'queued' === $job['status'] ) {
			$data = array( 'status' => 'running' );
			if ( empty( $job['started_at'] ) ) {
				$data['started_at'] = Helper::now();

				// Hook: lumobulk/jobs/started. Fires when a job starts processing.
				do_action( 'lumobulk/jobs/started', $job );
			}
			JobRepository::update( $job_id, $data );
			$job['status'] = 'running';
		}

		$started   = microtime( true );
		$budget    = self::time_budget();
		$mem_limit = self::memory_limit();
		$chunk     = self::chunk_size( $job );
		$fast      = 'fast' === Settings::get( 'performance', 'write_mode' ) && 'bulk' === $job['type'];
		$proc      = new Processor( $job );
		$handler   = self::$handlers[ $job['type'] ] ?? null;
		if ( null === $handler && ! in_array( $job['type'], array( 'bulk', 'inline' ), true ) ) {
			JobRepository::update(
				$job_id,
				array(
					'status'      => 'failed',
					'finished_at' => Helper::now(),
				)
			);
			Lock::release( $job_id );
			self::release_worker( $job_id );
			return $none;
		}
		$counts    = array(
			'processed' => 0,
			'succeeded' => 0,
			'failed'    => 0,
			'skipped'   => 0,
		);
		$written   = array();
		$parents   = array();
		$stopped   = false;

		global $wpdb;

		// Hook: lumobulk/jobs/use_transaction. Whether each chunk is written in one database transaction (one disk flush per chunk, all-or-nothing on a crash).
		$tx       = $exclusive && (bool) apply_filters( 'lumobulk/jobs/use_transaction', true, $job );
		$deferred = wp_defer_term_counting();
		wp_defer_term_counting( true );
		if ( $tx ) {
			$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( $tx ) {
			ChangeRepository::begin_batch();
		}
		$marks = array();
		try {
			$items = ItemRepository::next_pending( $job_id, $chunk );
			self::prime( $items );
			foreach ( $items as $i => $item ) {
				try {
					$res = $handler ? call_user_func( $handler, $job, $item, $proc, $fast ) : $proc->run_bulk_item( $item, $fast );
				} catch ( \Throwable $e ) {
					$res = array(
						'status'  => ItemRepository::FAILED,
						'message' => substr( $e->getMessage(), 0, 240 ),
						'parent'  => (int) $item['parent_id'],
					);
				}
				if ( $tx ) {
					$marks[] = array( (int) $item['product_id'], (int) $res['status'], (string) $res['message'] );
				} else {
					ItemRepository::mark( $job_id, (int) $item['product_id'], (int) $res['status'], (string) $res['message'] );
				}
				++$counts['processed'];
				$key = array(
					ItemRepository::DONE    => 'succeeded',
					ItemRepository::FAILED  => 'failed',
					ItemRepository::SKIPPED => 'skipped',
				)[ (int) $res['status'] ] ?? 'failed';
				++$counts[ $key ];
				if ( ItemRepository::DONE === (int) $res['status'] ) {
					$written[] = (int) $item['product_id'];
					if ( ! empty( $res['parent'] ) ) {
						$parents[] = (int) $res['parent'];
					}
				}

				$elapsed = microtime( true ) - $started;
				if ( $elapsed > $budget || memory_get_usage( true ) > $mem_limit ) {
					$stopped = $i < count( $items ) - 1;
					break;
				}
				if ( 0 === ( $i + 1 ) % 10 ) {
					$status = self::fresh_status( $job_id );
					if ( 'running' !== $status ) {
						break;
					}
				}
			}
			ItemRepository::mark_many( $job_id, $marks );
			ChangeRepository::flush();
			Sync::after_chunk( $written, $parents, $fast && Sync::prices_only( $job ) );
			if ( $tx ) {
				$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$tx = false;
			}
		} finally {
			ChangeRepository::discard();
			if ( $tx ) {
				$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				wp_cache_flush_runtime();
				$counts = array_fill_keys( array_keys( $counts ), 0 );
			}
			wp_defer_term_counting( $deferred );
			self::release_worker( $job_id );
		}

		JobRepository::add_counts( $job_id, $counts );
		if ( $exclusive ) {
			Lock::heartbeat( $job_id );
		}
		self::adapt_chunk( $job, $chunk, microtime( true ) - $started, $budget, $stopped );
		Sync::free_memory();

		// Hook: lumobulk/jobs/chunk_done. Fires after each processed chunk.
		do_action( 'lumobulk/jobs/chunk_done', $job_id, $counts );

		$remaining = ItemRepository::counts( $job_id )['pending'];
		$status    = self::fresh_status( $job_id );
		if ( 'running' === $status ) {
			if ( $remaining > 0 ) {
				if ( $requeue ) {
					self::enqueue( $job_id );
				}
			} else {
				self::finish( $job_id );
				$status = self::fresh_status( $job_id );
			}
		} else {
			Lock::release( $job_id );
		}
		return array(
			'processed' => $counts['processed'],
			'remaining' => $remaining,
			'status'    => $status,
		);
	}

	/**
	 * Mark a job finished and fire events.
	 *
	 * @param int $job_id Job id.
	 */
	public static function finish( int $job_id ): void {
		$counts = ItemRepository::counts( $job_id );
		$status = $counts['failed'] > 0 ? 'done_with_errors' : 'done';
		JobRepository::update(
			$job_id,
			array(
				'status'      => $status,
				'finished_at' => Helper::now(),
				'processed'   => $counts['done'] + $counts['failed'] + $counts['skipped'],
				'succeeded'   => $counts['done'],
				'failed'      => $counts['failed'],
				'skipped'     => $counts['skipped'],
			)
		);
		Lock::release( $job_id );
		$job = JobRepository::get( $job_id );

		// Hook: lumobulk/jobs/finished. Fires when a job finishes (done or done_with_errors).
		do_action( 'lumobulk/jobs/finished', $job );
	}

	/**
	 * Run a job to completion in the current request (CLI, tests, small jobs).
	 *
	 * @param int $job_id    Job id.
	 * @param int $max_loops Safety limit.
	 */
	public static function run_now( int $job_id, int $max_loops = 100000 ): string {
		$status = '';
		for ( $i = 0; $i < $max_loops; $i++ ) {
			$res    = self::run_chunk( $job_id, false );
			$status = $res['status'];
			if ( 'running' !== $status || 0 === $res['remaining'] ) {
				break;
			}
		}
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, array( 'job_id' => $job_id ), self::GROUP );
		}
		return $status;
	}

	/**
	 * Only one worker per job at a time (Action Scheduler and the progress poll may overlap).
	 *
	 * @param int $job_id Job id.
	 */
	private static function claim_worker( int $job_id ): bool {
		$key   = 'lumobulk_worker_' . $job_id;
		$until = time() + (int) ceil( self::time_budget() ) + 30;
		if ( add_option( $key, (string) $until, '', false ) ) {
			return true;
		}
		wp_cache_delete( $key, 'options' );
		$current = (int) get_option( $key, 0 );
		if ( $current < time() ) {
			delete_option( $key );
			return add_option( $key, (string) $until, '', false );
		}
		return false;
	}

	/**
	 * Release the worker mutex.
	 *
	 * @param int $job_id Job id.
	 */
	private static function release_worker( int $job_id ): void {
		delete_option( 'lumobulk_worker_' . $job_id );
	}

	/**
	 * Load posts, meta and terms for a chunk in a few queries instead of several per product.
	 *
	 * @param array<int, array<string, mixed>> $items Chunk items.
	 */
	private static function prime( array $items ): void {
		$ids = array();
		foreach ( $items as $item ) {
			$ids[] = (int) $item['product_id'];
			if ( ! empty( $item['parent_id'] ) ) {
				$ids[] = (int) $item['parent_id'];
			}
		}
		$ids = array_values( array_unique( array_filter( $ids ) ) );
		if ( ! $ids ) {
			return;
		}
		get_posts(
			array(
				'post__in'               => $ids,
				'post_type'              => array( 'product', 'product_variation' ),
				'post_status'            => 'any',
				'posts_per_page'         => count( $ids ),
				'orderby'                => 'post__in',
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => true,
			)
		);
	}

	/**
	 * Whether a job type changes products (and so must hold the one-writer lock).
	 *
	 * @param string $type Job type.
	 */
	public static function writes( string $type ): bool {
		return 'export' !== $type;
	}

	/**
	 * Process a chunk inline when no background worker ran recently (keeps progress moving
	 * on hosts where WP-Cron is slow or disabled). Safe with the worker mutex.
	 *
	 * @param array<string, mixed> $job Job.
	 */
	public static function nudge( array $job ): void {
		if ( ! in_array( $job['status'], array( 'queued', 'running' ), true ) ) {
			return;
		}
		$beat = ! empty( $job['heartbeat_at'] ) ? strtotime( $job['heartbeat_at'] . ' UTC' ) : 0;
		if ( $beat && time() - $beat < 8 ) {
			return;
		}
		self::run_chunk( (int) $job['id'], true );
	}

	/**
	 * Current status without cache.
	 *
	 * @param int $job_id Job id.
	 */
	private static function fresh_status( int $job_id ): string {
		$job = JobRepository::get( $job_id );
		return $job ? (string) $job['status'] : 'missing';
	}

	/**
	 * Seconds a chunk may run.
	 */
	private static function time_budget(): float {
		$limit = (int) ini_get( 'max_execution_time' );
		$limit = $limit > 0 ? min( $limit, 30 ) : 30;
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			$limit = 30;
		}
		$share = max( 20, min( 90, (int) Settings::get( 'performance', 'time_share' ) ) ) / 100;

		// Hook: lumobulk/jobs/time_budget. Filter seconds a chunk may run.
		return (float) apply_filters( 'lumobulk/jobs/time_budget', $limit * $share );
	}

	/**
	 * Memory ceiling in bytes.
	 */
	private static function memory_limit(): int {
		$limit = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		if ( $limit <= 0 ) {
			$limit = 512 * MB_IN_BYTES;
		}
		$ratio = max( 40, min( 90, (int) Settings::get( 'performance', 'memory_ratio' ) ) ) / 100;

		// Hook: lumobulk/jobs/memory_limit. Filter the memory ceiling for a chunk.
		return (int) apply_filters( 'lumobulk/jobs/memory_limit', (int) ( $limit * $ratio ) );
	}

	/**
	 * Chunk size: setting, or adaptive value stored on the job.
	 *
	 * @param array<string, mixed> $job Job.
	 */
	private static function chunk_size( array $job ): int {
		$fixed = (int) Settings::get( 'performance', 'chunk_size' );
		$size  = $fixed > 0 ? $fixed : (int) ( $job['options']['chunk'] ?? 50 );

		// Hook: lumobulk/jobs/chunk_size. Filter items loaded per chunk.
		return max( 5, min( 500, (int) apply_filters( 'lumobulk/jobs/chunk_size', $size, $job ) ) );
	}

	/**
	 * Grow or shrink the adaptive chunk.
	 *
	 * @param array<string, mixed> $job     Job.
	 * @param int                  $chunk   Size used.
	 * @param float                $elapsed Seconds used.
	 * @param float                $budget  Budget.
	 * @param bool                 $stopped Whether the chunk stopped early.
	 */
	private static function adapt_chunk( array $job, int $chunk, float $elapsed, float $budget, bool $stopped ): void {
		if ( (int) Settings::get( 'performance', 'chunk_size' ) > 0 ) {
			return;
		}
		$next = self::next_chunk_size( $chunk, $elapsed, $budget, $stopped );
		if ( $next !== $chunk ) {
			$fresh = JobRepository::get( (int) $job['id'] );
			$opts  = $fresh ? (array) $fresh['options'] : array();
			$opts['chunk'] = $next;
			JobRepository::update( (int) $job['id'], array( 'options' => $opts ) );
		}
	}

	/**
	 * Adaptive chunk size: halve after a forced stop, grow 25% when well under budget. Bounds 5 to 500.
	 *
	 * @param int   $chunk   Size used.
	 * @param float $elapsed Seconds used.
	 * @param float $budget  Budget.
	 * @param bool  $stopped Whether the chunk stopped early.
	 */
	public static function next_chunk_size( int $chunk, float $elapsed, float $budget, bool $stopped ): int {
		if ( $stopped ) {
			return (int) max( 5, floor( $chunk / 2 ) );
		}
		if ( $elapsed < $budget * 0.4 ) {
			return (int) min( 500, ceil( $chunk * 1.25 ) );
		}
		return max( 5, min( 500, $chunk ) );
	}

	/**
	 * Remove completed actions of our group so the scheduler tables stay small.
	 */
	public static function cleanup_actions(): void {
		if ( ! class_exists( '\ActionScheduler' ) || mt_rand( 1, 20 ) > 1 ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- Cheap sampling.
			return;
		}
		global $wpdb;
		$group_table  = $wpdb->prefix . 'actionscheduler_groups';
		$action_table = $wpdb->prefix . 'actionscheduler_actions';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$group_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT group_id FROM {$group_table} WHERE slug = %s", self::GROUP ) );
		if ( $group_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$action_table} WHERE group_id = %d AND status = 'complete' AND scheduled_date_gmt < %s LIMIT 1000", $group_id, gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) );
		}
	}
}
