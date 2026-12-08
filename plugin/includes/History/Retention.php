<?php
/**
 * History module: retention cleanup and revert completion.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\History;

use LumoBulkEditorLite\Core\Helper;
use LumoBulkEditorLite\Core\Settings;
use LumoBulkEditorLite\Storage\ChangeRepository;
use LumoBulkEditorLite\Storage\ImportRepository;
use LumoBulkEditorLite\Storage\JobRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Daily cleanup of old history, snapshots, exports and uploads.
 */
final class Retention {

	public const HOOK = 'lumobulk/history/cleanup';

	/**
	 * Module boot.
	 */
	public function boot(): void {
		add_action( self::HOOK, array( __CLASS__, 'cleanup' ) );
		add_action( 'lumobulk/jobs/finished', array( Reverter::class, 'on_finished' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ), 20 );
	}

	/**
	 * Schedule the daily cleanup once.
	 */
	public static function schedule(): void {
		if ( function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( self::HOOK ) && function_exists( 'as_schedule_recurring_action' ) ) {
			as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, self::HOOK, array(), 'lumobulk' );
		}
	}

	/**
	 * Remove expired data.
	 */
	public static function cleanup(): void {
		$days   = max( 7, (int) Settings::get( 'safety', 'history_retention_days' ) );
		$before = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		ChangeRepository::delete_before( $before );
		$ids = JobRepository::delete_finished_before( $before );
		ChangeRepository::delete_for_jobs( $ids );

		$dir   = Helper::private_dir();
		$limit = time() - DAY_IN_SECONDS;
		foreach ( (array) glob( $dir . '/*' ) as $file ) {
			$base = basename( (string) $file );
			if ( 'index.php' === $base || '.htaccess' === $base || ! is_file( (string) $file ) ) {
				continue;
			}
			$keep_until = 0 === strpos( $base, 'snapshot-' ) ? time() - $days * DAY_IN_SECONDS : $limit;
			if ( filemtime( (string) $file ) < $keep_until ) {
				wp_delete_file( (string) $file );
			}
		}
		foreach ( ImportRepository::older_than( gmdate( 'Y-m-d H:i:s', $limit ) ) as $row ) {
			ImportRepository::delete( (int) $row['id'] );
		}
	}
}
