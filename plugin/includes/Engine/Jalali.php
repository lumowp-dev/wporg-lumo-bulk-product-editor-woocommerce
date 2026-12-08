<?php
/**
 * Jalali (Persian) calendar conversion.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Engine;

defined( 'ABSPATH' ) || exit;

/**
 * Algorithmic conversion (Borkowski / jalaali method), valid for years -61 to 3177.
 */
final class Jalali {

	/**
	 * Gregorian to Jalali.
	 *
	 * @param int $gy Year.
	 * @param int $gm Month.
	 * @param int $gd Day.
	 * @return int[] [jy, jm, jd]
	 */
	public static function from_gregorian( int $gy, int $gm, int $gd ): array {
		return self::d2j( self::g2d( $gy, $gm, $gd ) );
	}

	/**
	 * Jalali to Gregorian.
	 *
	 * @param int $jy Year.
	 * @param int $jm Month.
	 * @param int $jd Day.
	 * @return int[] [gy, gm, gd]
	 */
	public static function to_gregorian( int $jy, int $jm, int $jd ): array {
		return self::d2g( self::j2d( $jy, $jm, $jd ) );
	}

	/**
	 * Whether a Jalali year is leap.
	 *
	 * @param int $jy Year.
	 */
	public static function is_leap( int $jy ): bool {
		return 0 === self::jal_cal( $jy )['leap'];
	}

	/**
	 * Parse "1405/01/01" or "1405-01-01" to "2026-03-21".
	 *
	 * @param string $value Jalali date.
	 * @return string|null Gregorian Y-m-d.
	 */
	public static function parse_to_gregorian( string $value ): ?string {
		$value = Digits::normalize( trim( $value ) );
		if ( ! preg_match( '#^(\d{4})[/-](\d{1,2})[/-](\d{1,2})#', $value, $m ) ) {
			return null;
		}
		list( $y, $mo, $d ) = self::to_gregorian( (int) $m[1], (int) $m[2], (int) $m[3] );
		return sprintf( '%04d-%02d-%02d', $y, $mo, $d );
	}

	/**
	 * Jalali calendar anchors for a year.
	 *
	 * @param int $jy Jalali year.
	 * @return array{leap:int,gy:int,march:int}
	 */
	private static function jal_cal( int $jy ): array {
		$breaks = array( -61, 9, 38, 199, 426, 686, 756, 818, 1111, 1181, 1210, 1635, 2060, 2097, 2192, 2262, 2324, 2394, 2456, 3178 );
		$bl     = count( $breaks );
		$gy     = $jy + 621;
		$leap_j = -14;
		$jp     = $breaks[0];
		$jump   = 0;
		for ( $i = 1; $i < $bl; $i++ ) {
			$jm   = $breaks[ $i ];
			$jump = $jm - $jp;
			if ( $jy < $jm ) {
				break;
			}
			$leap_j += self::div( $jump, 33 ) * 8 + self::div( self::mod( $jump, 33 ), 4 );
			$jp      = $jm;
		}
		$n       = $jy - $jp;
		$leap_j += self::div( $n, 33 ) * 8 + self::div( self::mod( $n, 33 ) + 3, 4 );
		if ( 4 === self::mod( $jump, 33 ) && 4 === $jump - $n ) {
			++$leap_j;
		}
		$leap_g = self::div( $gy, 4 ) - self::div( ( self::div( $gy, 100 ) + 1 ) * 3, 4 ) - 150;
		$march  = 20 + $leap_j - $leap_g;
		if ( $jump - $n < 6 ) {
			$n = $n - $jump + self::div( $jump + 4, 33 ) * 33;
		}
		$leap = self::mod( self::mod( $n + 1, 33 ) - 1, 4 );
		if ( -1 === $leap ) {
			$leap = 4;
		}
		return array(
			'leap'  => $leap,
			'gy'    => $gy,
			'march' => $march,
		);
	}

	/**
	 * Jalali to Julian day number.
	 *
	 * @param int $jy Year.
	 * @param int $jm Month.
	 * @param int $jd Day.
	 */
	private static function j2d( int $jy, int $jm, int $jd ): int {
		$r = self::jal_cal( $jy );
		return self::g2d( $r['gy'], 3, $r['march'] ) + ( $jm - 1 ) * 31 - self::div( $jm, 7 ) * ( $jm - 7 ) + $jd - 1;
	}

	/**
	 * Julian day number to Jalali.
	 *
	 * @param int $jdn Julian day number.
	 * @return int[]
	 */
	private static function d2j( int $jdn ): array {
		$gy = self::d2g( $jdn )[0];
		$jy = $gy - 621;
		$r  = self::jal_cal( $jy );
		$k  = $jdn - self::g2d( $gy, 3, $r['march'] );
		if ( $k >= 0 ) {
			if ( $k <= 185 ) {
				return array( $jy, 1 + self::div( $k, 31 ), self::mod( $k, 31 ) + 1 );
			}
			$k -= 186;
		} else {
			--$jy;
			$k += 179;
			if ( 1 === $r['leap'] ) {
				++$k;
			}
		}
		return array( $jy, 7 + self::div( $k, 30 ), self::mod( $k, 30 ) + 1 );
	}

	/**
	 * Gregorian to Julian day number.
	 *
	 * @param int $gy Year.
	 * @param int $gm Month.
	 * @param int $gd Day.
	 */
	private static function g2d( int $gy, int $gm, int $gd ): int {
		$d = self::div( ( $gy + self::div( $gm - 8, 6 ) + 100100 ) * 1461, 4 ) + self::div( 153 * self::mod( $gm + 9, 12 ) + 2, 5 ) + $gd - 34840408;
		return $d - self::div( self::div( $gy + 100100 + self::div( $gm - 8, 6 ), 100 ) * 3, 4 ) + 752;
	}

	/**
	 * Julian day number to Gregorian.
	 *
	 * @param int $jdn Julian day number.
	 * @return int[]
	 */
	private static function d2g( int $jdn ): array {
		$j  = 4 * $jdn + 139361631;
		$j  = $j + self::div( self::div( 4 * $jdn + 183187720, 146097 ) * 3, 4 ) * 4 - 3908;
		$i  = self::div( self::mod( $j, 1461 ), 4 ) * 5 + 308;
		$gd = self::div( self::mod( $i, 153 ), 5 ) + 1;
		$gm = self::mod( self::div( $i, 153 ), 12 ) + 1;
		$gy = self::div( $j, 1461 ) - 100100 + self::div( 8 - $gm, 6 );
		return array( $gy, $gm, $gd );
	}

	/**
	 * Truncating integer division.
	 *
	 * @param int $a A.
	 * @param int $b B.
	 */
	private static function div( int $a, int $b ): int {
		return intdiv( $a, $b );
	}

	/**
	 * Remainder with the sign of the dividend.
	 *
	 * @param int $a A.
	 * @param int $b B.
	 */
	private static function mod( int $a, int $b ): int {
		return $a - intdiv( $a, $b ) * $b;
	}
}
