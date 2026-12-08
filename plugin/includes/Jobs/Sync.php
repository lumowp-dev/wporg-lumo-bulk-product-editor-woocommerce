<?php
/**
 * Keeps WooCommerce derived data in step after writes.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Jobs;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lookup-table refresh fallback for WooCommerce versions before 10.8.

/**
 * Lookup table, variable parents, transients and object cache.
 */
final class Sync {

	/**
	 * Sync variable parents and clear transients once per chunk.
	 *
	 * @param int[] $product_ids Written products.
	 * @param int[] $parent_ids  Their variable parents.
	 * @param bool  $prices_only Only prices changed: refresh parent price ranges without a full parent save.
	 */
	public static function after_chunk( array $product_ids, array $parent_ids, bool $prices_only = false ): void {
		$parent_ids = array_values( array_unique( array_filter( array_map( 'intval', $parent_ids ) ) ) );
		foreach ( $parent_ids as $parent_id ) {
			$parent = wc_get_product( $parent_id );
			if ( ! $parent instanceof \WC_Product_Variable ) {
				self::refresh_lookup( $parent_id );
				continue;
			}
			$store = \WC_Data_Store::load( 'product-variable' );
			if ( $prices_only && $store->has_callable( 'sync_price' ) ) {
				$store->sync_price( $parent );
				self::refresh_lookup( $parent_id );
				continue;
			}
			// Syncs prices, stock status and attributes, then saves (which also refreshes the lookup row).
			\WC_Product_Variable::sync( $parent );
		}
		self::clear_transients( array_merge( $parent_ids, $product_ids ) );
		if ( $product_ids && function_exists( 'wp_cache_set_posts_last_changed' ) ) {
			wp_cache_set_posts_last_changed();
		}
	}

	/**
	 * Whether every operation of a job only touches regular or sale prices.
	 *
	 * @param array<string, mixed> $job Job.
	 */
	public static function prices_only( array $job ): bool {
		$ops  = (array) ( $job['ops'] ?? array() );
		$list = (array) ( $ops['ops'] ?? array() );
		if ( ! $list ) {
			return false;
		}
		foreach ( $list as $op ) {
			if ( ! in_array( (string) ( $op['field'] ?? '' ), array( 'regular_price', 'sale_price' ), true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Clear product transients: shared ones once, product-specific ones per id.
	 *
	 * @param int[] $ids Product ids.
	 */
	public static function clear_transients( array $ids ): void {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids ) {
			return;
		}
		$owners = array_fill_keys( $ids, true );
		foreach ( $ids as $id ) {
			$parent = (int) wp_get_post_parent_id( $id );
			if ( $parent ) {
				$owners[ $parent ] = true;
			}
		}

		// Hook: lumobulk/sync/product_transients. Filter the per-product transient prefixes cleared after a write (same list WooCommerce clears).
		$prefixes = (array) apply_filters( 'lumobulk/sync/product_transients', array( 'wc_product_children_', 'wc_var_prices_', 'wc_related_', 'wc_child_has_weight_', 'wc_child_has_dimensions_' ) );
		$keys     = array();
		foreach ( array_keys( $owners ) as $owner ) {
			foreach ( $prefixes as $prefix ) {
				$keys[] = (string) $prefix . $owner;
			}
		}

		if ( wp_using_ext_object_cache() ) {
			foreach ( $keys as $key ) {
				delete_transient( $key );
			}
		} else {
			foreach ( array_chunk( $keys, 250 ) as $chunk ) {
				$names = array();
				foreach ( $chunk as $key ) {
					$names[] = '_transient_' . $key;
					$names[] = '_transient_timeout_' . $key;
				}
				$ph = implode( ',', array_fill( 0, count( $names ), '%s' ) );
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders are built from the name count.
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name IN ({$ph})", $names ) );
				foreach ( $names as $name ) {
					wp_cache_delete( $name, 'options' );
				}
			}
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}

		wc_delete_product_transients();
		foreach ( $ids as $id ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core hook, fired per product like wc_delete_product_transients() does.
			do_action( 'woocommerce_delete_product_transients', $id );
		}
	}

	/**
	 * Refresh one row of wc_product_meta_lookup.
	 *
	 * @param int $id Product id.
	 */
	public static function refresh_lookup( int $id ): void {
		$store = \WC_Data_Store::load( 'product' );
		if ( $store->has_callable( 'refresh_product_lookup_table' ) ) {
			$store->refresh_product_lookup_table( $id );
			return;
		}
		self::refresh_lookup_fallback( $id );
	}

	/**
	 * Same columns WooCommerce writes, from post meta.
	 *
	 * @param int $id Product id.
	 */
	private static function refresh_lookup_fallback( int $id ): void {
		global $wpdb;
		$price = get_post_meta( $id, '_price', false );
		$price = array_filter( array_map( 'floatval', (array) $price ), 'is_finite' );
		$sale  = (string) get_post_meta( $id, '_sale_price', true );
		$reg   = (string) get_post_meta( $id, '_regular_price', true );
		$stock = get_post_meta( $id, '_stock', true );
		$wpdb->replace(
			$wpdb->prefix . 'wc_product_meta_lookup',
			array(
				'product_id'     => $id,
				'sku'            => (string) get_post_meta( $id, '_sku', true ),
				'virtual'        => 'yes' === get_post_meta( $id, '_virtual', true ) ? 1 : 0,
				'downloadable'   => 'yes' === get_post_meta( $id, '_downloadable', true ) ? 1 : 0,
				'min_price'      => $price ? min( $price ) : null,
				'max_price'      => $price ? max( $price ) : null,
				'onsale'         => ( '' !== $sale && '' !== $reg && (float) $sale < (float) $reg && FastWriter::active_price( $id ) === $sale ) ? 1 : 0,
				'stock_quantity' => '' === $stock ? null : (float) $stock,
				'stock_status'   => (string) get_post_meta( $id, '_stock_status', true ),
				'rating_count'   => (int) get_post_meta( $id, '_wc_rating_count', true ),
				'average_rating' => (float) get_post_meta( $id, '_wc_average_rating', true ),
				'total_sales'    => (int) get_post_meta( $id, 'total_sales', true ),
				'tax_status'     => (string) get_post_meta( $id, '_tax_status', true ),
				'tax_class'      => (string) get_post_meta( $id, '_tax_class', true ),
			)
		);
	}

	/**
	 * Free runtime cache between chunks on sites without a persistent object cache.
	 */
	public static function free_memory(): void {
		if ( ! wp_using_ext_object_cache() && function_exists( 'wp_cache_flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
	}
}
