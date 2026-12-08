<?php
/**
 * Price and number operations.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Engine\Ops;

use LumoBulkEditorLite\Engine\Digits;
use LumoBulkEditorLite\Engine\EngineException;
use LumoBulkEditorLite\Engine\Money;
use LumoBulkEditorLite\Engine\Rounding;

defined( 'ABSPATH' ) || exit;

/**
 * Computes a new numeric value in integer units.
 */
final class NumberOps {

	public const CODES = array(
		'set',
		'clear',
		'increase_fixed',
		'decrease_fixed',
		'increase_percent',
		'decrease_percent',
		'multiply',
		'from_regular_minus_percent',
		'from_regular_minus_fixed',
		'from_sale_plus_percent',
		'from_sale_plus_fixed',
		'copy_from_field',
	);

	/**
	 * Apply one numeric op.
	 *
	 * @param array<string, mixed> $op       Operation.
	 * @param string               $current  Current value ('' when empty).
	 * @param array<string, mixed> $values   All current/new values (for cross-field ops).
	 * @param int                  $decimals Decimals (0 for integers).
	 * @return string|null New value as decimal string, '' to clear, null to skip (empty source).
	 * @throws EngineException On invalid input.
	 */
	public static function apply( array $op, string $current, array $values, int $decimals ): ?string {
		$code  = (string) $op['op'];
		$value = isset( $op['value'] ) ? Digits::normalize( (string) $op['value'] ) : '';

		if ( 'clear' === $code ) {
			return '';
		}

		$cur_units = '' === $current ? null : Money::to_units( $current, $decimals );
		$arg       = in_array( $code, array( 'copy_from_field', 'set' ), true ) ? 0.0 : self::number( $value );

		switch ( $code ) {
			case 'set':
				$units = self::required_units( $value, $decimals );
				break;
			case 'increase_fixed':
			case 'decrease_fixed':
				if ( null === $cur_units ) {
					return null;
				}
				$delta = self::required_units( $value, $decimals );
				$units = 'increase_fixed' === $code ? $cur_units + $delta : $cur_units - $delta;
				break;
			case 'increase_percent':
			case 'decrease_percent':
				if ( null === $cur_units ) {
					return null;
				}
				$units = Money::percent( $cur_units, 'increase_percent' === $code ? $arg : -$arg );
				break;
			case 'multiply':
				if ( null === $cur_units ) {
					return null;
				}
				$units = Money::multiply( $cur_units, $arg );
				break;
			case 'from_regular_minus_percent':
			case 'from_regular_minus_fixed':
			case 'from_sale_plus_percent':
			case 'from_sale_plus_fixed':
				$source_key = 0 === strpos( $code, 'from_regular' ) ? 'regular_price' : 'sale_price';
				$source     = (string) ( $values[ $source_key ] ?? '' );
				if ( '' === $source ) {
					return null;
				}
				$src_units = Money::to_units( $source, $decimals );
				if ( null === $src_units ) {
					return null;
				}
				if ( false !== strpos( $code, 'percent' ) ) {
					$units = Money::percent( $src_units, false !== strpos( $code, 'minus' ) ? -$arg : $arg );
				} else {
					$delta = self::required_units( $value, $decimals );
					$units = false !== strpos( $code, 'minus' ) ? $src_units - $delta : $src_units + $delta;
				}
				break;
			case 'copy_from_field':
				$source = (string) ( $values[ (string) ( $op['value'] ?? '' ) ] ?? '' );
				if ( '' === $source ) {
					return '';
				}
				$units = Money::to_units( $source, $decimals );
				if ( null === $units ) {
					return null;
				}
				break;
			default:
				throw new EngineException( 'unknown_op:' . $code ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Error code, not output; Messages maps it to translated text.
		}

		if ( null === $units ) {
			throw new EngineException( 'invalid_value' );
		}

		if ( ! empty( $op['rounding'] ) && is_array( $op['rounding'] ) ) {
			$units = Rounding::from_config( $units, $op['rounding'], $decimals );
		}

		return Money::from_units( $units, $decimals );
	}

	/**
	 * Parse a numeric argument.
	 *
	 * @param string $value Value.
	 * @throws EngineException When not numeric.
	 */
	private static function number( string $value ): float {
		if ( '' === $value ) {
			return 0.0;
		}
		$n = Digits::to_number( $value );
		if ( null === $n ) {
			throw new EngineException( 'invalid_value' );
		}
		return (float) $n;
	}

	/**
	 * Units of a required value.
	 *
	 * @param string $value    Value.
	 * @param int    $decimals Decimals.
	 * @throws EngineException When missing or invalid.
	 */
	private static function required_units( string $value, int $decimals ): int {
		$n = Digits::to_number( $value );
		if ( null === $n ) {
			throw new EngineException( 'invalid_value' );
		}
		$units = Money::to_units( $n, $decimals );
		if ( null === $units ) {
			throw new EngineException( 'invalid_value' );
		}
		return $units;
	}
}
