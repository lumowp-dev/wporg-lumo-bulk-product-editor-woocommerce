<?php
/**
 * Cell text for export and value parsing for import.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\IO;

use LumoBulkEditorLite\Engine\Digits;
use LumoBulkEditorLite\Engine\Jalali;

defined( 'ABSPATH' ) || exit;

/**
 * Terms as names joined by "|", booleans as yes/no, images as URLs.
 */
final class Format {

	/**
	 * Value to cell text.
	 *
	 * @param array<string, mixed> $col   Column.
	 * @param mixed                $value Value.
	 */
	public static function to_cell( array $col, $value ): string {
		switch ( $col['type'] ) {
			case 'terms':
				$names = array();
				foreach ( (array) $value as $id ) {
					$t = get_term( (int) $id, (string) $col['taxonomy'] );
					if ( $t instanceof \WP_Term ) {
						$names[] = html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' );
					}
				}
				return implode( '|', $names );
			case 'ids':
				if ( 'gallery' === $col['key'] ) {
					return implode( '|', array_filter( array_map( 'wp_get_attachment_url', array_map( 'intval', (array) $value ) ) ) );
				}
				return implode( ',', array_map( 'intval', (array) $value ) );
			case 'bool':
				return $value ? 'yes' : 'no';
			case 'image':
				return $value ? (string) wp_get_attachment_url( (int) $value ) : '';
			case 'downloads':
				return $value ? (string) wp_json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : '';
		}
		return is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value );
	}

	/**
	 * Cell text to a value for an op, or a WP_Error-like null with reason.
	 *
	 * @param array<string, mixed> $col  Column.
	 * @param string               $cell Cell text.
	 * @return array{ok: bool, value: mixed, op: string}
	 */
	public static function from_cell( array $col, string $cell ): array {
		$cell = trim( $cell );
		$ok   = static function ( $v, string $op = 'set' ) {
			return array(
				'ok'    => true,
				'value' => $v,
				'op'    => $op,
			);
		};
		$bad  = array(
			'ok'    => false,
			'value' => null,
			'op'    => 'set',
		);
		switch ( $col['type'] ) {
			case 'price':
			case 'number':
			case 'int':
				if ( '' === $cell ) {
					return $ok( '', 'clear' );
				}
				$n = Digits::to_number( $cell );
				return null === $n ? $bad : $ok( $n );
			case 'bool':
				$v = strtolower( Digits::normalize( $cell ) );
				if ( in_array( $v, array( 'yes', '1', 'true', 'on', \bulk_product_editor_for_woocommerce_language_data( 'text_13159f8c7432a73b4de1' ), \bulk_product_editor_for_woocommerce_language_data( 'text_6d0e8a625800a5d9a628' ), \bulk_product_editor_for_woocommerce_language_data( 'text_9359f9199293e3325228' ) ), true ) ) {
					return $ok( true );
				}
				if ( in_array( $v, array( 'no', '0', 'false', 'off', '', \bulk_product_editor_for_woocommerce_language_data( 'text_5f5c4c72bdddcb5d3faf' ), \bulk_product_editor_for_woocommerce_language_data( 'text_b0e91feb145157381a94' ) ), true ) ) {
					return $ok( false );
				}
				return $bad;
			case 'enum':
				if ( isset( $col['options'][ $cell ] ) ) {
					return $ok( $cell );
				}
				foreach ( (array) $col['options'] as $key => $label ) {
					if ( 0 === strcasecmp( (string) $label, $cell ) ) {
						return $ok( (string) $key );
					}
				}
				return '' === $cell && isset( $col['options'][''] ) ? $ok( '' ) : $bad;
			case 'terms':
				$parts = array_filter( array_map( 'trim', preg_split( "/[|\u{60c},]/u", $cell ) ) );
				return $ok( array_values( $parts ) );
			case 'ids':
				if ( 'gallery' === $col['key'] ) {
					$ids = array();
					foreach ( array_filter( array_map( 'trim', explode( '|', $cell ) ) ) as $part ) {
						$id = ctype_digit( $part ) ? (int) $part : attachment_url_to_postid( $part );
						if ( $id ) {
							$ids[] = $id;
						}
					}
					return $ok( $ids );
				}
				return $ok( array_values( array_filter( array_map( 'intval', explode( ',', Digits::normalize( $cell ) ) ) ) ) );
			case 'date':
				if ( '' === $cell ) {
					return $ok( '', 'clear' );
				}
				$d = Digits::normalize( $cell );
				if ( preg_match( '#^(1[34]\d{2})[/-]\d{1,2}[/-]\d{1,2}#', $d ) ) {
					$g = Jalali::parse_to_gregorian( $d );
					return null === $g ? $bad : $ok( $g );
				}
				$ts = strtotime( $d );
				return false === $ts ? $bad : $ok( gmdate( 'Y-m-d', $ts ) );
			case 'image':
				if ( '' === $cell ) {
					return $ok( 0, 'clear' );
				}
				if ( ctype_digit( $cell ) ) {
					return $ok( (int) $cell );
				}
				$existing = attachment_url_to_postid( $cell );
				if ( $existing ) {
					return $ok( (int) $existing );
				}
				return preg_match( '#^https?://#i', $cell ) ? $ok( $cell, 'from_url' ) : $bad;
			case 'downloads':
				$data = json_decode( $cell, true );
				return is_array( $data ) ? $ok( $data ) : ( '' === $cell ? $ok( array() ) : $bad );
		}
		return $ok( $cell );
	}
}
