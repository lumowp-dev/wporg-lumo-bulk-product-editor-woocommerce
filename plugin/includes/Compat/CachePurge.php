<?php
/**
 * Page cache purge after jobs.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Compat;

defined( 'ABSPATH' ) || exit;

/**
 * Calls the public purge API of common cache plugins.
 */
final class CachePurge {

	/**
	 * Purge after a finished write job.
	 *
	 * @param array<string, mixed>|null $job Job.
	 */
	public static function purge( $job ): void {
		if ( ! is_array( $job ) || in_array( $job['type'], array( 'export' ), true ) || (int) $job['succeeded'] < 1 ) {
			return;
		}
		$done = array();
		if ( has_action( 'litespeed_purge_all' ) || defined( 'LSCWP_V' ) ) {
			do_action( 'litespeed_purge_all' );
			$done[] = 'litespeed';
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
			$done[] = 'wp-rocket';
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
			$done[] = 'w3tc';
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
			$done[] = 'wp-super-cache';
		}

		// Hook: lumobulk/compat/cache_purged. Fires after page caches were purged for a job.
		do_action( 'lumobulk/compat/cache_purged', $done, $job );
	}
}
