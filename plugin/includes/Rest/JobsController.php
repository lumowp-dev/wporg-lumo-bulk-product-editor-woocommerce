<?php
/**
 * Jobs, previews, controls, history and undo.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Rest;

use LumoBulkEditorLite\Core\Capabilities;
use LumoBulkEditorLite\History\Reverter;
use LumoBulkEditorLite\History\Snapshot;
use LumoBulkEditorLite\IO\Downloads;
use LumoBulkEditorLite\Jobs\JobService;
use LumoBulkEditorLite\Storage\ChangeRepository;
use LumoBulkEditorLite\Storage\ItemRepository;
use LumoBulkEditorLite\Storage\JobRepository;

defined( 'ABSPATH' ) || exit;

/**
 * /jobs routes.
 */
final class JobsController extends Controller {

	/**
	 * Register routes.
	 */
	public function register(): void {
		$this->route( '/jobs', 'POST', array( $this, 'create' ), Capabilities::RUN_JOBS );
		$this->route( '/jobs', 'GET', array( $this, 'index' ), Capabilities::USE_EDITOR );
		$this->route( '/jobs/(?P<id>\d+)', 'GET', array( $this, 'show' ), Capabilities::USE_EDITOR, $this->id_arg() );
		$this->route( '/jobs/(?P<id>\d+)/items', 'GET', array( $this, 'items' ), Capabilities::USE_EDITOR, $this->id_arg() );
		$this->route( '/jobs/(?P<id>\d+)/changes', 'GET', array( $this, 'changes' ), Capabilities::USE_EDITOR, $this->id_arg() );
		$this->route( '/jobs/(?P<id>\d+)/preview', 'POST', array( $this, 'preview' ), Capabilities::RUN_JOBS, $this->id_arg() );
		$this->route( '/jobs/(?P<id>\d+)/dry-run', 'POST', array( $this, 'dry_run' ), Capabilities::RUN_JOBS, $this->id_arg() );
		$this->route( '/jobs/(?P<id>\d+)/start', 'POST', array( $this, 'start' ), Capabilities::RUN_JOBS, $this->id_arg() );
		$this->route( '/jobs/(?P<id>\d+)/(?P<action>pause|resume|cancel|retry)', 'POST', array( $this, 'control' ), Capabilities::RUN_JOBS, $this->id_arg() );
		$this->route( '/jobs/(?P<id>\d+)/undo', 'POST', array( $this, 'undo' ), Capabilities::UNDO, $this->id_arg() );
		$this->route( '/jobs/(?P<id>\d+)/export-changes', 'POST', array( $this, 'export_changes' ), Capabilities::USE_EDITOR, $this->id_arg() );
		$this->route( '/jobs/(?P<id>\d+)/export-log', 'POST', array( $this, 'export_log' ), Capabilities::USE_EDITOR, $this->id_arg() );
		$this->route( '/changes/(?P<id>\d+)/undo', 'POST', array( $this, 'undo_change' ), Capabilities::UNDO, $this->id_arg() );
		$this->route( '/jobs/active', 'GET', array( $this, 'active' ), Capabilities::USE_EDITOR );
		$this->route( '/sample', 'POST', array( $this, 'sample' ), Capabilities::USE_EDITOR );
	}

