<?php
/**
 * Applies an operation list to one product snapshot.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Engine;

use LumoBulkEditorLite\Engine\Ops\ListOps;
use LumoBulkEditorLite\Engine\Ops\NumberOps;
use LumoBulkEditorLite\Engine\Ops\TextOps;

defined( 'ABSPATH' ) || exit;

/**
 * Pure: takes current values, returns new values or a skip reason. No writes.
 */
final class Applier {

	public const PRICE_FIELDS = array( 'regular_price', 'sale_price' );

	/**
	 * Field definitions: key => [type, applies_to, options, decimals].
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private $fields;

	/**
	 * Context: decimals, sale_conflict, features, vars.
	 *
	 * @var array<string, mixed>
	 */
	private $ctx;

	/**
	 * Constructor.
	 *
	 * @param array<string, array<string, mixed>> $fields Field definitions.
	 * @param array<string, mixed>                $ctx    Context.
	 */
	public function __construct( array $fields, array $ctx ) {
		$this->fields = $fields;
		$this->ctx    = array_merge(
			array(
				'decimals'      => 2,
				'sale_conflict' => 'skip',
				'features'      => array(),
			),
			$ctx
		);
	}

	/**
	 * Apply ops to a snapshot.
	 *
	 * @param array<string, mixed>             $snap Current values plus meta keys: _type, _frozen, _vars, _seq.
	 * @param array<int, array<string, mixed>> $ops  Operations.
	 * @return array{changes: array<string, mixed>, skip: string|null, error: string|null}
	 */
	public function apply( array $snap, array $ops ): array {
		$type    = (string) ( $snap['_type'] ?? 'simple' );
		$values  = $snap;
		$touched = array();
		$any_ok  = false;
		$applies = false;

		foreach ( $ops as $op ) {
			$field = (string) ( $op['field'] ?? '' );
			$code  = (string) ( $op['op'] ?? '' );
			$def   = $this->fields[ $field ] ?? null;

			if ( 'clear_sale' === $code || 'swap_regular_sale' === $code ) {
				$def = $this->fields['sale_price'] ?? array(
					'type'       => 'price',
					'applies_to' => array(),
				);
			}
			if ( null === $def ) {
				return $this->result( array(), null, 'unknown_field:' . $field );
			}
			if ( ! empty( $def['applies_to'] ) && ! in_array( $type, (array) $def['applies_to'], true ) ) {
				continue;
			}
			$applies = true;
			if ( ! empty( $def['read_only'] ) ) {
				return $this->result( array(), null, 'read_only:' . $field );
			}
			$is_price = 'price' === $def['type'] || 'clear_sale' === $code || 'swap_regular_sale' === $code;
			if ( $is_price && ! empty( $snap['_frozen'] ) ) {
				return $this->result( array(), 'frozen', null );
			}
			if ( ! empty( $op['guards']['skip_on_sale'] ) && '' !== (string) ( $snap['sale_price'] ?? '' ) ) {
				return $this->result( array(), 'on_sale_skip', null );
			}

			try {
				$new = $this->apply_one( $op, $def, $values, $snap );
			} catch ( EngineException $e ) {
				return $this->result( array(), null, $e->getMessage() );
			}
			if ( null === $new ) {
				continue;
			}
			$any_ok = true;
			foreach ( $new as $key => $val ) {
				$values[ $key ]  = $val;
				$touched[ $key ] = true;
			}

			$guard = $this->check_bounds( $op, $new );
			if ( $guard ) {
				return $this->result( array(), $guard, null );
			}
		}

		if ( ! $any_ok ) {
			return $this->result( array(), $applies ? 'empty_value' : 'type_not_applicable', null );
		}

		$guard = $this->check_prices( $values, $touched );
		if ( 'clear_sale' === $guard ) {
			foreach ( array( 'sale_price', 'sale_from', 'sale_to' ) as $key ) {
				$values[ $key ]  = '';
				$touched[ $key ] = true;
			}
			$guard = null;
		}
		if ( $guard ) {
			return $this->result( array(), $guard, null );
		}

		$changes = array();
		foreach ( array_keys( $touched ) as $key ) {
			if ( ! self::same( $snap[ $key ] ?? null, $values[ $key ] ) ) {
				$changes[ $key ] = $values[ $key ];
			}
		}
		if ( ! $changes ) {
			return $this->result( array(), 'unchanged', null );
		}
		return $this->result( $changes, null, null );
	}

