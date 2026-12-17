<?php
/**
 * Plain-language text for error and skip codes.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Maps machine codes to what happened and what to do.
 */
final class Messages {

	/**
	 * All messages.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		return array(
			'unchanged'              => __( 'Already had this value', 'lumo-bulk-product-editor-woocommerce' ),
			'frozen'                 => __( 'Price is locked for this product', 'lumo-bulk-product-editor-woocommerce' ),
			'on_sale_skip'           => __( 'Skipped because it is on sale', 'lumo-bulk-product-editor-woocommerce' ),
			'negative_result'        => __( 'Result would be below zero', 'lumo-bulk-product-editor-woocommerce' ),
			'below_floor'            => __( 'Result would be below your minimum price', 'lumo-bulk-product-editor-woocommerce' ),
			'above_cap'              => __( 'Result would be above your maximum price', 'lumo-bulk-product-editor-woocommerce' ),
			'sale_not_below_regular' => __( 'Sale price would not be lower than the regular price', 'lumo-bulk-product-editor-woocommerce' ),
			'type_not_applicable'    => __( 'This field does not apply to this product type', 'lumo-bulk-product-editor-woocommerce' ),
			'empty_value'            => __( 'No current value to change', 'lumo-bulk-product-editor-woocommerce' ),
			'no_rule'                => __( 'No rule matched this product', 'lumo-bulk-product-editor-woocommerce' ),
			'not_found'              => __( 'Product no longer exists', 'lumo-bulk-product-editor-woocommerce' ),
			'conflict'               => __( 'Changed again after this job, so it was left as is', 'lumo-bulk-product-editor-woocommerce' ),
			'partial_conflict'       => __( 'Some fields were changed again and were left as is', 'lumo-bulk-product-editor-woocommerce' ),
			'cannot_undo_delete'     => __( 'Permanently deleted products cannot be restored', 'lumo-bulk-product-editor-woocommerce' ),
			'invalid_value'          => __( 'The value is not valid for this field', 'lumo-bulk-product-editor-woocommerce' ),
			'aioseo_title_save_failed' => __( 'The SEO title could not be saved in All in One SEO.', 'lumo-bulk-product-editor-woocommerce' ),
			'invalid_meta_key'       => __( 'Enter a custom field key using 1 to 120 letters, numbers, underscores, hyphens, periods or colons, without brackets.', 'lumo-bulk-product-editor-woocommerce' ),
			'reserved_meta_key'      => __( 'This field key is reserved and cannot be added as a custom column.', 'lumo-bulk-product-editor-woocommerce' ),
			'duplicate_meta_key'     => __( 'This custom field has already been added.', 'lumo-bulk-product-editor-woocommerce' ),
			'invalid_date'           => __( 'Please enter a valid date', 'lumo-bulk-product-editor-woocommerce' ),
			'invalid_url'            => __( 'Please enter a full image address starting with http', 'lumo-bulk-product-editor-woocommerce' ),
			'invalid_step'           => __( 'Rounding step must be greater than zero', 'lumo-bulk-product-editor-woocommerce' ),
			'invalid_ending'         => __( 'The ending must be smaller than the rounding step', 'lumo-bulk-product-editor-woocommerce' ),
			'no_ops'                 => __( 'Choose at least one change', 'lumo-bulk-product-editor-woocommerce' ),
			'locked'                 => __( 'Someone else is editing this product right now', 'lumo-bulk-product-editor-woocommerce' ),
			'no_changes'             => __( 'Nothing to save', 'lumo-bulk-product-editor-woocommerce' ),
			'image_download_failed'  => __( 'The image could not be downloaded', 'lumo-bulk-product-editor-woocommerce' ),
			'forbidden'              => __( 'Your role cannot change this field', 'lumo-bulk-product-editor-woocommerce' ),
			'read_only'              => __( 'This field is read-only', 'lumo-bulk-product-editor-woocommerce' ),
			'filter_too_deep'        => __( 'Filters can be nested three levels deep', 'lumo-bulk-product-editor-woocommerce' ),
			'filter_too_many_rules'  => __( 'Use at most 30 filter conditions', 'lumo-bulk-product-editor-woocommerce' ),
			'filter_bad_value'       => __( 'A filter value is not valid', 'lumo-bulk-product-editor-woocommerce' ),
			'filter_unknown_field'   => __( 'A filter uses a field that is not available', 'lumo-bulk-product-editor-woocommerce' ),
			'filter_bad_operator'    => __( 'A filter condition is not valid for its field', 'lumo-bulk-product-editor-woocommerce' ),
			'row_missing'            => __( 'The file row could not be read', 'lumo-bulk-product-editor-woocommerce' ),
			'write_failed'           => __( 'The file could not be written', 'lumo-bulk-product-editor-woocommerce' ),
			'lifecycle_variation'    => __( 'Variations follow their parent product', 'lumo-bulk-product-editor-woocommerce' ),
		);
	}

	/**
	 * Message for a code like "invalid_value:regular_price".
	 *
	 * @param string $code Code.
	 */
	public static function get( string $code ): string {
		$base = strtok( $code, ':' );
		$all  = self::all();
		return $all[ $code ] ?? ( $all[ (string) $base ] ?? $code );
	}
}
