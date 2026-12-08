<?php
/**
 * Persian and Arabic digit normalization.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Engine;

defined( 'ABSPATH' ) || exit;

/**
 * Converts U+06F0-U+06F9 and U+0660-U+0669 plus Persian separators to Latin before parsing numbers.
 */
final class Digits {

	/**
	 * Replace Persian/Arabic digits and decimal marks with Latin ones.
	 *
	 * @param string $value Input.
	 */
	public static function normalize( string $value ): string {
		static $map = array(
			"\u{06F0}" => '0',
			"\u{06F1}" => '1',
			"\u{06F2}" => '2',
			"\u{06F3}" => '3',
			"\u{06F4}" => '4',
			"\u{06F5}" => '5',
			"\u{06F6}" => '6',
			"\u{06F7}" => '7',
			"\u{06F8}" => '8',
			"\u{06F9}" => '9',
			"\u{0660}" => '0',
			"\u{0661}" => '1',
			"\u{0662}" => '2',
			"\u{0663}" => '3',
			"\u{0664}" => '4',
			"\u{0665}" => '5',
			"\u{0666}" => '6',
			"\u{0667}" => '7',
			"\u{0668}" => '8',
			"\u{0669}" => '9',
			"\u{066B}" => '.',
			"\u{066C}" => '',
			"\u{060C}" => ',',
		);
		return strtr( $value, $map );
	}

	/**
	 * Parse a user-typed number: digits normalized, thousands separators and spaces removed.
	 *
	 * @param string $value Input.
	 * @return string|null Numeric string or null.
	 */
	public static function to_number( string $value ): ?string {
		$value = self::normalize( trim( $value ) );
		$value = str_replace( array( ',', ' ', "\u{00A0}", "\u{202F}" ), '', $value );
		if ( '' === $value || ! is_numeric( $value ) ) {
			return null;
		}
		return $value;
	}

	/**
	 * Latin digits to Persian (display only).
	 *
	 * @param string $value Input.
	 */
	public static function to_persian( string $value ): string {
		static $map = array(
			'0' => "\u{06F0}",
			'1' => "\u{06F1}",
			'2' => "\u{06F2}",
			'3' => "\u{06F3}",
			'4' => "\u{06F4}",
			'5' => "\u{06F5}",
			'6' => "\u{06F6}",
			'7' => "\u{06F7}",
			'8' => "\u{06F8}",
			'9' => "\u{06F9}",
		);
		return strtr( $value, $map );
	}
}
