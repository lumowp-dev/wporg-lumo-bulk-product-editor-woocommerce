<?php
/**
 * Update product fields from CSV files.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\IO;

use LumoBulkEditorLite\Columns\Registry;
use LumoBulkEditorLite\Core\Helper;
use LumoBulkEditorLite\Engine\Digits;
use LumoBulkEditorLite\Jobs\JobService;
use LumoBulkEditorLite\Jobs\Processor;
use LumoBulkEditorLite\Storage\ImportRepository;
use LumoBulkEditorLite\Storage\ItemRepository;
use LumoBulkEditorLite\Storage\JobRepository;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- Streaming files inside the private upload directory.

/**
 * Upload -> map -> dry run -> job. Only mapped editable fields change; rows match by SKU or ID.
 */
final class Importer {

	public const MAX_BYTES = 20 * 1024 * 1024;

	/**
	 * Store an uploaded file.
	 *
	 * @param array<string, mixed> $file $_FILES entry.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function upload( array $file ) {
		if ( empty( $file['tmp_name'] ) || ! is_uploaded_file( (string) $file['tmp_name'] ) || ! empty( $file['error'] ) ) {
			return new \WP_Error( 'lumobulk_upload', __( 'The file could not be uploaded.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 400 ) );
		}
		if ( (int) $file['size'] > self::MAX_BYTES ) {
			return new \WP_Error( 'lumobulk_upload_size', __( 'The file is larger than 20 MB. Please split it.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 400 ) );
		}
		$name = sanitize_file_name( (string) $file['name'] );
		$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( 'csv' !== $ext ) {
			return new \WP_Error( 'lumobulk_upload_type', __( 'Please upload a CSV file.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 400 ) );
		}
		$check = wp_check_filetype_and_ext( (string) $file['tmp_name'], $name, array( 'csv' => 'text/csv' ) );
		$mime  = function_exists( 'mime_content_type' ) ? (string) mime_content_type( (string) $file['tmp_name'] ) : '';
		$ok    = 0 === strpos( $mime, 'text/' ) || 'application/csv' === $mime || '' === $mime;
		if ( ! $ok || ( empty( $check['ext'] ) && '' !== $mime && 0 !== strpos( $mime, 'text/' ) ) ) {
			return new \WP_Error( 'lumobulk_upload_type', __( 'The file content does not match its type.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 400 ) );
		}
		$head = (string) file_get_contents( (string) $file['tmp_name'], false, null, 0, 512 );
		if ( false !== stripos( $head, '<?php' ) ) {
			return new \WP_Error( 'lumobulk_upload_type', __( 'The file content does not match its type.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 400 ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$private = Helper::private_dir();
		$to_dir  = static function ( $dirs ) use ( $private ) {
			$dirs['path']   = $private;
			$dirs['url']    = '';
			$dirs['subdir'] = '';
			return $dirs;
		};
		$file['name'] = 'import-' . Helper::token( 20 ) . '.' . $ext;
		add_filter( 'upload_dir', $to_dir );
		$saved = wp_handle_upload(
			$file,
			array(
				'test_form' => false,
				'mimes'     => array(
					'csv' => 'text/csv',
				),
			)
		);
		remove_filter( 'upload_dir', $to_dir );
		if ( empty( $saved['file'] ) || ! empty( $saved['error'] ) ) {
			return new \WP_Error( 'lumobulk_upload', __( 'The file could not be saved.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 400 ) );
		}
		$dest = (string) $saved['file'];
		try {
			$rows = self::rows( $dest, 6 );
		} catch ( \RuntimeException $e ) {
			wp_delete_file( $dest );
			return new \WP_Error( 'lumobulk_upload_type', __( 'This file could not be read as a spreadsheet.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 400 ) );
		}
		if ( ! $rows ) {
			wp_delete_file( $dest );
			return new \WP_Error( 'lumobulk_upload_empty', __( 'The file is empty.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 400 ) );
		}
		$id      = ImportRepository::insert(
			array(
				'path'          => $dest,
				'original_name' => $name,
			)
		);
		$headers = $rows[0];
		return array(
			'id'      => $id,
			'headers' => $headers,
			'sample'  => array_slice( $rows, 1, 5 ),
			'mapping' => self::suggest( $headers ),
		);
	}

	/**
	 * Read rows of a stored CSV file.
	 *
	 * @param string $path  Path.
	 * @param int    $limit Limit.
	 * @return array<int, array<int, string>>
	 * @throws \RuntimeException When the file is not CSV.
	 */
	public static function rows( string $path, int $limit = 0 ): array {
		if ( 'csv' !== strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) ) {
			throw new \RuntimeException( 'not_csv' );
		}
		return Csv::read( $path, $limit );
	}

	/**
	 * Whether a column supports CSV updates.
	 *
	 * @param string $key Column key.
	 */
	public static function importable( string $key ): bool {
		$col = Registry::get( $key );
		return $col && empty( $col['read_only'] ) && in_array( 'set', (array) $col['ops'], true );
	}

	/**
	 * Guess field keys from headers ("Label [key]", key, or label).
	 *
	 * @param string[] $headers Headers.
	 * @return array<int, string>
	 */
	public static function suggest( array $headers ): array {
		$cols = array_filter( Registry::all(), static function ( array $col ): bool {
			return self::importable( (string) $col['key'] );
		} );
		$out  = array();
		foreach ( $headers as $i => $h ) {
			$h = trim( (string) $h );
			if ( preg_match( '/\[([a-z0-9_:\-]+)\]\s*$/i', $h, $m ) && isset( $cols[ $m[1] ] ) ) {
				$out[ $i ] = $m[1];
				continue;
			}
			$norm = strtolower( str_replace( array( ' ', '-' ), '_', $h ) );
			if ( isset( $cols[ $norm ] ) ) {
				$out[ $i ] = $norm;
				continue;
			}
			foreach ( $cols as $key => $col ) {
				if ( 0 === strcasecmp( (string) $col['label'], $h ) ) {
					$out[ $i ] = $key;
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * Save a mapping and build the row cache.
	 *
	 * @param int                $id      Import id.
	 * @param array<int, string> $mapping Column index => field key.
	 * @param string             $match   sku|id.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function map( int $id, array $mapping, string $match ) {
		$imp = ImportRepository::get( $id );
		if ( ! $imp || (int) $imp['user_id'] !== get_current_user_id() ) {
			return new \WP_Error( 'lumobulk_not_found', __( 'Import not found.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 404 ) );
		}
		$match = 'id' === $match ? 'id' : 'sku';
		$clean = array();
		foreach ( $mapping as $idx => $key ) {
			$key = (string) $key;
			if ( '' === $key ) {
				continue;
			}
			if ( ! self::importable( $key ) ) {
				return new \WP_Error( 'lumobulk_import_field', __( 'This column does not support CSV updates.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 400 ) );
			}
			$col = Registry::get( $key );
			if ( $col && empty( $col['read_only'] ) && \LumoBulkEditorLite\Core\Capabilities::can_write_field( $key ) ) {
				$clean[ (int) $idx ] = $key;
			}
		}
		try {
			$rows = self::rows( (string) $imp['path'] );
		} catch ( \RuntimeException $e ) {
			return new \WP_Error( 'lumobulk_upload_type', __( 'This file could not be read as a spreadsheet.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 400 ) );
		}
		$headers = array_shift( $rows );
		$key_col = null;
		foreach ( (array) $headers as $i => $h ) {
			$s = strtolower( trim( (string) $h ) );
			if ( ( 'id' === $match && ( 'id' === $s || false !== strpos( $s, '[id]' ) ) ) || ( 'sku' === $match && ( 'sku' === $s || false !== strpos( $s, '[sku]' ) ) ) ) {
				$key_col = (int) $i;
				break;
			}
		}
		if ( null === $key_col ) {
			return new \WP_Error( 'lumobulk_no_key', 'id' === $match ? __( 'The file needs an ID column to match products.', 'lumo-bulk-product-editor-woocommerce' ) : __( 'The file needs a SKU column to match products.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 400 ) );
		}
		unset( $clean[ $key_col ] );
		if ( ! $clean ) {
			return new \WP_Error( 'lumobulk_no_map', __( 'Choose at least one column to update.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 400 ) );
		}
		$cache = (string) $imp['path'] . '.jsonl';
		$fh    = fopen( $cache, 'wb' );
		$n     = 0;
		foreach ( $rows as $row ) {
			++$n;
			fwrite( $fh, (string) wp_json_encode( array( 'k' => Digits::normalize( trim( (string) ( $row[ $key_col ] ?? '' ) ) ), 'c' => $row ), JSON_UNESCAPED_UNICODE ) . "\n" );
		}
		fclose( $fh );
		ImportRepository::update(
			$id,
			array(
				'mapping'    => array(
					'map'   => $clean,
					'match' => $match,
				),
				'rows_count' => $n,
				'status'     => 'mapped',
			)
		);
		return array(
			'rows'    => $n,
			'mapping' => $clean,
		);
	}

	/**
	 * Resolve a product id from a key cell.
	 *
	 * @param string $key   Cell.
	 * @param string $match sku|id.
	 */
	private static function resolve( string $key, string $match ): int {
		if ( '' === $key ) {
			return 0;
		}
		if ( 'id' === $match ) {
			return ctype_digit( $key ) && wc_get_product( (int) $key ) ? (int) $key : 0;
		}
		return (int) wc_get_product_id_by_sku( $key );
	}

	/**
	 * Build ops for one cached row.
	 *
	 * @param array<string, mixed> $line    Cached row.
	 * @param array<int, string>   $map     Mapping.
	 * @param array<int, string>   $invalid Collects invalid field keys.
	 * @return array<int, array<string, mixed>>
	 */
	private static function ops_for_row( array $line, array $map, array &$invalid ): array {
		$ops = array();
		foreach ( $map as $idx => $key ) {
			if ( ! self::importable( (string) $key ) ) {
				continue;
			}
			$col  = Registry::get( $key );
			$cell = (string) ( $line['c'][ $idx ] ?? '' );
			$res  = Format::from_cell( (array) $col, $cell );
			if ( ! $res['ok'] ) {
				$invalid[] = $key;
				continue;
			}
			$ops[] = array(
				'field' => $key,
				'op'    => $res['op'],
				'value' => $res['value'],
			);
		}
		return $ops;
	}

	/**
	 * Read cached rows after a line number.
	 *
	 * @param string $cache Cache path.
	 * @param int    $after Last line read.
	 * @param int    $limit Limit.
	 * @return array<int, array<string, mixed>> line => row
	 */
	private static function lines( string $cache, int $after, int $limit ): array {
		$out = array();
		$f   = new \SplFileObject( $cache, 'rb' );
		$f->seek( $after );
		$n = $after;
		while ( ! $f->eof() && count( $out ) < $limit ) {
			$raw = trim( (string) $f->current() );
			++$n;
			$f->next();
			if ( '' === $raw ) {
				continue;
			}
			$row = json_decode( $raw, true );
			if ( is_array( $row ) ) {
				$out[ $n ] = $row;
			}
		}
		return $out;
	}

	/**
	 * Dry run one page.
	 *
	 * @param int $id    Import id.
	 * @param int $after Last line.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function dry_run( int $id, int $after ) {
		$imp = ImportRepository::get( $id );
		if ( ! $imp || (int) $imp['user_id'] !== get_current_user_id() || empty( $imp['mapping']['map'] ) ) {
			return new \WP_Error( 'lumobulk_not_found', __( 'Import not found.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 404 ) );
		}
		$map   = array_map( 'strval', (array) $imp['mapping']['map'] );
		$match = (string) $imp['mapping']['match'];
		$stats = array(
			'updatable' => 0,
			'unchanged' => 0,
			'not_found' => array(),
			'invalid'   => array(),
			'duplicate' => array(),
			'skipped'   => array(),
		);
		$seen  = get_transient( 'lumobulk_imp_seen_' . $id );
		$seen  = is_array( $seen ) && $after > 0 ? $seen : array();
		$lines = self::lines( (string) $imp['path'] . '.jsonl', $after, 200 );
		$job   = array(
			'id'      => 0,
			'ops'     => array(),
			'options' => array(),
		);
		foreach ( $lines as $n => $line ) {
			$after = $n;
			$pid   = self::resolve( (string) $line['k'], $match );
			$row_n = $n + 1;
			if ( ! $pid ) {
				$stats['not_found'][] = $row_n;
				continue;
			}
			if ( isset( $seen[ $pid ] ) ) {
				$stats['duplicate'][] = $row_n;
				continue;
			}
			$seen[ $pid ] = $row_n;
			$invalid      = array();
			$ops          = self::ops_for_row( $line, $map, $invalid );
			if ( $invalid ) {
				$stats['invalid'][] = array(
					'row'    => $row_n,
					'fields' => $invalid,
				);
			}
			if ( ! $ops ) {
				continue;
			}
			$job['ops'] = array( 'ops' => $ops );
			$eval       = ( new Processor( $job ) )->evaluate(
				array(
					'product_id' => $pid,
					'parent_id'  => 0,
					'seq'        => $n,
				)
			);
			if ( $eval['changes'] ) {
				++$stats['updatable'];
			} elseif ( 'unchanged' === $eval['skip'] ) {
				++$stats['unchanged'];
			} else {
				$stats['skipped'][] = array(
					'row'    => $row_n,
					'reason' => (string) ( $eval['skip'] ?? $eval['error'] ),
				);
			}
		}
		set_transient( 'lumobulk_imp_seen_' . $id, $seen, HOUR_IN_SECONDS );
		return array(
			'stats' => $stats,
			'next'  => $after,
			'done'  => count( $lines ) < 200,
			'total' => (int) $imp['rows_count'],
		);
	}

	/**
	 * Create and start the import job.
	 *
	 * @param int $id Import id.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function start( int $id ) {
		$imp = ImportRepository::get( $id );
		if ( ! $imp || (int) $imp['user_id'] !== get_current_user_id() || empty( $imp['mapping']['map'] ) ) {
			return new \WP_Error( 'lumobulk_not_found', __( 'Import not found.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 404 ) );
		}
		$job_id = JobRepository::insert(
			array(
				'type'    => 'import',
				'status'  => 'draft',
				/* translators: %s: file name */
				'title'   => sprintf( __( 'Import from %s', 'lumo-bulk-product-editor-woocommerce' ), (string) $imp['original_name'] ),
				'filter'  => array(),
				'ops'     => array(),
				'options' => array(
					'import_id' => $id,
					'cache'     => (string) $imp['path'] . '.jsonl',
					'map'       => $imp['mapping']['map'],
				),
			)
		);
		$match = (string) $imp['mapping']['match'];
		$items = array();
		$seen  = array();
		$after = 0;
		do {
			$lines = self::lines( (string) $imp['path'] . '.jsonl', $after, 1000 );
			foreach ( $lines as $n => $line ) {
				$after = $n;
				$pid   = self::resolve( (string) $line['k'], $match );
				if ( $pid && ! isset( $seen[ $pid ] ) ) {
					$seen[ $pid ] = $n;
					$items[]      = array( $pid, $n );
				}
			}
		} while ( count( $lines ) === 1000 );

		// Items use the file line number as their sequence so the handler can read the row back.
		global $wpdb;
		$table = \LumoBulkEditorLite\Storage\Tables::name( 'job_items' );
		foreach ( array_chunk( $items, 500 ) as $chunk ) {
			$values = array();
			foreach ( $chunk as $it ) {
				$p        = wc_get_product( $it[0] );
				$values[] = $wpdb->prepare( '(%d,%d,%d,-1,%d,0,0,%s)', $job_id, $it[0], $p ? $p->get_parent_id() : 0, $it[1], '' );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Each row in $values is built with $wpdb->prepare() above.
			$wpdb->query( "INSERT IGNORE INTO {$table} (job_id, product_id, parent_id, rule_idx, seq, status, attempts, message) VALUES " . implode( ',', $values ) );
		}
		JobRepository::update( $job_id, array( 'total' => count( $items ) ) );
		ImportRepository::update( $id, array( 'status' => 'queued' ) );
		return JobService::start( $job_id, 0, true );
	}

	/**
	 * Runner handler.
	 *
	 * @param array<string, mixed> $job  Job.
	 * @param array<string, mixed> $item Item.
	 * @param Processor            $proc Processor.
	 * @return array{status: int, message: string, parent: int}
	 */
	public static function handle( array $job, array $item, Processor $proc ): array {
		$line = self::lines( (string) $job['options']['cache'], (int) $item['seq'] - 1, 1 );
		$line = reset( $line );
		if ( ! $line ) {
			return array(
				'status'  => ItemRepository::FAILED,
				'message' => 'row_missing',
				'parent'  => (int) $item['parent_id'],
			);
		}
		$invalid = array();
		$ops     = self::ops_for_row( $line, array_map( 'strval', (array) $job['options']['map'] ), $invalid );
		if ( ! $ops ) {
			return array(
				'status'  => ItemRepository::SKIPPED,
				'message' => 'invalid_value',
				'parent'  => (int) $item['parent_id'],
			);
		}
		$tmp        = $job;
		$tmp['ops'] = array( 'ops' => $ops );
		$eval       = ( new Processor( $tmp ) )->evaluate( $item );
		if ( $eval['error'] ) {
			return array(
				'status'  => ItemRepository::FAILED,
				'message' => (string) $eval['error'],
				'parent'  => (int) $item['parent_id'],
			);
		}
		if ( ! $eval['changes'] ) {
			return array(
				'status'  => ItemRepository::SKIPPED,
				'message' => (string) ( $eval['skip'] ?? 'unchanged' ),
				'parent'  => (int) $item['parent_id'],
			);
		}
		$proc->write( $eval['product'], $eval['changes'], 'import' );
		return array(
			'status'  => ItemRepository::DONE,
			'message' => $invalid ? 'invalid_value' : '',
			'parent'  => (int) $item['parent_id'],
		);
	}
}
