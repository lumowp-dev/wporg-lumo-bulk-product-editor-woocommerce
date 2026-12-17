<?php
/**
 * Evaluates and writes one product for a job.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Jobs;

use LumoBulkEditorLite\Columns\Access;
use LumoBulkEditorLite\Columns\Registry;
use LumoBulkEditorLite\Core\Features;
use LumoBulkEditorLite\Core\Settings;
use LumoBulkEditorLite\Engine\Applier;
use LumoBulkEditorLite\Storage\ChangeRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Shared by preview (no writes) and the runner (writes + history).
 */
final class Processor {

	/**
	 * Depth counter while the editor itself saves products (external tracking ignores these).
	 *
	 * @var int
	 */
	public static $writing = 0;

	/**
	 * Engine for a job.
	 *
	 * @var Applier
	 */
	private $applier;

	/**
	 * Job row.
	 *
	 * @var array<string, mixed>
	 */
	private $job;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $job Job row.
	 */
	public function __construct( array $job ) {
		$this->job     = $job;
		$this->applier = new Applier(
			Registry::engine_fields(),
			array(
				'decimals'      => wc_get_price_decimals(),
				'sale_conflict' => (string) Settings::get( 'safety', 'sale_conflict' ),
				'features'      => Features::all(),
			)
		);
	}

	/**
	 * Field keys an op list touches (plus cross-field sources).
	 *
	 * @param array<int, array<string, mixed>> $ops Ops.
	 * @return string[]
	 */
	public static function keys_for( array $ops ): array {
		$keys = array();
		foreach ( $ops as $op ) {
			$keys[] = (string) ( $op['field'] ?? '' );
			if ( 'copy_from_field' === ( $op['op'] ?? '' ) ) {
				$keys[] = (string) ( $op['value'] ?? '' );
			}
			if ( in_array( $op['op'] ?? '', array( 'clear_sale', 'swap_regular_sale' ), true ) ) {
				$keys = array_merge( $keys, array( 'regular_price', 'sale_price', 'sale_from', 'sale_to' ) );
			}
		}
		$keys = array_merge( $keys, array( 'cost', 'stock_quantity', 'weight' ) );
		return array_values( array_unique( array_filter( $keys, array( Registry::class, 'get' ) ) ) );
	}

	/**
	 * Evaluate a bulk item without writing.
	 *
	 * @param array<string, mixed> $item Item row.
	 * @return array{product: \WC_Product|null, before: array<string, mixed>, changes: array<string, mixed>, skip: string|null, error: string|null}
	 */
	public function evaluate( array $item ): array {
		$product = wc_get_product( (int) $item['product_id'] );
		$empty   = array(
			'product' => $product ? $product : null,
			'before'  => array(),
			'changes' => array(),
			'skip'    => null,
			'error'   => null,
		);
		if ( ! $product ) {
			$empty['error'] = 'not_found';
			return $empty;
		}
		$ops  = (array) ( $this->job['ops']['ops'] ?? array() );
		$snap = Access::snapshot( $product, self::keys_for( $ops ), (int) ( $item['seq'] ?? 1 ) );

		// Hook: lumobulk/engine/ops_for_product. Filter the ops applied to one product.
		$ops    = (array) apply_filters( 'lumobulk/engine/ops_for_product', $ops, $product, $this->job );
		$result = $this->applier->apply( $snap, $ops );

		// Hook: lumobulk/engine/skip_reason. Filter or add a skip reason for one product.
		$skip = apply_filters( 'lumobulk/engine/skip_reason', $result['skip'], $product, $result['changes'], $this->job );

		$before = array();
		foreach ( array_keys( $result['changes'] ) as $key ) {
			$before[ $key ] = $snap[ $key ] ?? null;
		}
		return array(
			'product' => $product,
			'before'  => $before,
			'changes' => $skip ? array() : $result['changes'],
			'skip'    => is_string( $skip ) && '' !== $skip ? $skip : null,
			'error'   => $result['error'],
		);
	}