	/**
	 * Instant before/after for a few products, without creating a job.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function sample( \WP_REST_Request $request ): \WP_REST_Response {
		$filter  = $this->arr( $request, 'filter' );
		$ops     = JobService::validate_ops( $this->arr( $request, 'ops' ) );
		$builder = new \LumoBulkEditorLite\Query\Builder( $filter );
		$job     = array(
			'id'      => 0,
			'ops'     => $ops,
			'options' => array(),
		);
		$proc    = new \LumoBulkEditorLite\Jobs\Processor( $job );
		$rows    = array();
		$limit   = max( 1, min( 10, (int) ( $request->get_param( 'limit' ) ? $request->get_param( 'limit' ) : 3 ) ) );
		foreach ( $builder->rows( 0, 60 ) as $r ) {
			$item = array(
				'product_id' => $r['id'],
				'parent_id'  => $r['parent'],
				'seq'        => count( $rows ) + 1,
				'rule_idx'   => -1,
			);
			$eval = $proc->evaluate( $item );
			if ( ! $eval['changes'] && count( $rows ) >= $limit ) {
				continue;
			}
			$fields = array();
			foreach ( $eval['changes'] as $key => $new ) {
				$fields[] = array(
					'key' => $key,
					'old' => $eval['before'][ $key ] ?? null,
					'new' => $new,
				);
			}
			$rows[] = array(
				'id'     => $r['id'],
				'name'   => $eval['product'] ? ProductsController::title( $eval['product'] ) : '#' . $r['id'],
				'fields' => $fields,
				'skip'   => $eval['skip'],
				'error'  => $eval['error'],
			);
			$changed = count(
				array_filter(
					$rows,
					static function ( $x ) {
						return ! empty( $x['fields'] );
					}
				)
			);
			if ( $changed >= $limit ) {
				break;
			}
		}
		$rows = array_slice(
			array_values(
				array_merge(
					array_filter(
						$rows,
						static function ( $x ) {
							return ! empty( $x['fields'] );
						}
					),
					array_filter(
						$rows,
						static function ( $x ) {
							return empty( $x['fields'] );
						}
					)
				)
			),
			0,
			$limit
		);
		return rest_ensure_response(
			array(
				'rows'  => $rows,
				'count' => $builder->count(),
			)
		);
	}

	/**
	 * Whether the current user may see a job.
	 *
	 * @param array<string, mixed>|null $job Job.
	 */
	private function visible( $job ): bool {
		if ( ! $job ) {
			return false;
		}
		return (int) $job['user_id'] === get_current_user_id() || Capabilities::can( Capabilities::MANAGE_SETTINGS, 'jobs:others' ) || current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Job or 404.
	 *
	 * @param int $id Id.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function job( int $id ) {
		$job = JobRepository::get( $id );
		if ( ! $this->visible( $job ) ) {
			return new \WP_Error( 'lumobulk_not_found', __( 'Job not found.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 404 ) );
		}
		return $job;
	}

	/**
	 * Create and plan a job.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function create( \WP_REST_Request $request ): \WP_REST_Response {
		$job = JobService::create(
			$this->arr( $request, 'filter' ),
			$this->arr( $request, 'ops' ),
			array(
				'title'   => (string) $request->get_param( 'title' ),
				'summary' => (string) $request->get_param( 'summary' ),
				'type'    => 'lifecycle' === $request->get_param( 'type' ) ? 'lifecycle' : 'bulk',
			)
		);
		return rest_ensure_response( JobService::public_job( $job ) );
	}

	/**
	 * List jobs.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function index( \WP_REST_Request $request ): \WP_REST_Response {
		$args = array(
			'status'       => array_filter( array_map( 'sanitize_key', explode( ',', (string) $request->get_param( 'status' ) ) ) ),
			'type'         => array_filter( array_map( 'sanitize_key', explode( ',', (string) $request->get_param( 'type' ) ) ) ),
			'exclude_type' => array( 'export' ),
			'per_page'     => (int) ( $request->get_param( 'per_page' ) ? $request->get_param( 'per_page' ) : 20 ),
			'page'         => (int) ( $request->get_param( 'page' ) ? $request->get_param( 'page' ) : 1 ),
		);
		if ( ! Capabilities::can( Capabilities::MANAGE_SETTINGS, 'jobs:others' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			$args['user_id'] = get_current_user_id();
		}
		$res          = JobRepository::query( $args );
		$res['items'] = array_map( array( JobService::class, 'public_job' ), $res['items'] );
		return rest_ensure_response( $res );
	}

	/**
	 * Jobs still running or queued (for the drawer after reload).
	 */
	public function active(): \WP_REST_Response {
		$items = array();
		foreach ( JobRepository::active_ids() as $id ) {
			$job = JobRepository::get( $id );
			if ( $this->visible( $job ) ) {
				$items[] = JobService::public_job( (array) $job );
			}
		}
		$paused = JobRepository::query(
			array(
				'status'   => array( 'paused' ),
				'per_page' => 5,
			)
		);
		foreach ( $paused['items'] as $job ) {
			if ( $this->visible( $job ) ) {
				$items[] = JobService::public_job( $job );
			}
		}
		return rest_ensure_response( $items );
	}

	/**
	 * One job.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function show( \WP_REST_Request $request ) {
		$job = $this->job( (int) $request['id'] );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		\LumoBulkEditorLite\Jobs\Runner::nudge( $job );
		$job           = JobRepository::get( (int) $job['id'] );
		$out           = JobService::public_job( (array) $job );
		$out['counts'] = ItemRepository::counts( (int) $job['id'] );
		return rest_ensure_response( $out );
	}

	/**
	 * Items by status.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function items( \WP_REST_Request $request ) {
		$job = $this->job( (int) $request['id'] );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		$map    = array(
			'failed'  => ItemRepository::FAILED,
			'skipped' => ItemRepository::SKIPPED,
			'done'    => ItemRepository::DONE,
			'pending' => ItemRepository::PENDING,
		);
		$status = $map[ (string) $request->get_param( 'status' ) ] ?? ItemRepository::FAILED;
		$rows   = ItemRepository::by_status( (int) $job['id'], $status, 100, max( 0, (int) $request->get_param( 'offset' ) ) );
		foreach ( $rows as &$r ) {
			$p         = wc_get_product( (int) $r['product_id'] );
			$r['name'] = $p ? ProductsController::title( $p ) : '#' . $r['product_id'];
		}
		return rest_ensure_response( $rows );
	}

	/**
	 * Changes of a job.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function changes( \WP_REST_Request $request ) {
		$job = $this->job( (int) $request['id'] );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		$rows  = ChangeRepository::for_job(
			(int) $job['id'],
			array(
				'limit'  => 100,
				'offset' => max( 0, (int) $request->get_param( 'offset' ) ),
			)
		);
		$names = array();
		foreach ( $rows as &$r ) {
			$pid = (int) $r['product_id'];
			if ( ! isset( $names[ $pid ] ) ) {
				$p             = wc_get_product( $pid );
				$names[ $pid ] = $p ? ProductsController::title( $p ) : '#' . $pid;
			}
			$r['name'] = $names[ $pid ];
		}
		return rest_ensure_response(
			array(
				'rows'  => $rows,
				'total' => ChangeRepository::count_for_job( (int) $job['id'] ),
			)
		);
	}

	/**
	 * Preview.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function preview( \WP_REST_Request $request ) {
		$job = $this->job( (int) $request['id'] );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		return rest_ensure_response( JobService::preview( (int) $job['id'] ) );
	}

	/**
	 * Dry run page.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function dry_run( \WP_REST_Request $request ) {
		$job = $this->job( (int) $request['id'] );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		return rest_ensure_response( JobService::dry_run( (int) $job['id'], (int) $request->get_param( 'after' ), (int) ( $request->get_param( 'limit' ) ? $request->get_param( 'limit' ) : 200 ) ) );
	}

	/**
	 * Start.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function start( \WP_REST_Request $request ) {
		$job = $this->job( (int) $request['id'] );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		$res = JobService::start( (int) $job['id'], (int) $request->get_param( 'confirm' ) );
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}

	/**
	 * Pause, resume, cancel, retry.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function control( \WP_REST_Request $request ) {
		$job = $this->job( (int) $request['id'] );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		$res = JobService::control( (int) $job['id'], (string) $request['action'] );
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}

	/**
	 * Undo a job (or one product / field of it).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function undo( \WP_REST_Request $request ) {
		$job = $this->job( (int) $request['id'] );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		$revert = Reverter::create(
			(int) $job['id'],
			array(
				'product_id' => (int) $request->get_param( 'product_id' ),
				'field_key'  => (string) $request->get_param( 'field_key' ),
				'force'      => (bool) $request->get_param( 'force' ),
			)
		);
		if ( is_wp_error( $revert ) ) {
			return $revert;
		}
		$res = JobService::start( (int) $revert['id'], 0, true );
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}

	/**
	 * Undo a single change row.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function undo_change( \WP_REST_Request $request ) {
		$change = ChangeRepository::get( (int) $request['id'] );
		if ( ! $change ) {
			return new \WP_Error( 'lumobulk_not_found', __( 'Change not found.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 404 ) );
		}
		$job = $this->job( (int) $change['job_id'] );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		$revert = Reverter::create(
			(int) $job['id'],
			array(
				'change_id'  => (int) $change['id'],
				'product_id' => (int) $change['product_id'],
				'force'      => (bool) $request->get_param( 'force' ),
			)
		);
		if ( is_wp_error( $revert ) ) {
			return $revert;
		}
		$res = JobService::start( (int) $revert['id'], 0, true );
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}

	/**
	 * Before/after CSV.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function export_changes( \WP_REST_Request $request ) {
		$job = $this->job( (int) $request['id'] );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		$file = Snapshot::changes_csv( (int) $job['id'] );
		return rest_ensure_response( array( 'url' => Downloads::link( $file, 'changes-' . (int) $job['id'] . '.csv' ) ) );
	}

	/**
	 * Item log CSV (failed and skipped with reasons).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function export_log( \WP_REST_Request $request ) {
		$job = $this->job( (int) $request['id'] );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		$file = Downloads::item_log( (int) $job['id'] );
		return rest_ensure_response( array( 'url' => Downloads::link( $file, 'job-' . (int) $job['id'] . '-log.csv' ) ) );
	}
}
