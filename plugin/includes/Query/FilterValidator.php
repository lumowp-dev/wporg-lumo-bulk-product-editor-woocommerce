<?php
/**
 * Filter DSL validation.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Query;

use LumoBulkEditorLite\Engine\EngineException;

defined( 'ABSPATH' ) || exit;

/**
 * Whitelists fields and operators, limits depth and size, and cleans values.
 */
final class FilterValidator {

	public const MAX_DEPTH = 3;
	public const MAX_RULES = 30;

	/**
	 * Operators per value kind.
	 *
	 * @return array<string, string[]>
	 */
	public static function operators(): array {
		return array(
			'text'   => array( 'contains', 'not_contains', 'equals', 'starts', 'ends', 'empty', 'not_empty' ),
			'number' => array( 'eq', 'ne', 'gt', 'gte', 'lt', 'lte', 'between', 'empty', 'not_empty' ),
			'terms'  => array( 'in', 'not_in', 'all', 'empty', 'not_empty' ),
			'enum'   => array( 'in', 'not_in' ),
			'bool'   => array( 'is' ),
			'date'   => array( 'before', 'after', 'between', 'last_days', 'empty', 'not_empty' ),
			'image'  => array( 'empty', 'not_empty' ),
			'preset' => array( 'is' ),
		);
	}

	/**
	 * Value kind for a column type.
	 *
	 * @param string $type Column type.
	 */
	public static function kind( string $type ): string {
		$map = array(
			'text'   => 'text',
			'html'   => 'text',
			'price'  => 'number',
			'number' => 'number',
			'int'    => 'number',
			'terms'  => 'terms',
			'enum'   => 'enum',
			'bool'   => 'bool',
			'date'   => 'date',
			'image'  => 'image',
		);
		return $map[ $type ] ?? 'text';
	}

	/**
	 * Validate and clean a filter.
	 *
	 * @param array<string, mixed>                $filter  Filter.
	 * @param array<string, array<string, mixed>> $fields  Filterable fields: key => [type].
	 * @param bool                                $regex   Whether regex is allowed.
	 * @return array<string, mixed>
	 * @throws EngineException On invalid filters.
	 */
	public static function clean( array $filter, array $fields, bool $regex = false ): array {
		$count = 0;
		$group = self::group( $filter, $fields, $regex, 1, $count );

		$group['exclude_ids'] = array_values( array_filter( array_map( 'intval', (array) ( $filter['exclude_ids'] ?? array() ) ) ) );
		$group['include_ids'] = array_values( array_filter( array_map( 'intval', (array) ( $filter['include_ids'] ?? array() ) ) ) );
		$scope                = (string) ( $filter['scope'] ?? 'both' );
		$group['scope']       = in_array( $scope, array( 'parents', 'variations', 'both' ), true ) ? $scope : 'both';
		$statuses             = array_intersect( array_map( 'strval', (array) ( $filter['statuses'] ?? array( 'publish', 'draft', 'pending', 'private' ) ) ), array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ) );
		$group['statuses']    = $statuses ? array_values( $statuses ) : array( 'publish' );
		$group['search']      = isset( $filter['search'] ) ? mb_substr( trim( (string) $filter['search'] ), 0, 200 ) : '';
		return $group;
	}

	/**
	 * Clean a group recursively.
	 *
	 * @param array<string, mixed>                $g      Group.
	 * @param array<string, array<string, mixed>> $fields Fields.
	 * @param bool                                $regex  Regex allowed.
	 * @param int                                 $depth  Depth.
	 * @param int                                 $count  Rule counter.
	 * @return array<string, mixed>
	 * @throws EngineException On invalid filters.
	 */
	private static function group( array $g, array $fields, bool $regex, int $depth, int &$count ): array {
		if ( $depth > self::MAX_DEPTH ) {
			throw new EngineException( 'filter_too_deep' );
		}
		$out = array(
			'match' => 'any' === ( $g['match'] ?? 'all' ) ? 'any' : 'all',
			'not'   => ! empty( $g['not'] ),
			'rules' => array(),
		);
		foreach ( (array) ( $g['rules'] ?? array() ) as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}
			if ( isset( $rule['group'] ) && is_array( $rule['group'] ) ) {
				$out['rules'][] = array( 'group' => self::group( $rule['group'], $fields, $regex, $depth + 1, $count ) );
				continue;
			}
			if ( ++$count > self::MAX_RULES ) {
				throw new EngineException( 'filter_too_many_rules' );
			}
			$out['rules'][] = self::rule( $rule, $fields, $regex );
		}
		return $out;
	}

	/**
	 * Clean one rule.
	 *
	 * @param array<string, mixed>                $rule   Rule.
	 * @param array<string, array<string, mixed>> $fields Fields.
	 * @param bool                                $regex  Regex allowed.
	 * @return array<string, mixed>
	 * @throws EngineException On invalid rules.
	 */
	private static function rule( array $rule, array $fields, bool $regex ): array {
		$field = (string) ( $rule['field'] ?? '' );
		$op    = (string) ( $rule['op'] ?? '' );
		if ( ! isset( $fields[ $field ] ) ) {
			throw new EngineException( 'filter_unknown_field:' . $field ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Error code, not output; Messages maps it to translated text.
		}
		$kind = '_problem' === $field ? 'preset' : self::kind( (string) $fields[ $field ]['type'] );
		if ( ! in_array( $op, self::operators()[ $kind ], true ) ) {
			throw new EngineException( 'filter_bad_operator:' . $op ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Error code, not output; Messages maps it to translated text.
		}
		unset( $regex );
		$value = $rule['value'] ?? '';
		if ( is_array( $value ) ) {
			$value = array_slice(
				array_map(
					static function ( $v ) {
						return is_scalar( $v ) ? ( is_int( $v ) ? $v : mb_substr( (string) $v, 0, 200 ) ) : '';
					},
					$value
				),
				0,
				500
			);
		} else {
			$value = is_scalar( $value ) ? mb_substr( (string) $value, 0, 500 ) : '';
		}
		return array(
			'field'    => $field,
			'op'       => $op,
			'value'    => $value,
			'children' => ! empty( $rule['children'] ),
		);
	}
}