	/**
	 * Write changes and record history.
	 *
	 * @param \WC_Product          $product            Product.
	 * @param array<string, mixed> $changes            Changes.
	 * @param string               $source             job|inline|revert|import|rates.
	 * @param bool                 $fast               Allow the fast path.
	 * @param array<string, array> $attribute_settings Historic parent attribute settings to restore.
	 * @return array<string, array{old: mixed, new: mixed}> Recorded diff.
	 * @throws \RuntimeException On write errors.
	 */
	public function write( \WC_Product $product, array $changes, string $source = 'job', bool $fast = false, array $attribute_settings = array() ): array {
		$job_id = (int) ( $this->job['id'] ?? 0 );
		$keys   = array_keys( $changes );
		$before = Access::read( $product, $keys );
		$before_settings = array();
		foreach ( $before as $key => $value ) {
			if ( 0 === strpos( $key, 'attr_' ) && $value ) {
				$before_settings[ $key ] = Access::attribute_settings( $product, $key );
			}
		}

		// Hook: lumobulk/engine/value_before_write. Filter each value right before it is written.
		foreach ( $changes as $key => $value ) {
			$changes[ $key ] = apply_filters( 'lumobulk/engine/value_before_write', $value, $key, $product, $this->job );
		}

		++self::$writing;
		try {
			if ( $fast && FastWriter::supports( $product, $changes ) ) {
				FastWriter::write( $product, $changes );
				$product = wc_get_product( $product->get_id() );
			} else {
				$after_cbs = Access::apply( $product, $changes, (int) ( $this->job['user_id'] ?? get_current_user_id() ), $attribute_settings );
				$product->save();
				foreach ( $after_cbs as $cb ) {
					$cb( $product );
				}
				if ( $after_cbs ) {
					$product = wc_get_product( $product->get_id() );
				}
			}
		} finally {
			--self::$writing;
		}

		$after = $product ? Access::read( $product, $keys ) : $changes;
		$diff  = array();
		$rows  = array();
		foreach ( $keys as $key ) {
			if ( Applier::same( $before[ $key ] ?? null, $after[ $key ] ?? null ) ) {
				continue;
			}
			$diff[ $key ] = array(
				'old' => $before[ $key ] ?? null,
				'new' => $after[ $key ] ?? null,
			);
			$row          = array(
				'job_id'     => $job_id,
				'product_id' => $product ? $product->get_id() : 0,
				'parent_id'  => $product ? $product->get_parent_id() : 0,
				'field_key'  => $key,
				'old_value'  => $before[ $key ] ?? null,
				'new_value'  => $after[ $key ] ?? null,
				'source'     => $source,
			);
			if ( $product && array() === $row['new_value'] && ! empty( $before_settings[ $key ] ) && null === Access::attribute_settings( $product, $key ) ) {
				$row['old_attribute_settings'] = $before_settings[ $key ];
			}
			$rows[] = $row;
		}
		ChangeRepository::insert_many( $rows );

		// Hook: lumobulk/product/written. Fires after a product is written by the editor.
		do_action( 'lumobulk/product/written', $product, $diff, $this->job );

		return $diff;
	}

	/**
	 * Run one bulk item end to end.
	 *
	 * @param array<string, mixed> $item Item row.
	 * @param bool                 $fast Allow the fast path.
	 * @return array{status: int, message: string, parent: int}
	 */
	public function run_bulk_item( array $item, bool $fast ): array {
		$eval = $this->evaluate( $item );
		if ( $eval['error'] ) {
			return array(
				'status'  => 2,
				'message' => (string) $eval['error'],
				'parent'  => (int) $item['parent_id'],
			);
		}
		if ( $eval['skip'] || ! $eval['changes'] ) {
			return array(
				'status'  => 3,
				'message' => (string) ( $eval['skip'] ?? 'unchanged' ),
				'parent'  => (int) $item['parent_id'],
			);
		}
		$this->write( $eval['product'], $eval['changes'], 'job', $fast );
		return array(
			'status'  => 1,
			'message' => '',
			'parent'  => (int) $item['parent_id'],
		);
	}

	/**
	 * Job accessor.
	 *
	 * @return array<string, mixed>
	 */
	public function job(): array {
		return $this->job;
	}
}
