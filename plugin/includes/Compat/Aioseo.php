<?php
/**
 * All in One SEO product title compatibility.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Compat;

use AIOSEO\Plugin\Common\Models\Post as AioseoPost;

defined( 'ABSPATH' ) || exit;

final class Aioseo {

	public const TITLE_COLUMN = 'seo_title_aioseo';

	/**
	 * Titles loaded for the current grid request.
	 *
	 * @var array<int, string>
	 */
	private static $titles = array();

	/**
	 * Whether the native product title APIs are available.
	 */
	public static function active(): bool {
		return defined( 'AIOSEO_VERSION' ) &&
			version_compare( AIOSEO_VERSION, '4.7.7', '>=' ) &&
			function_exists( 'aioseo' ) &&
			isset( \aioseo()->core->db, \aioseo()->access, \aioseo()->meta->metaData ) &&
			class_exists( AioseoPost::class );
	}

	/**
	 * Whether the current user has access to AIOSEO post settings.
	 */
	public static function can_edit(): bool {
		return self::active() && \aioseo()->access->hasCapability( 'aioseo_page_general_settings' );
	}

	/**
	 * Load grid titles in one query when the user requests the SEO column.
	 *
	 * @param int[]    $ids Product IDs.
	 * @param string[] $keys Requested columns.
	 */
	public static function prime_titles( array $ids, array $keys ): void {
		if ( ! in_array( self::TITLE_COLUMN, $keys, true ) || ! self::can_edit() ) {
			return;
		}

		$rows = \aioseo()->core->db->start( 'aioseo_posts' )
			->select( 'post_id', 'title' )
			->whereIn( 'post_id', array_map( 'intval', $ids ) )
			->orderBy( 'id' )
			->resetCache()
			->run()
			->result();

		$titles = array();
		foreach ( (array) $rows as $row ) {
			$id = (int) $row->post_id;
			$titles[ $id ] = $titles[ $id ] ?? (string) ( $row->title ?? '' );
		}
		self::$titles = $titles + array_fill_keys( $ids, '' );
	}

	/**
	 * Clear the grid title cache before another operation reads the products.
	 */
	public static function clear_titles(): void {
		self::$titles = array();
	}

	/**
	 * Read the raw override, preserving AIOSEO smart tags and an unset override.
	 *
	 * @param \WC_Product $product Product.
	 */
	public static function title( \WC_Product $product ): string {
		if ( $product->is_type( 'variation' ) ) {
			return '';
		}

		$post_id = $product->get_id();
		if ( get_current_user_id() && ! self::can_edit_post( $post_id ) ) {
			return '';
		}

		return self::$titles[ $post_id ] ?? (string) ( self::model( $post_id )->title ?? '' );
	}

	/**
	 * Authorize the initiating user before WooCommerce saves a mixed edit.
	 *
	 * @param \WC_Product          $product Product.
	 * @param mixed                 $value   New title.
	 * @param array<string, mixed>  $column  Column definition.
	 * @param int|null              $user_id Initiating user.
	 * @return callable
	 * @throws \RuntimeException When the edit is forbidden or cannot be saved.
	 */
	public static function prepare_title( \WC_Product $product, $value, array $column, ?int $user_id ): callable {
		$post_id       = $product->get_id();
		$current_user  = get_current_user_id();
		$user_id       = $user_id ?? $current_user;
		$can_edit_post = false;

		if ( $user_id ) {
			if ( $user_id !== $current_user ) {
				wp_set_current_user( $user_id );
			}
			try {
				$can_edit_post = self::can_edit_post( $post_id );
			} finally {
				if ( $user_id !== $current_user ) {
					wp_set_current_user( $current_user );
				}
			}
		}

		if ( $product->is_type( 'variation' ) || ! $can_edit_post ) {
			throw new \RuntimeException( 'forbidden:seo_title_aioseo' );
		}

		$title = sanitize_text_field( (string) $value );

		return static function ( \WC_Product $saved ) use ( $title ): void {
			$post_id = $saved->get_id();
			$post    = self::model( $post_id );
			if ( (string) ( $post->title ?? '' ) === $title ) {
				return;
			}

			if ( $post->exists() ) {
				// The AIOSEO model hydrates defaults even for unselected columns.
				foreach ( array_keys( $post->getColumns() ) as $field ) {
					if ( ! in_array( $field, array( 'id', 'post_id', 'title' ), true ) ) {
						unset( $post->{$field} );
					}
				}
			}
			$post->post_id = $post_id;
			$post->title   = '' === $title ? null : $title;
			$post->save();

			if ( (string) ( self::model( $post_id )->title ?? '' ) !== $title ) {
				throw new \RuntimeException( 'aioseo_title_save_failed' );
			}

			self::sync_localized_title( $post_id, $title );
			\aioseo()->meta->metaData->bustPostCache( $post_id );
			do_action( 'aioseo_insert_post', $post_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- AIOSEO uses its own hook for post revisions.
		};
	}

	/**
	 * Sync the localization mirror without overwriting differently cased custom fields.
	 *
	 * @param int    $post_id Product post ID.
	 * @param string $title   Saved title override.
	 */
	private static function sync_localized_title( int $post_id, string $title ): void {
		$mirror = '_aioseo_title';
		foreach ( (array) get_post_custom_keys( $post_id ) as $key ) {
			if ( $key !== $mirror && 0 === strcasecmp( $key, $mirror ) ) {
				return;
			}
		}
		update_post_meta( $post_id, $mirror, wp_slash( $title ) );
	}

	/**
	 * Match AIOSEO's permission check for its product-level SEO title editor.
	 *
	 * @param int $post_id Product post ID.
	 */
	private static function can_edit_post( int $post_id ): bool {
		return self::can_edit() && current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Load only fields involved in a title edit.
	 *
	 * @param int $post_id Product post ID.
	 */
	private static function model( int $post_id ): AioseoPost {
		return \aioseo()->core->db->start( 'aioseo_posts' )
			->select( 'id', 'title' )
			->where( 'post_id', $post_id )
			->limit( 1 )
			->resetCache()
			->run()
			->model( AioseoPost::class );
	}
}

