<?php
/**
 * One running write job at a time.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Jobs;

defined( 'ABSPATH' ) || exit;

/**
 * Atomic option-based lock with expiry.
 */
final class Lock {

	public const OPTION = 'lumobulk_lock_jobs';
	public const TTL    = 600;

	/**
	 * Acquire the lock for a job.
	 *
	 * @param int $job_id Job id.
	 * @return bool|int True when acquired, or the id of the job holding it.
	 */
	public static function acquire( int $job_id ) {
		$value = $job_id . '|' . ( time() + self::TTL );
		if ( add_option( self::OPTION, $value, '', false ) ) {
			return true;
		}
		$current = self::read();
		if ( $current['job'] === $job_id ) {
			update_option( self::OPTION, $value, false );
			return true;
		}
		if ( $current['expires'] < time() ) {
			delete_option( self::OPTION );
			return add_option( self::OPTION, $value, '', false ) ? true : $current['job'];
		}
		return $current['job'];
	}

	/**
	 * Refresh the expiry while a job runs.
	 *
	 * @param int $job_id Job id.
	 */
	public static function heartbeat( int $job_id ): void {
		$current = self::read();
		if ( $current['job'] === $job_id ) {
			update_option( self::OPTION, $job_id . '|' . ( time() + self::TTL ), false );
		}
	}

	/**
	 * Release if held by a job (or force).
	 *
	 * @param int  $job_id Job id.
	 * @param bool $force  Release regardless of holder.
	 */
	public static function release( int $job_id, bool $force = false ): void {
		$current = self::read();
		if ( $force || $current['job'] === $job_id ) {
			delete_option( self::OPTION );
		}
	}

	/**
	 * Current holder.
	 *
	 * @return array{job: int, expires: int}
	 */
	public static function read(): array {
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$raw   = (string) get_option( self::OPTION, '' );
		$parts = explode( '|', $raw );
		return array(
			'job'     => (int) ( $parts[0] ?? 0 ),
			'expires' => (int) ( $parts[1] ?? 0 ),
		);
	}
}
