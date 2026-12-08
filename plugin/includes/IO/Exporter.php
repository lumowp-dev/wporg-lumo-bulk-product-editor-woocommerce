<?php
/**
 * Export the filtered selection to CSV as a background job.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\IO;

use LumoBulkEditorLite\Columns\Access;
use LumoBulkEditorLite\Columns\Registry;
use LumoBulkEditorLite\Core\Helper;
use LumoBulkEditorLite\Jobs\JobService;
use LumoBulkEditorLite\Query\Builder;
use LumoBulkEditorLite\Rest\ProductsController;
use LumoBulkEditorLite\Storage\ItemRepository;
use LumoBulkEditorLite\Storage\JobRepository;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- Streaming files inside the private upload directory.

/**
 * Job type "export": one row per item.
 */
final class Exporter {

	/**
	 * Open handles per job during a request.
	 *
	 * @var array<int, resource>
	 */
	private static $handles = array();

	/**
	 * Create an export job.
	 *
	 * @param array<string, mixed> $filter  Filter.
	 * @param string[]             $columns Column keys.
	 * @param string               $format  Kept for API compatibility; files are always CSV.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function create( array $filter, array $columns, string $format ) {
		unset( $format );
		$builder = new Builder( $filter );
		$valid   = array();
		foreach ( $columns as $key ) {
			if ( Registry::get( (string) $key ) && ! in_array( $key, array( 'id', 'sku', 'type' ), true ) ) {
				$valid[] = (string) $key;
			}
		}
		$columns = array_merge( array( 'id', 'sku', 'type' ), $valid );
		$id      = JobRepository::insert(
			array(
				'type'    => 'export',
				'status'  => 'draft',
				'title'   => __( 'Export', 'lumo-bulk-product-editor-woocommerce' ),
				'filter'  => $builder->filter(),
				'ops'     => array(),
				'options' => array(
					'columns' => $columns,
					'format'  => 'csv',
					'file'    => Helper::private_dir() . '/export-' . Helper::token( 16 ) . '.csv',
				),
			)
		);
		JobService::plan( $id, $builder );
		$job  = (array) JobRepository::get( $id );
		$file = (string) $job['options']['file'];
		$fh   = Csv::open( $file );
		if ( $fh ) {
			$labels = array( __( 'Product', 'lumo-bulk-product-editor-woocommerce' ) );
			foreach ( $columns as $key ) {
				$col      = Registry::get( $key );
				$labels[] = $col ? $col['label'] . ' [' . $key . ']' : $key;
			}
			Csv::put( $fh, $labels );
			fclose( $fh );
		}
		$started = JobService::start( $id, 0, true );
		if ( is_wp_error( $started ) ) {
			JobRepository::update( $id, array( 'status' => 'failed', 'finished_at' => Helper::now() ) );
			return $started;
		}
		return (array) JobRepository::get( $id );
	}

	/**
	 * Runner handler: append one row.
	 *
	 * @param array<string, mixed> $job  Job.
	 * @param array<string, mixed> $item Item.
	 * @return array{status: int, message: string, parent: int}
	 */
	public static function handle( array $job, array $item ): array {
		$p = wc_get_product( (int) $item['product_id'] );
		if ( ! $p ) {
			return array(
				'status'  => ItemRepository::SKIPPED,
				'message' => 'not_found',
				'parent'  => 0,
			);
		}
		$id = (int) $job['id'];
		if ( ! isset( self::$handles[ $id ] ) ) {
			$fh = Csv::open( (string) $job['options']['file'] );
			if ( ! $fh ) {
				return array(
					'status'  => ItemRepository::FAILED,
					'message' => 'write_failed',
					'parent'  => 0,
				);
			}
			self::$handles[ $id ] = $fh;
			add_action( 'shutdown', array( __CLASS__, 'close_all' ) );
		}
		$keys   = (array) $job['options']['columns'];
		$values = Access::read( $p, $keys );
		$row    = array( ProductsController::title( $p ) );
		foreach ( $keys as $key ) {
			$col   = Registry::get( $key );
			$row[] = $col ? Format::to_cell( $col, $values[ $key ] ?? '' ) : '';
		}
		Csv::put( self::$handles[ $id ], $row );
		return array(
			'status'  => ItemRepository::DONE,
			'message' => '',
			'parent'  => 0,
		);
	}

	/**
	 * Close open handles.
	 */
	public static function close_all(): void {
		foreach ( self::$handles as $fh ) {
			if ( is_resource( $fh ) ) {
				fclose( $fh );
			}
		}
		self::$handles = array();
	}

	/**
	 * After the export job finishes: mark the file ready for download.
	 *
	 * @param array<string, mixed>|null $job Job.
	 */
	public static function on_finished( $job ): void {
		if ( ! is_array( $job ) || 'export' !== $job['type'] ) {
			return;
		}
		self::close_all();
		$opts          = (array) $job['options'];
		$opts['ready'] = true;
		JobRepository::update( (int) $job['id'], array( 'options' => $opts ) );
	}

	/**
	 * Download link for a finished export.
	 *
	 * @param array<string, mixed> $job Job.
	 */
	public static function link( array $job ): string {
		$opts = (array) $job['options'];
		if ( empty( $opts['ready'] ) ) {
			return '';
		}
		$ext = strtolower( pathinfo( (string) $opts['file'], PATHINFO_EXTENSION ) );
		return Downloads::link( (string) $opts['file'], 'products-' . gmdate( 'Y-m-d' ) . '.' . ( '' !== $ext ? $ext : 'csv' ) );
	}
}
