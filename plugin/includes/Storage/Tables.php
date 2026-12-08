<?php
/**
 * Table name helper.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Builds prefixed table names from a fixed list.
 */
final class Tables {

	/**
	 * Full table name.
	 *
	 * @param string $name Short name.
	 */
	public static function name( string $name ): string {
		global $wpdb;
		$allowed = array( 'jobs', 'job_items', 'changes', 'presets', 'schedules', 'rates', 'import_files' );
		if ( ! in_array( $name, $allowed, true ) ) {
			return '';
		}
		return $wpdb->prefix . 'lumobulk_' . $name;
	}
}
