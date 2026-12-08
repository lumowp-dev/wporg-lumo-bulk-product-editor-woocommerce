<?php
/**
 * Integer minor-unit money math.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Engine;

defined( 'ABSPATH' ) || exit;

/**
 * Prices are converted to integer minor units so percent changes never drift.
 */
final class Money {

	/**
	 * Decimal string or number to integer units.
	 *
	 * @param string|int|float $value    Value.
	 * @param int              $decimals Price decimals.
	 * @return int|null Null when not numeric.
	 */
	public static function to_units( $value, int $decimals ): ?int {
		if ( is_int( $value ) ) {
			return $value * ( 10 ** $decimals );
		}
		if ( is_float( $value ) ) {
			$value = number_format( $value, max( $decimals, 6 ), '.', '' );
		}
		$value = Digits::normalize( trim( (string) $value ) );
		if ( '' === $value || ! preg_match( '/^-?\d*(\.\d*)?$/', $value ) || '-' === $value || '.' === $value ) {
			return null;
		}
		$negative = 0 === strpos( $value, '-' );
		$value    = ltrim( $value, '-' );
		$parts    = explode( '.', $value, 2 );
		$int      = '' === $parts[0] ? '0' : $parts[0];
		$frac     = $parts[1] ?? '';
		$frac     = str_pad( $frac, $decimals + 1, '0' );
		$keep     = substr( $frac, 0, $decimals );
		$next     = (int) substr( $frac, $decimals, 1 );
		$units    = (int) ( $int . $keep );
		if ( $next >= 5 ) {
			++$units;
		}
		return $negative ? -$units : $units;
	}

	/**
	 * Integer units to a decimal string.
	 *
	 * @param int $units    Units.
	 * @param int $decimals Decimals.
	 */
	public static function from_units( int $units, int $decimals ): string {
		if ( $decimals <= 0 ) {
			return (string) $units;
		}
		$negative = $units < 0;
		$abs      = (string) abs( $units );
		$abs      = str_pad( $abs, $decimals + 1, '0', STR_PAD_LEFT );
		$out      = substr( $abs, 0, -$decimals ) . '.' . substr( $abs, -$decimals );
		return ( $negative ? '-' : '' ) . $out;
	}

	/**
	 * Apply a percent change, rounded half up.
	 *
	 * @param int   $units   Units.
	 * @param float $percent Percent (10 = +10%, -20 = -20%).
	 */
	public static function percent( int $units, float $percent ): int {
		$factor = (int) round( ( 100 + $percent ) * 10000 );
		return self::div_round( $units * $factor, 1000000 );
	}

	/**
	 * Reverse a percent change: value / (1 + p/100), rounded half up.
	 *
	 * @param int   $units   Units after the change.
	 * @param float $percent Percent that was applied.
	 */
	public static function revert_percent( int $units, float $percent ): int {
		$factor = (int) round( ( 100 + $percent ) * 10000 );
		if ( 0 === $factor ) {
			return $units;
		}
		return self::div_round( $units * 1000000, $factor );
	}

	/**
	 * Multiply by a float factor, rounded half up.
	 *
	 * @param int   $units  Units.
	 * @param float $factor Factor.
	 */
	public static function multiply( int $units, float $factor ): int {
		$scaled = (int) round( $factor * 1000000 );
		return self::div_round( $units * $scaled, 1000000 );
	}

	/**
	 * Integer division rounded half away from zero.
	 *
	 * @param int $num Numerator.
	 * @param int $den Denominator (positive).
	 */
	private static function div_round( int $num, int $den ): int {
		if ( $den < 0 ) {
			$num = -$num;
			$den = -$den;
		}
		$q = intdiv( $num, $den );
		$r = $num % $den;
		if ( abs( $r ) * 2 >= $den ) {
			$q += $num < 0 ? -1 : 1;
		}
		return $q;
	}
}