	/**
	 * Apply one op, returning field => new value, or null to skip this op.
	 *
	 * @param array<string, mixed> $op     Operation.
	 * @param array<string, mixed> $def    Field definition.
	 * @param array<string, mixed> $values Current working values.
	 * @param array<string, mixed> $snap   Original snapshot.
	 * @return array<string, mixed>|null
	 * @throws EngineException On invalid ops.
	 */
	private function apply_one( array $op, array $def, array $values, array $snap ): ?array {
		$field = (string) $op['field'];
		$code  = (string) $op['op'];

		if ( 'clear_sale' === $code ) {
			return array(
				'sale_price' => '',
				'sale_from'  => '',
				'sale_to'    => '',
			);
		}
		if ( 'swap_regular_sale' === $code ) {
			$sale = (string) ( $values['sale_price'] ?? '' );
			if ( '' === $sale ) {
				return null;
			}
			return array(
				'regular_price' => $sale,
				'sale_price'    => (string) ( $values['regular_price'] ?? '' ),
			);
		}

		$current = $values[ $field ] ?? null;

		switch ( $def['type'] ) {
			case 'price':
			case 'number':
			case 'int':
				if ( ! in_array( $code, NumberOps::CODES, true ) ) {
					throw new EngineException( 'unknown_op:' . $code ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Error code, not output; Messages maps it to translated text.
				}
				$decimals = 'price' === $def['type'] ? (int) $this->ctx['decimals'] : (int) ( $def['decimals'] ?? ( 'int' === $def['type'] ? 0 : 4 ) );
				$new      = NumberOps::apply( $op, null === $current ? '' : (string) $current, $values, $decimals );
				if ( null === $new ) {
					return null;
				}
				if ( 'number' === $def['type'] && '' !== $new ) {
					$new = rtrim( rtrim( $new, '0' ), '.' );
				}
				return array( $field => $new );

			case 'text':
			case 'html':
				if ( ! in_array( $code, TextOps::CODES, true ) ) {
					throw new EngineException( 'unknown_op:' . $code ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Error code, not output; Messages maps it to translated text.
				}
				// Custom meta can contain placeholders owned by another plugin or feed.
				if ( 'set' === $code && 0 === strpos( $field, 'meta:' ) ) {
					return array( $field => (string) ( $op['value'] ?? '' ) );
				}
				return array( $field => TextOps::apply( $op, (string) $current, (array) ( $snap['_vars'] ?? array() ), (int) ( $snap['_seq'] ?? 1 ) ) );

			case 'enum':
			case 'bool':
				if ( 'set' !== $code ) {
					throw new EngineException( 'unknown_op:' . $code ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Error code, not output; Messages maps it to translated text.
				}
				$value = $op['value'] ?? '';
				if ( 'bool' === $def['type'] ) {
					return array( $field => (bool) filter_var( $value, FILTER_VALIDATE_BOOLEAN ) );
				}
				$value = (string) $value;
				if ( ! empty( $def['options'] ) && ! array_key_exists( $value, (array) $def['options'] ) ) {
					throw new EngineException( 'invalid_value' );
				}
				return array( $field => $value );

			case 'terms':
			case 'ids':
			case 'downloads':
				if ( ! in_array( $code, ListOps::LIST_CODES, true ) ) {
					throw new EngineException( 'unknown_op:' . $code ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Error code, not output; Messages maps it to translated text.
				}
				return array( $field => ListOps::apply_list( $op, is_array( $current ) ? $current : array() ) );

			case 'date':
				if ( ! in_array( $code, ListOps::DATE_CODES, true ) ) {
					throw new EngineException( 'unknown_op:' . $code ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Error code, not output; Messages maps it to translated text.
				}
				$new = ListOps::apply_date( $op, (string) $current );
				return null === $new ? null : array( $field => $new );

			case 'image':
				if ( 'clear' === $code ) {
					return array( $field => 0 );
				}
				if ( 'set' === $code ) {
					return array( $field => (int) ( $op['value'] ?? 0 ) );
				}
				if ( 'from_url' === $code ) {
					$url = trim( (string) ( $op['value'] ?? '' ) );
					if ( ! preg_match( '#^https?://#i', $url ) ) {
						throw new EngineException( 'invalid_url' );
					}
					return array( $field => 'url:' . $url );
				}
				throw new EngineException( 'unknown_op:' . $code ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Error code, not output; Messages maps it to translated text.
		}
		throw new EngineException( 'unknown_type' );
	}

	/**
	 * Per-op min/max guards (major units).
	 *
	 * @param array<string, mixed> $op  Operation.
	 * @param array<string, mixed> $new New values from this op.
	 */
	private function check_bounds( array $op, array $new ): ?string {
		$guards = isset( $op['guards'] ) && is_array( $op['guards'] ) ? $op['guards'] : array();
		foreach ( $new as $val ) {
			if ( ! is_string( $val ) || '' === $val || ! is_numeric( $val ) ) {
				continue;
			}
			if ( (float) $val < 0 ) {
				return 'negative_result';
			}
			if ( isset( $guards['min'] ) && '' !== (string) $guards['min'] && (float) $val < (float) Digits::to_number( (string) $guards['min'] ) ) {
				return 'below_floor';
			}
			if ( isset( $guards['max'] ) && '' !== (string) $guards['max'] && (float) $val > (float) Digits::to_number( (string) $guards['max'] ) ) {
				return 'above_cap';
			}
		}
		return null;
	}

	/**
	 * Regular/sale consistency.
	 *
	 * @param array<string, mixed> $values  Final values.
	 * @param array<string, bool>  $touched Touched fields.
	 * @return string|null Skip reason, 'clear_sale' to clear, or null.
	 */
	private function check_prices( array $values, array $touched ): ?string {
		if ( empty( $touched['regular_price'] ) && empty( $touched['sale_price'] ) ) {
			return null;
		}
		$regular = (string) ( $values['regular_price'] ?? '' );
		$sale    = (string) ( $values['sale_price'] ?? '' );
		if ( '' === $sale || '' === $regular ) {
			return null;
		}
		if ( (float) $sale >= (float) $regular ) {
			return 'clear_sale' === $this->ctx['sale_conflict'] ? 'clear_sale' : 'sale_not_below_regular';
		}
		return null;
	}

	/**
	 * Loose equality for stored values.
	 *
	 * @param mixed $a A.
	 * @param mixed $b B.
	 */
	public static function same( $a, $b ): bool {
		if ( is_array( $a ) || is_array( $b ) ) {
			return array_values( (array) $a ) == array_values( (array) $b ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Order-sensitive value comparison of mixed id lists.
		}
		if ( is_bool( $a ) || is_bool( $b ) ) {
			return (bool) $a === (bool) $b;
		}
		if ( is_numeric( $a ) && is_numeric( $b ) ) {
			return (float) $a === (float) $b;
		}
		return (string) $a === (string) $b;
	}

	/**
	 * Build a result.
	 *
	 * @param array<string, mixed> $changes Changes.
	 * @param string|null          $skip    Skip reason.
	 * @param string|null          $error   Error.
	 * @return array{changes: array<string, mixed>, skip: string|null, error: string|null}
	 */
	private function result( array $changes, ?string $skip, ?string $error ): array {
		return array(
			'changes' => $changes,
			'skip'    => $skip,
			'error'   => $error,
		);
	}
}
