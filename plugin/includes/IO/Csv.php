<?php
/**
 * CSV reading and writing.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\IO;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- Streaming files inside the private upload directory.

/**
 * UTF-8 CSV with delimiter detection and Persian Excel encodings.
 */
final class Csv {

	/**
	 * Read all rows.
	 *
	 * @param string $path  File path.
	 * @param int    $limit Max rows (0 = all).
	 * @return array<int, array<int, string>>
	 */
	public static function read( string $path, int $limit = 0 ): array {
		$fh = fopen( $path, 'rb' );
		if ( ! $fh ) {
			return array();
		}
		// Strip the BOM before parsing so a quoted first header stays quoted.
		if ( "\xEF\xBB\xBF" !== fread( $fh, 3 ) ) {
			rewind( $fh );
		}
		$start = ftell( $fh );
		$first = (string) fgets( $fh );
		fseek( $fh, $start );
		$delim = self::delimiter( $first );
		$rows  = array();
		$i     = 0;
		while ( false !== ( $row = fgetcsv( $fh, 0, $delim ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			if ( null === $row || array( null ) === $row ) {
				continue;
			}
			$row = array_map( array( __CLASS__, 'clean' ), $row );
			if ( 0 === $i && isset( $row[0] ) ) {
				$row[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $row[0] );
			}
			$rows[] = $row;
			++$i;
			if ( $limit > 0 && $i >= $limit ) {
				break;
			}
		}
		fclose( $fh );
		return $rows;
	}

	/**
	 * Detect the delimiter from the header line.
	 *
	 * @param string $line First line.
	 */
	public static function delimiter( string $line ): string {
		$best  = ',';
		$count = 0;
		foreach ( array( ',', ';', "\t", '|' ) as $d ) {
			// Count parsed fields, ignoring delimiters inside quoted headers.
			$n = count( str_getcsv( $line, $d ) ) - 1;
			if ( $n > $count ) {
				$count = $n;
				$best  = $d;
			}
		}
		return $best;
	}

	/**
	 * Convert to UTF-8 and unwrap protected cells.
	 *
	 * @param mixed $value Cell.
	 */
	private static function clean( $value ): string {
		$value = (string) $value;
		if ( '' !== $value && ! mb_check_encoding( $value, 'UTF-8' ) ) {
			$converted = mb_convert_encoding( $value, 'UTF-8', 'Windows-1256' );
			$value     = false === $converted ? $value : $converted;
		}
		return SafeCell::unwrap( trim( $value ) );
	}

	/**
	 * Open a file for writing rows.
	 *
	 * @param string $path File path.
	 * @param bool   $bom  Write a UTF-8 BOM (Excel friendly).
	 * @return resource|false
	 */
	public static function open( string $path, bool $bom = true ) {
		clearstatcache( true, $path );
		$fresh = ! file_exists( $path ) || 0 === filesize( $path );
		$fh    = fopen( $path, 'ab' );
		if ( $fh && $fresh && $bom ) {
			fwrite( $fh, "\xEF\xBB\xBF" );
		}
		return $fh;
	}

	/**
	 * Write one row.
	 *
	 * @param resource          $fh  Handle.
	 * @param array<int, mixed> $row Row.
	 */
	public static function put( $fh, array $row ): void {
		fputcsv( $fh, array_map( array( SafeCell::class, 'csv' ), $row ) );
	}
}
