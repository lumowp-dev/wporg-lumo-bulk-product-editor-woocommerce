<?php
/**
 * Direct price/stock writes with explicit WooCommerce data refresh.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Jobs;

defined( 'ABSPATH' ) || exit;

/**
 * About ten times faster than a full product save for price and stock only.
 */
final class FastWriter {

	public const FIELDS = array( 'regular_price', 'sale_price', 'stock_quantity', 'stock_status', 'manage_stock' );

	/**
	 * Whether the fast path can handle these changes.
	 *
	 * @param \WC_Product          $product Product.
	 * @param array<string, mixed> $changes Changes.
	 */
	public static function supports( \WC_Product $product, array $changes ): bool {
		if ( ! in_array( $product->get_type(), array( 'simple', 'variation' ), true ) ) {
			return false;
		}
		return ! array_diff( array_keys( $changes ), self::FIELDS );
	}

	/**
	 * Write.
	 *
	 * @param \WC_Product          $product Product.
	 * @param array<string, mixed> $changes Changes.
	 */
	public static function write( \WC_Product $product, array $changes ): void {
		$id     = $product->get_id();
		$prices = array(
			'regular_price' => (string) $product->get_regular_price( 'edit' ),
			'sale_price'    => (string) $product->get_sale_price( 'edit' ),
		);
		foreach ( array( 'regular_price', 'sale_price' ) as $key ) {
			if ( array_key_exists( $key, $changes ) ) {
				$prices[ $key ] = '' === $changes[ $key ] || null === $changes[ $key ] ? '' : wc_format_decimal( (string) $changes[ $key ] );
				update_post_meta( $id, '_' . $key, $prices[ $key ] );
			}
		}
		if ( array_key_exists( 'regular_price', $changes ) || array_key_exists( 'sale_price', $changes ) ) {
			$from = $product->get_date_on_sale_from( 'edit' );
			$to   = $product->get_date_on_sale_to( 'edit' );
			update_post_meta( $id, '_price', self::pick_price( $prices['regular_price'], $prices['sale_price'], $from ? $from->getTimestamp() : 0, $to ? $to->getTimestamp() : 0 ) );
		}

		$stock_changed = false;
		if ( array_key_exists( 'manage_stock', $changes ) ) {
			update_post_meta( $id, '_manage_stock', $changes['manage_stock'] ? 'yes' : 'no' );
		}
		if ( array_key_exists( 'stock_quantity', $changes ) ) {
			$qty = '' === $changes['stock_quantity'] || null === $changes['stock_quantity'] ? '' : wc_stock_amount( $changes['stock_quantity'] );
			update_post_meta( $id, '_stock', $qty );
			$stock_changed = true;
		}
		if ( array_key_exists( 'stock_status', $changes ) ) {
			update_post_meta( $id, '_stock_status', sanitize_key( (string) $changes['stock_status'] ) );
		} elseif ( $stock_changed && 'yes' === get_post_meta( $id, '_manage_stock', true ) ) {
			update_post_meta( $id, '_stock_status', self::status_for_stock( $id ) );
		}

		global $wpdb;
		$modified = array(
			'post_modified'     => current_time( 'mysql' ),
			'post_modified_gmt' => current_time( 'mysql', true ),
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Touch the modified date without firing a full post save; the cached post is updated below and query caches are cleared once per chunk.
		$wpdb->update( $wpdb->posts, $modified, array( 'ID' => $id ) );
		$cached = wp_cache_get( $id, 'posts' );
		if ( is_object( $cached ) ) {
			$cached->post_modified     = $modified['post_modified'];
			$cached->post_modified_gmt = $modified['post_modified_gmt'];
			wp_cache_set( $id, $cached, 'posts' );
		}
		Sync::refresh_lookup( $id );

		if ( $stock_changed ) {
			$fresh = wc_get_product( $id );

			// Hook: lumobulk/fast_writer/fire_stock_hooks. Whether the fast path fires WooCommerce stock actions.
			if ( $fresh && apply_filters( 'lumobulk/fast_writer/fire_stock_hooks', true, $fresh ) ) {
				do_action( $fresh->is_type( 'variation' ) ? 'woocommerce_variation_set_stock' : 'woocommerce_product_set_stock', $fresh );
			}
		}
	}

	/**
	 * Price shoppers pay now, honoring scheduled sale dates.
	 *
	 * @param int $id Product id.
	 */
	public static function active_price( int $id ): string {
		return self::pick_price(
			(string) get_post_meta( $id, '_regular_price', true ),
			(string) get_post_meta( $id, '_sale_price', true ),
			(int) get_post_meta( $id, '_sale_price_dates_from', true ),
			(int) get_post_meta( $id, '_sale_price_dates_to', true )
		);
	}

	/**
	 * Sale price while the sale is running, otherwise the regular price.
	 *
	 * @param string $regular Regular price.
	 * @param string $sale    Sale price.
	 * @param int    $from    Sale start timestamp (0 = none).
	 * @param int    $to      Sale end timestamp (0 = none).
	 */
	public static function pick_price( string $regular, string $sale, int $from, int $to ): string {
		if ( '' === $sale ) {
			return $regular;
		}
		$now = time();
		if ( ( $from && $from > $now ) || ( $to && $to < $now ) ) {
			return $regular;
		}
		return $sale;
	}

	/**
	 * Stock status from quantity and backorders.
	 *
	 * @param int $id Product id.
	 */
	private static function status_for_stock( int $id ): string {
		$qty        = (float) get_post_meta( $id, '_stock', true );
		$backorders = (string) get_post_meta( $id, '_backorders', true );
		$threshold  = (float) get_option( 'woocommerce_notify_no_stock_amount', 0 );
		if ( $qty > $threshold ) {
			return 'instock';
		}
		return in_array( $backorders, array( 'yes', 'notify' ), true ) ? 'onbackorder' : 'outofstock';
	}
}
