<?php
/**
 * Duplicate, trash, restore and delete products in bulk.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Jobs;

use LumoBulkEditorLite\Storage\ChangeRepository;
use LumoBulkEditorLite\Storage\ItemRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Job type "lifecycle".
 */
final class Lifecycle {

	/**
	 * Handle one item.
	 *
	 * @param array<string, mixed> $job  Job.
	 * @param array<string, mixed> $item Item.
	 * @return array{status: int, message: string, parent: int}
	 */
	public static function handle( array $job, array $item ): array {
		$action = (string) ( $job['ops']['lifecycle'] ?? '' );
		$id     = (int) $item['product_id'];
		$post   = get_post( $id );
		$out    = array(
			'status'  => ItemRepository::DONE,
			'message' => '',
			'parent'  => 0,
		);
		if ( ! $post ) {
			return array_merge( $out, array( 'status' => ItemRepository::FAILED, 'message' => 'not_found' ) );
		}
		// Variations follow their parent; acting on them one by one is not supported.
		if ( 'product_variation' === $post->post_type && 'duplicate' !== $action ) {
			return array_merge( $out, array( 'status' => ItemRepository::SKIPPED, 'message' => 'type_not_applicable' ) );
		}

		switch ( $action ) {
			case 'trash':
				if ( 'trash' === $post->post_status ) {
					return array_merge( $out, array( 'status' => ItemRepository::SKIPPED, 'message' => 'unchanged' ) );
				}
				$product = wc_get_product( $id );
				if ( $product ) {
					$product->delete( false );
				}
				self::record( $job, $id, $post->post_status, 'trash' );
				return $out;
			case 'restore':
				if ( 'trash' !== $post->post_status ) {
					return array_merge( $out, array( 'status' => ItemRepository::SKIPPED, 'message' => 'unchanged' ) );
				}
				wp_untrash_post( $id );
				self::record( $job, $id, 'trash', (string) get_post_status( $id ) );
				return $out;
			case 'delete':
				$product = wc_get_product( $id );
				if ( ! $product ) {
					return array_merge( $out, array( 'status' => ItemRepository::FAILED, 'message' => 'not_found' ) );
				}
				$images = array();
				if ( ! empty( $job['ops']['delete_images'] ) ) {
					$images = array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() );
				}
				if ( $product->is_type( 'variable' ) ) {
					foreach ( $product->get_children() as $child_id ) {
						$child = wc_get_product( $child_id );
						if ( $child ) {
							$child->delete( true );
						}
					}
				}
				$product->delete( true );
				foreach ( array_filter( array_map( 'intval', $images ) ) as $image_id ) {
					if ( ! self::image_in_use( $image_id ) ) {
						wp_delete_attachment( $image_id, true );
					}
				}
				self::record( $job, $id, $post->post_status, 'deleted' );
				return $out;
			case 'duplicate':
				if ( ! class_exists( '\WC_Admin_Duplicate_Product' ) ) {
					include_once WC_ABSPATH . 'includes/admin/class-wc-admin-duplicate-product.php';
				}
				$product = wc_get_product( $id );
				if ( ! $product || $product->is_type( 'variation' ) ) {
					return array_merge( $out, array( 'status' => ItemRepository::SKIPPED, 'message' => 'type_not_applicable' ) );
				}
				$dup    = new \WC_Admin_Duplicate_Product();
				$copies = max( 1, (int) ( $job['ops']['copies'] ?? 1 ) );
				$new    = array();
				for ( $i = 0; $i < $copies; $i++ ) {
					$copy  = $dup->product_duplicate( $product );
					$new[] = $copy->get_id();
				}
				self::record( $job, $id, '', 'duplicated:' . implode( ',', $new ) );
				return $out;
		}
		return array_merge( $out, array( 'status' => ItemRepository::FAILED, 'message' => 'invalid_lifecycle' ) );
	}

	/**
	 * History row for lifecycle actions (status transitions).
	 *
	 * @param array<string, mixed> $job Job.
	 * @param int                  $id  Product id.
	 * @param string               $old Old status.
	 * @param string               $new New status or marker.
	 */
	private static function record( array $job, int $id, string $old, string $new ): void {
		ChangeRepository::insert_many(
			array(
				array(
					'job_id'     => (int) $job['id'],
					'product_id' => $id,
					'field_key'  => '_lifecycle',
					'old_value'  => $old,
					'new_value'  => $new,
					'source'     => 'job',
				),
			)
		);
	}

	/**
	 * Whether an attachment is used by another product.
	 *
	 * @param int $image_id Attachment id.
	 */
	private static function image_in_use( int $image_id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE (meta_key = '_thumbnail_id' AND meta_value = %s) OR (meta_key = '_product_image_gallery' AND FIND_IN_SET(%s, meta_value))", (string) $image_id, (string) $image_id ) );
		return $count > 0;
	}
}
