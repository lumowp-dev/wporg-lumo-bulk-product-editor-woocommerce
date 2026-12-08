<?php
/**
 * Cost price and margin columns.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Compat;

defined( 'ABSPATH' ) || exit;

/**
 * Uses WooCommerce Cost of Goods when enabled, otherwise the plugin's own meta.
 */
final class Cogs {

	/**
	 * Whether WooCommerce COGS is on.
	 */
	public static function wc_enabled(): bool {
		if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			return false;
		}
		return \Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled( 'cost_of_goods_sold' ) && is_callable( array( 'WC_Product', 'get_cogs_value' ) );
	}

	/**
	 * Register columns.
	 *
	 * @param array<string, array<string, mixed>> $cols Registry.
	 * @return array<string, array<string, mixed>>
	 */
	public static function columns( array $cols ): array {
		$priced = array( 'simple', 'variation', 'external' );
		$wc     = self::wc_enabled();

		$cols['cost']   = array(
			'key'        => 'cost',
			'label'      => __( 'Cost price', 'lumo-bulk-product-editor-woocommerce' ),
			'group'      => 'price',
			'type'       => 'price',
			'source'     => $wc ? 'custom' : 'meta',
			'meta_key'   => '_lumobulk_cost',
			'applies_to' => $priced,
			'width'      => 130,
			'help'       => $wc ? __( 'Stored in WooCommerce cost of goods.', 'lumo-bulk-product-editor-woocommerce' ) : __( 'What you pay for one unit. Used for margin.', 'lumo-bulk-product-editor-woocommerce' ),
		);
		if ( $wc ) {
			$cols['cost']['get'] = static function ( \WC_Product $p ) {
				$v = $p->get_cogs_value();
				return null === $v || '' === $v ? '' : wc_format_decimal( (string) $v );
			};
			$cols['cost']['set'] = static function ( \WC_Product $p, $value ) {
				$p->set_cogs_value( '' === $value || null === $value ? null : (float) $value );
				return null;
			};
		}
		$cols['margin'] = array(
			'key'        => 'margin',
			'label'      => __( 'Margin %', 'lumo-bulk-product-editor-woocommerce' ),
			'group'      => 'price',
			'type'       => 'number',
			'source'     => 'custom',
			'read_only'  => true,
			'filterable' => false,
			'applies_to' => $priced,
			'width'      => 100,
			'get'        => static function ( \WC_Product $p ) use ( $wc ) {
				$cost  = $wc ? (float) $p->get_cogs_value() : (float) $p->get_meta( '_lumobulk_cost', true );
				$price = (float) $p->get_price( 'edit' );
				return ( $cost > 0 && $price > 0 ) ? (string) round( ( $price - $cost ) / $price * 100, 1 ) : '';
			},
		);
		return $cols;
	}
}
