<?php
/**
 * Spreadsheet formula-injection protection.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\IO;

defined( 'ABSPATH' ) || exit;

/**
 * Cells starting with = + - @ tab or CR are prefixed so spreadsheet apps show them as text.
 */
final class SafeCell {

	/**
	 * Make a value safe for CSV/XLSX.
	 *
	 * @param mixed $value Value.
	 */
	public static function csv( $value ): string {
		if ( is_array( $value ) ) {
			$value = wp_json_encode( $value, JSON_UNESCAPED_UNICODE );
		}
		$value = (string) $value;
		if ( '' === $value ) {
			return '';
		}
		if ( is_numeric( $value ) && '-' === $value[0] ) {
			return $value;
		}
		if ( in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $value;
		}
		return $value;
	}

	/**
	 * Undo the prefix on import.
	 *
	 * @param string $value Cell text.
	 */
	public static function unwrap( string $value ): string {
		if ( strlen( $value ) > 1 && "'" === $value[0] && in_array( $value[1], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return substr( $value, 1 );
		}
		return $value;
	}
}
