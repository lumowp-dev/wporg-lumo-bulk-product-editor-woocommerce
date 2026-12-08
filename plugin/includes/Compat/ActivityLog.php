<?php
/**
 * Lumo Activity Log entry per finished job.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Compat;

defined( 'ABSPATH' ) || exit;

/**
 * One event per job with totals and a link.
 */
final class ActivityLog {

	/**
	 * Record a finished job.
	 *
	 * @param array<string, mixed>|null $job Job.
	 */
	public static function record( $job ): void {
		if ( ! is_array( $job ) || in_array( $job['type'], array( 'export' ), true ) || ! class_exists( '\LumoActivityLog\Services\EventService' ) ) {
			return;
		}
		$message = sprintf(
			/* translators: 1: job title, 2: changed count, 3: skipped count, 4: failed count */
			__( 'Bulk change "%1$s": %2$d changed, %3$d skipped, %4$d failed.', 'lumo-bulk-product-editor-woocommerce' ),
			'' !== $job['title'] ? $job['title'] : '#' . $job['id'],
			(int) $job['succeeded'],
			(int) $job['skipped'],
			(int) $job['failed']
		);
		try {
			( new \LumoActivityLog\Services\EventService() )->log(
				array(
					'event_type'    => 'product',
					'event_action'  => 'bulk_edit',
					'event_code'    => 'product.bulk_edit',
					'event_message' => $message,
					'object_type'   => 'lumobulk_job',
					'object_id'     => (int) $job['id'],
					'object_name'   => (string) $job['title'],
					'user_id'       => (int) $job['user_id'],
					'context'       => array(
						'type'      => $job['type'],
						'status'    => $job['status'],
						'total'     => (int) $job['total'],
						'succeeded' => (int) $job['succeeded'],
						'skipped'   => (int) $job['skipped'],
						'failed'    => (int) $job['failed'],
						'link'      => admin_url( 'admin.php?page=' . LUMOBULK_LITE_SLUG . '&view=history&job=' . (int) $job['id'] ),
					),
				)
			);
		} catch ( \Throwable $e ) {
			\LumoBulkEditorLite\Core\Helper::log( 'ActivityLog', $e->getMessage() );
		}

		// Hook: lumobulk/compat/activity_logged. Fires after a job was sent to the activity log.
		do_action( 'lumobulk/compat/activity_logged', $job );
	}
}
