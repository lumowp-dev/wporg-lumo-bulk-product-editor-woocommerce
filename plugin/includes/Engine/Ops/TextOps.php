<?php
/**
 * Text operations.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Engine\Ops;

use LumoBulkEditorLite\Engine\EngineException;
use LumoBulkEditorLite\Engine\Placeholders;

defined( 'ABSPATH' ) || exit;

/**
 * Set, clear, prepend, append, replace, case, template.
 */
final class TextOps {

	public const CODES = array( 'set', 'clear', 'prepend', 'append', 'replace', 'case_upper', 'case_lower', 'case_title', 'case_first', 'template' );

	/**
	 * Apply one text op.
	 *
	 * @param array<string, mixed> $op      Operation.
	 * @param string               $current Current value.
	 * @param array<string, mixed> $vars    Placeholder variables.
	 * @param int                  $ordinal 1-based position of the product in the job.
	 * @throws EngineException On invalid input.
	 */
	public static function apply( array $op, string $current, array $vars, int $ordinal ): string {
		unset( $ordinal );
		$value = isset( $op['value'] ) ? (string) $op['value'] : '';
		switch ( (string) $op['op'] ) {
			case 'set':
				return Placeholders::render( $value, $vars );
			case 'clear':
				return '';
			case 'prepend':
				return Placeholders::render( $value, $vars ) . $current;
			case 'append':
				return $current . Placeholders::render( $value, $vars );
			case 'replace':
				if ( '' === $value ) {
					throw new EngineException( 'invalid_value' );
				}
				$with = (string) ( $op['value2'] ?? '' );
				return ! empty( $op['case_sensitive'] ) ? str_replace( $value, $with, $current ) : self::ireplace( $value, $with, $current );
			case 'case_upper':
				return mb_strtoupper( $current, 'UTF-8' );
			case 'case_lower':
				return mb_strtolower( $current, 'UTF-8' );
			case 'case_title':
				return mb_convert_case( $current, MB_CASE_TITLE, 'UTF-8' );
			case 'case_first':
				return mb_strtoupper( mb_substr( $current, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $current, 1, null, 'UTF-8' );
			case 'template':
				return Placeholders::render( $value, array_merge( $vars, array( 'current' => $current ) ) );
			default:
				throw new EngineException( 'unknown_op:' . (string) $op['op'] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Error code, not output; Messages maps it to translated text.
		}
	}

	/**
	 * Case-insensitive multibyte replace.
	 *
	 * @param string $search  Search.
	 * @param string $with    Replacement.
	 * @param string $subject Subject.
	 */
	private static function ireplace( string $search, string $with, string $subject ): string {
		$out = preg_replace( '~' . preg_quote( $search, '~' ) . '~iu', str_replace( array( '\\', '$' ), array( '\\\\', '\$' ), $with ), $subject );
		return null === $out ? $subject : $out;
	}
}
