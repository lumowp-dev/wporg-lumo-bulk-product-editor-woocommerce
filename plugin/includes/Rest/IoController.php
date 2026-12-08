<?php
/**
 * Export, import and downloads.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Rest;

use LumoBulkEditorLite\Core\Capabilities;
use LumoBulkEditorLite\Core\Features;
use LumoBulkEditorLite\IO\Downloads;
use LumoBulkEditorLite\IO\Exporter;
use LumoBulkEditorLite\IO\Importer;
use LumoBulkEditorLite\Jobs\JobService;
use LumoBulkEditorLite\Jobs\Runner;
use LumoBulkEditorLite\Storage\JobRepository;

defined( 'ABSPATH' ) || exit;

/**
 * /io routes.
 */
final class IoController extends Controller {

	/**
	 * Register routes.
	 */
	public function register(): void {
		$this->route( '/io/export', 'POST', array( $this, 'export' ), Capabilities::USE_EDITOR );
		$this->route( '/io/export/(?P<id>\d+)', 'GET', array( $this, 'export_status' ), Capabilities::USE_EDITOR, $this->id_arg() );
		$this->route(
			'/io/download/(?P<token>[A-Za-z0-9]{32})',
			'GET',
			array( $this, 'download' ),
			Capabilities::USE_EDITOR
		);
		if ( Features::enabled( 'import' ) ) {
			$this->route( '/io/import', 'POST', array( $this, 'upload' ), Capabilities::IMPORT );
			$this->route( '/io/import/(?P<id>\d+)/map', 'POST', array( $this, 'map' ), Capabilities::IMPORT, $this->id_arg() );
			$this->route( '/io/import/(?P<id>\d+)/dry-run', 'POST', array( $this, 'dry_run' ), Capabilities::IMPORT, $this->id_arg() );
			$this->route( '/io/import/(?P<id>\d+)/start', 'POST', array( $this, 'start' ), Capabilities::IMPORT, $this->id_arg() );
		}
	}

	/**
	 * Start an export.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function export( \WP_REST_Request $request ) {
		$job = Exporter::create( $this->arr( $request, 'filter' ), array_map( 'strval', $this->arr( $request, 'columns' ) ), (string) $request->get_param( 'format' ) );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		return rest_ensure_response( JobService::public_job( $job ) );
	}

	/**
	 * Export status and link.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function export_status( \WP_REST_Request $request ) {
		$job = JobRepository::get( (int) $request['id'] );
		if ( ! $job || 'export' !== $job['type'] || (int) $job['user_id'] !== get_current_user_id() ) {
			return new \WP_Error( 'lumobulk_not_found', __( 'Export not found.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 404 ) );
		}
		Runner::nudge( $job );
		$job        = JobRepository::get( (int) $job['id'] );
		$out        = JobService::public_job( $job );
		$out['url'] = Exporter::link( $job );
		unset( $out['options']['file'] );
		return rest_ensure_response( $out );
	}

	/**
	 * Stream a download.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_Error|void
	 */
	public function download( \WP_REST_Request $request ) {
		return Downloads::stream( (string) $request['token'] );
	}

	/**
	 * Upload an import file.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function upload( \WP_REST_Request $request ) {
		$files = $request->get_file_params();
		if ( empty( $files['file'] ) || ! is_array( $files['file'] ) ) {
			return new \WP_Error( 'lumobulk_upload', __( 'Please choose a file.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 400 ) );
		}
		$res = Importer::upload( $files['file'] );
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}

	/**
	 * Save mapping.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function map( \WP_REST_Request $request ) {
		$res = Importer::map( (int) $request['id'], $this->arr( $request, 'mapping' ), (string) $request->get_param( 'match' ) );
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}

	/**
	 * Dry run page.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function dry_run( \WP_REST_Request $request ) {
		$res = Importer::dry_run( (int) $request['id'], (int) $request->get_param( 'after' ) );
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}

	/**
	 * Start the import job.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function start( \WP_REST_Request $request ) {
		$res = Importer::start( (int) $request['id'] );
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}
}
