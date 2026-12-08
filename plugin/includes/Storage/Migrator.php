<?php
/**
 * Versioned data migrations.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Runs one-time migrations after dbDelta.
 */
final class Migrator {

	/**
	 * Run migrations newer than the stored version.
	 *
	 * @param string $from Previously stored DB version ('' on fresh install).
	 */
	public static function run( string $from ): void {
		// Hook: lumobulk/storage/migrate. Fires after schema upgrade with the previous DB version.
		do_action( 'lumobulk/storage/migrate', $from, LUMOBULK_LITE_DB_VERSION );
	}
}
