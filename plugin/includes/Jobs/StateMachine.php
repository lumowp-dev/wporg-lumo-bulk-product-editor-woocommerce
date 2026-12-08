<?php
/**
 * Allowed job status transitions.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Jobs;

defined( 'ABSPATH' ) || exit;

/**
 * draft -> previewed -> queued -> running -> done | done_with_errors | failed | cancelled, with pause/resume.
 */
final class StateMachine {

	public const STATUSES = array( 'draft', 'previewed', 'queued', 'running', 'paused', 'done', 'done_with_errors', 'failed', 'cancelled', 'reverted' );

	/**
	 * Transition map.
	 *
	 * @return array<string, string[]>
	 */
	public static function map(): array {
		return array(
			'draft'            => array( 'previewed', 'queued', 'cancelled' ),
			'previewed'        => array( 'previewed', 'queued', 'cancelled', 'draft' ),
			'queued'           => array( 'running', 'paused', 'cancelled', 'failed' ),
			'running'          => array( 'running', 'paused', 'done', 'done_with_errors', 'failed', 'cancelled' ),
			'paused'           => array( 'running', 'queued', 'cancelled' ),
			'done'             => array( 'reverted' ),
			'done_with_errors' => array( 'running', 'queued', 'reverted' ),
			'failed'           => array( 'queued', 'running' ),
			'cancelled'        => array( 'reverted' ),
			'reverted'         => array(),
		);
	}

	/**
	 * Whether a transition is allowed.
	 *
	 * @param string $from From.
	 * @param string $to   To.
	 */
	public static function can( string $from, string $to ): bool {
		$map = self::map();
		return isset( $map[ $from ] ) && in_array( $to, $map[ $from ], true );
	}

	/**
	 * Whether a status is terminal (no more processing).
	 *
	 * @param string $status Status.
	 */
	public static function is_final( string $status ): bool {
		return in_array( $status, array( 'done', 'done_with_errors', 'failed', 'cancelled', 'reverted' ), true );
	}
}
