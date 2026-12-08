<?php
/**
 * One-time download links for private files.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\IO;

use LumoBulkEditorLite\Core\Helper;
use LumoBulkEditorLite\Storage\ItemRepository;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- Streaming files inside the private upload directory.

/**
 * Tokens map to files for one user for 24 hours.
 */
final class Downloads {

	/**
	 * Create a download URL.
	 *
	 * @param string $path File path in the private dir.
	 * @param string $name Download name.
	 */
	public static function link( string $path, string $name ): string {
		if ( '' === $path || ! file_exists( $path ) ) {
			return '';
		}
		$token = Helper::token( 32 );
		set_transient(
			'lumobulk_dl_' . $token,
			array(
				'path' => $path,
				'name' => sanitize_file_name( $name ),
				'user' => get_current_user_id(),
			),
			DAY_IN_SECONDS
		);
		return add_query_arg( '_wpnonce', wp_create_nonce( 'wp_rest' ), rest_url( LUMOBULK_LITE_SLUG . '/v1/io/download/' . $token ) );
	}

	/**
	 * Stream a file for a token.
	 *
	 * @param string $token Token.
	 * @return \WP_Error|void
	 */
	public static function stream( string $token ) {
		if ( ! preg_match( '/^[A-Za-z0-9]{32}$/', $token ) ) {
			return new \WP_Error( 'lumobulk_bad_token', __( 'This download link is not valid.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 404 ) );
		}
		$data = get_transient( 'lumobulk_dl_' . $token );
		if ( ! is_array( $data ) || (int) $data['user'] !== get_current_user_id() ) {
			return new \WP_Error( 'lumobulk_bad_token', __( 'This download link has expired.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 404 ) );
		}
		$dir  = realpath( Helper::private_dir() );
		$path = realpath( (string) $data['path'] );
		if ( ! $path || ! $dir || 0 !== strpos( $path, $dir ) || ! is_file( $path ) ) {
			return new \WP_Error( 'lumobulk_bad_token', __( 'This file is no longer available.', 'lumo-bulk-product-editor-woocommerce' ), array( 'status' => 404 ) );
		}
		$ext  = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		$type = 'xlsx' === $ext ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : ( 'json' === $ext ? 'application/json' : 'text/csv; charset=utf-8' );
		nocache_headers();
		header( 'Content-Type: ' . $type );
		header( 'Content-Disposition: attachment; filename="' . $data['name'] . '"' );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path );
		exit;
	}

	/**
	 * CSV of failed and skipped items with reasons.
	 *
	 * @param int $job_id Job id.
	 */
	public static function item_log( int $job_id ): string {
		$file = Helper::private_dir() . '/log-' . $job_id . '-' . Helper::token( 10 ) . '.csv';
		$fh   = Csv::open( $file );
		if ( ! $fh ) {
			return '';
		}
		Csv::put( $fh, array( 'product_id', 'parent_id', 'result', 'reason', 'attempts' ) );
		foreach ( array( ItemRepository::FAILED => 'failed', ItemRepository::SKIPPED => 'skipped' ) as $status => $label ) {
			$offset = 0;
			do {
				$rows = ItemRepository::by_status( $job_id, $status, 1000, $offset );
				foreach ( $rows as $r ) {
					Csv::put( $fh, array( $r['product_id'], $r['parent_id'], $label, \LumoBulkEditorLite\Core\Messages::get( (string) $r['message'] ), $r['attempts'] ) );
				}
				$offset += 1000;
			} while ( count( $rows ) === 1000 );
		}
		fclose( $fh );
		return $file;
	}
}
