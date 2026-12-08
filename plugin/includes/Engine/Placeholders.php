<?php
/**
 * Template placeholders for text operations.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Engine;

defined( 'ABSPATH' ) || exit;

/**
 * Renders {title}, {sku}, {id}, {parent_title}, {parent_sku}, {attribute:pa_size}, {meta:key}, {n}.
 */
final class Placeholders {

	/**
	 * Render a template.
	 *
	 * @param string               $template Template.
	 * @param array<string, mixed> $vars     Flat variables (title, sku, attribute:pa_size, meta:key...).
	 */
	public static function render( string $template, array $vars ): string {
		return (string) preg_replace_callback(
			'/\{([a-z_]+(?::[a-z0-9_\-]+)?)\}/i',
			static function ( $m ) use ( $vars ) {
				$key = strtolower( $m[1] );
				if ( array_key_exists( $key, $vars ) && is_scalar( $vars[ $key ] ) ) {
					return (string) $vars[ $key ];
				}
				return '';
			},
			$template
		);
	}

	/**
	 * Sequence value.
	 *
	 * @param int                  $ordinal 1-based position in the job.
	 * @param array<string, mixed> $config  start, step, pad, prefix, suffix.
	 */
	public static function sequence( int $ordinal, array $config ): string {
		$start  = (int) ( $config['start'] ?? 1 );
		$step   = (int) ( $config['step'] ?? 1 );
		$pad    = max( 0, min( 12, (int) ( $config['pad'] ?? 0 ) ) );
		$number = $start + ( $ordinal - 1 ) * $step;
		$core   = $pad > 0 ? str_pad( (string) $number, $pad, '0', STR_PAD_LEFT ) : (string) $number;
		return (string) ( $config['prefix'] ?? '' ) . $core . (string) ( $config['suffix'] ?? '' );
	}
}
