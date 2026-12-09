<?php
/**
 * Custom field discovery and user-added meta columns.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Columns;

use LumoBulkEditorLite\Engine\EngineException;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Sampled read, cached in a transient.

/**
 * Lists meta keys used on products and turns chosen ones into columns.
 */
final class MetaDiscovery {

	public const TRANSIENT = 'lumobulk_meta_keys';
	public const OPTION    = 'lumobulk_meta_columns';

	/**
	 * Keys never offered as custom columns (handled elsewhere or unsafe).
	 *
	 * @return string[]
	 */
	private static function blocked(): array {
		return array( '_edit_lock', '_edit_last', '_price', '_regular_price', '_sale_price', '_sku', '_stock', '_stock_status', '_manage_stock', '_backorders', '_thumbnail_id', '_product_image_gallery', '_product_attributes', '_sale_price_dates_from', '_sale_price_dates_to', '_wp_old_slug', '_downloadable_files', '_children', '_default_attributes', '_upsell_ids', '_crosssell_ids', '_product_version', '_wc_average_rating', '_wc_rating_count', '_wc_review_count', 'total_sales', '_lumobulk_price_freeze', '_lumobulk_base_price', '_lumobulk_base_currency', '_lumobulk_profit_rule' );
	}

	/**
	 * Discovered meta keys with a sample value.
	 *
	 * @param bool $refresh Ignore the cache.
	 * @return array<int, array{key: string, sample: string, count: int}>
	 */
	public static function keys( bool $refresh = false ): array {
		if ( ! $refresh ) {
			$cached = get_transient( self::TRANSIENT );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		global $wpdb;
		$rows = $wpdb->get_results(
			"SELECT pm.meta_key, COUNT(*) AS n, MAX(pm.meta_value) AS sample
			FROM {$wpdb->postmeta} pm
			INNER JOIN (SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('product','product_variation') ORDER BY ID DESC LIMIT 2000) p ON p.ID = pm.post_id
			GROUP BY pm.meta_key ORDER BY n DESC LIMIT 300",
			ARRAY_A
		);
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$key = (string) $r['meta_key'];
			if ( in_array( $key, self::blocked(), true ) || 0 === strpos( $key, '_oembed' ) || 0 === strpos( $key, '_transient' ) ) {
				continue;
			}
			$sample = (string) $r['sample'];
			if ( is_serialized( $sample ) ) {
				$sample = '[serialized]';
			}
			$out[] = array(
				'key'    => $key,
				'sample' => mb_substr( wp_strip_all_tags( $sample ), 0, 60 ),
				'count'  => (int) $r['n'],
			);
		}
		set_transient( self::TRANSIENT, $out, 12 * HOUR_IN_SECONDS );
		return $out;
	}

	/**
	 * Saved custom meta columns.
	 *
	 * @return array<int, array{key: string, label: string, type: string}>
	 */
	public static function saved(): array {
		$saved = get_option( self::OPTION, array() );
		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * Save custom meta columns.
	 *
	 * @param array<int, array<string, string>> $columns Columns.
	 * @return array<int, array{key: string, label: string, type: string}>
	 * @throws EngineException When a key is invalid, reserved or duplicated.
	 */
	public static function save( array $columns ): array {
		$out  = array();
		$seen = array();
		foreach ( $columns as $c ) {
			$key = is_array( $c ) && isset( $c['key'] ) && is_string( $c['key'] ) ? trim( $c['key'] ) : '';
			if ( '' === $key || ! preg_match( '/^[A-Za-z0-9_\-:.]{1,120}$/', $key ) ) {
				throw new EngineException( 'invalid_meta_key' );
			}
			if ( in_array( $key, self::blocked(), true ) || 0 === strpos( $key, '_oembed' ) || 0 === strpos( $key, '_transient' ) ) {
				throw new EngineException( 'reserved_meta_key' );
			}
			if ( isset( $seen[ $key ] ) ) {
				throw new EngineException( 'duplicate_meta_key' );
			}
			$seen[ $key ] = true;
			$type        = in_array( $c['type'] ?? 'text', array( 'text', 'number', 'price', 'bool', 'date' ), true ) ? (string) $c['type'] : 'text';
			$label       = isset( $c['label'] ) && is_scalar( $c['label'] ) ? (string) $c['label'] : $key;
			$out[] = array(
				'key'   => $key,
				'label' => sanitize_text_field( $label ),
				'type'  => $type,
			);
		}
		update_option( self::OPTION, $out, false );
		Registry::flush();
		return $out;
	}

	/**
	 * Register saved meta columns.
	 *
	 * @param array<string, array<string, mixed>> $cols Registry.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register( array $cols ): array {
		foreach ( self::saved() as $c ) {
			$key          = 'meta:' . $c['key'];
			$cols[ $key ] = array(
				'key'      => $key,
				'label'    => $c['label'],
				'group'    => 'custom',
				'type'     => $c['type'],
				'source'   => 'meta',
				'meta_key' => $c['key'],
				'width'    => 150,
			);
		}
		return $cols;
	}
}
