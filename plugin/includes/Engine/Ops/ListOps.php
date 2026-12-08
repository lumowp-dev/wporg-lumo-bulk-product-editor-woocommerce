<?php
/**
 * Term, id list, date and scalar-choice operations.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Engine\Ops;

use LumoBulkEditorLite\Engine\EngineException;

defined( 'ABSPATH' ) || exit;

/**
 * Lists (terms, related products, gallery), dates and set-only fields.
 */
final class ListOps {

	public const LIST_CODES = array( 'set', 'add', 'add_start', 'remove', 'replace', 'clear', 'create_and_add' );
	public const DATE_CODES = array( 'set', 'clear', 'shift_days' );

	/**
	 * Apply a list op. Items are ints (ids) or strings (new term names).
	 *
	 * @param array<string, mixed> $op      Operation.
	 * @param array<int, mixed>    $current Current list.
	 * @return array<int, mixed>
	 * @throws EngineException On unknown op.
	 */
	public static function apply_list( array $op, array $current ): array {
		$value = self::as_list( $op['value'] ?? array() );
		switch ( (string) $op['op'] ) {
			case 'set':
				return $value;
			case 'clear':
				return array();
			case 'add':
			case 'create_and_add':
				return self::unique( array_merge( $current, $value ) );
			case 'add_start':
				return self::unique( array_merge( $value, $current ) );
			case 'remove':
				return array_values(
					array_filter(
						$current,
						static function ( $item ) use ( $value ) {
							return ! in_array( $item, $value, false );
						}
					)
				);
			case 'replace':
				$from = self::as_list( $op['value'] ?? array() );
				$to   = self::as_list( $op['value2'] ?? array() );
				$hit  = false;
				$out  = array();
				foreach ( $current as $item ) {
					if ( in_array( $item, $from, false ) ) {
						$hit = true;
						continue;
					}
					$out[] = $item;
				}
				return $hit ? self::unique( array_merge( $out, $to ) ) : $current;
			default:
				throw new EngineException( 'unknown_op:' . (string) $op['op'] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Error code, not output; Messages maps it to translated text.
		}
	}

	/**
	 * Apply a date op. Dates are "Y-m-d" or "Y-m-d H:i" in site time.
	 *
	 * @param array<string, mixed> $op      Operation.
	 * @param string               $current Current date or ''.
	 * @return string|null New value, '' to clear, null to skip (shift on empty).
	 * @throws EngineException On invalid input.
	 */
	public static function apply_date( array $op, string $current ): ?string {
		switch ( (string) $op['op'] ) {
			case 'set':
				$value = trim( (string) ( $op['value'] ?? '' ) );
				if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $value ) ) {
					throw new EngineException( 'invalid_date' );
				}
				return $value;
			case 'clear':
				return '';
			case 'shift_days':
				if ( '' === $current ) {
					return null;
				}
				$days = (int) ( $op['value'] ?? 0 );
				$ts   = strtotime( $current . ' UTC' );
				if ( false === $ts ) {
					return null;
				}
				$has_time = strlen( $current ) > 10;
				return gmdate( $has_time ? 'Y-m-d H:i' : 'Y-m-d', $ts + $days * 86400 );
			default:
				throw new EngineException( 'unknown_op:' . (string) $op['op'] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Error code, not output; Messages maps it to translated text.
		}
	}

	/**
	 * Normalize to a list of ints/strings.
	 *
	 * @param mixed $value Value.
	 * @return array<int, mixed>
	 */
	public static function as_list( $value ): array {
		if ( ! is_array( $value ) ) {
			$value = '' === (string) $value ? array() : explode( ',', (string) $value );
		}
		$out = array();
		foreach ( $value as $item ) {
			if ( is_int( $item ) || ( is_string( $item ) && ctype_digit( trim( $item ) ) ) ) {
				$out[] = (int) $item;
			} elseif ( is_array( $item ) ) {
				$out[] = $item;
			} elseif ( '' !== trim( (string) $item ) ) {
				$out[] = trim( (string) $item );
			}
		}
		return $out;
	}

	/**
	 * Unique while keeping order.
	 *
	 * @param array<int, mixed> $list List.
	 * @return array<int, mixed>
	 */
	private static function unique( array $list ): array {
		$seen = array();
		$out  = array();
		foreach ( $list as $item ) {
			$key = is_array( $item ) ? md5( (string) wp_json_encode( $item ) ) : ( is_int( $item ) ? 'i' . $item : 's' . $item );
			if ( ! isset( $seen[ $key ] ) ) {
				$seen[ $key ] = true;
				$out[]        = $item;
			}
		}
		return $out;
	}
}
