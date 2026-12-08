<?php
/**
 * Turns a validated filter into prepared SQL.
 *
 * @package LumoBulkEditorLite
 */

namespace LumoBulkEditorLite\Query;

use LumoBulkEditorLite\Columns\Registry;
use LumoBulkEditorLite\Engine\Digits;
use LumoBulkEditorLite\Engine\EngineException;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Every fragment is built with $wpdb->prepare() from whitelisted fields.

/**
 * Products and variations; variations inherit taxonomy and status from their parent.
 */
final class Builder {

	/**
	 * Clean filter.
	 *
	 * @var array<string, mixed>
	 */
	private $filter;

	/**
	 * Read meta through joins instead of per-row subqueries (count only: joins can repeat rows).
	 *
	 * @var bool
	 */
	private $join_meta = false;

	/**
	 * Joined meta keys: meta_key => alias.
	 *
	 * @var array<string, string>
	 */
	private $meta_joins = array();

	/**
	 * Meta-backed columns: key => [meta_key, true value for bools].
	 *
	 * @var array<string, array{0: string, 1?: string}>
	 */
	private const META = array(
		'regular_price'     => array( '_regular_price' ),
		'sale_price'        => array( '_sale_price' ),
		'sale_from'         => array( '_sale_price_dates_from' ),
		'sale_to'           => array( '_sale_price_dates_to' ),
		'weight'            => array( '_weight' ),
		'length'            => array( '_length' ),
		'width'             => array( '_width' ),
		'height'            => array( '_height' ),
		'manage_stock'      => array( '_manage_stock', 'yes' ),
		'backorders'        => array( '_backorders' ),
		'low_stock_amount'  => array( '_low_stock_amount' ),
		'tax_status'        => array( '_tax_status' ),
		'tax_class'         => array( '_tax_class' ),
		'sold_individually' => array( '_sold_individually', 'yes' ),
		'virtual'           => array( '_virtual', 'yes' ),
		'downloadable'      => array( '_downloadable', 'yes' ),
		'download_limit'    => array( '_download_limit' ),
		'download_expiry'   => array( '_download_expiry' ),
		'purchase_note'     => array( '_purchase_note' ),
		'image'             => array( '_thumbnail_id' ),
		'price_freeze'      => array( '_lumobulk_price_freeze', '1' ),
	);

	/**
	 * Post columns.
	 *
	 * @var array<string, string>
	 */
	private const POST = array(
		'id'                => 'p.ID',
		'name'              => 'p.post_title',
		'slug'              => 'p.post_name',
		'description'       => 'p.post_content',
		'short_description' => 'p.post_excerpt',
		'menu_order'        => 'p.menu_order',
		'date_created'      => 'p.post_date',
		'date_modified'     => 'p.post_modified',
		'status'            => "IF(p.post_type = 'product_variation', pp.post_status, p.post_status)",
		'sku'               => 'l.sku',
		'price'             => 'l.min_price',
		'stock_quantity'    => 'l.stock_quantity',
		'stock_status'      => 'l.stock_status',
	);

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $filter Raw filter.
	 * @throws EngineException On invalid filters.
	 */
	public function __construct( array $filter ) {
		$this->filter = FilterValidator::clean( $filter, self::fields() );
	}

	/**
	 * The cleaned filter.
	 *
	 * @return array<string, mixed>
	 */
	public function filter(): array {
		return $this->filter;
	}

	/**
	 * Filterable fields.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function fields(): array {
		$out = array();
		foreach ( Registry::all() as $key => $col ) {
			if ( ! empty( $col['filterable'] ) ) {
				$out[ $key ] = array( 'type' => $col['type'] );
			}
		}
		$out['_problem'] = array( 'type' => 'preset' );
		return $out;
	}

	/**
	 * FROM and JOIN clause.
	 */
	private function from(): string {
		global $wpdb;
		return "FROM {$wpdb->posts} p
			LEFT JOIN {$wpdb->posts} pp ON pp.ID = p.post_parent AND p.post_type = 'product_variation'
			LEFT JOIN {$wpdb->prefix}wc_product_meta_lookup l ON l.product_id = p.ID";
	}

	/**
	 * Full WHERE clause.
	 */
	public function where(): string {
		global $wpdb;
		$f        = $this->filter;
		$statuses = "'" . implode( "','", array_map( 'esc_sql', $f['statuses'] ) ) . "'";
		$parts    = array();

		$types = array(
			'parents'    => "p.post_type = 'product'",
			'variations' => "p.post_type = 'product_variation'",
			'both'       => "p.post_type IN ('product','product_variation')",
		);
		$parts[] = $types[ $f['scope'] ];
		$parts[] = "( (p.post_type = 'product' AND p.post_status IN ({$statuses})) OR (p.post_type = 'product_variation' AND p.post_status IN ('publish','private') AND pp.post_status IN ({$statuses})) )";

		if ( $f['exclude_ids'] ) {
			$in      = implode( ',', $f['exclude_ids'] );
			$parts[] = "p.ID NOT IN ({$in}) AND p.post_parent NOT IN ({$in})";
		}
		if ( $f['include_ids'] ) {
			$in      = implode( ',', $f['include_ids'] );
			$parts[] = "(p.ID IN ({$in}) OR p.post_parent IN ({$in}))";
		}
		if ( '' !== $f['search'] ) {
			$parts[] = $this->search_sql( $f['search'] );
		}
		$group = $this->group_sql( $f );
		if ( '' !== $group ) {
			$parts[] = $group;
		}

		// Hook: lumobulk/query/sql_parts. Filter WHERE parts before they are joined.
		$parts = (array) apply_filters( 'lumobulk/query/sql_parts', $parts, $f, $wpdb );
		return 'WHERE ' . implode( ' AND ', $parts );
	}

	/**
	 * Page of rows by keyset (ID) or by a sort column with offset.
	 *
	 * @param int    $after  Last ID (keyset).
	 * @param int    $limit  Limit.
	 * @param string $sort   Sort column key.
	 * @param string $dir    asc|desc.
	 * @param int    $offset Offset when sorting.
	 * @return array<int, array{id:int,parent:int,type:string}>
	 */
	public function rows( int $after, int $limit, string $sort = '', string $dir = 'asc', int $offset = 0 ): array {
		global $wpdb;
		$limit = max( 1, min( 5000, $limit ) );
		$dir   = 'desc' === strtolower( $dir ) ? 'DESC' : 'ASC';
		$where = $this->where();
		if ( '' !== $sort && 'id' !== $sort ) {
			$expr = $this->sort_expr( $sort );
			$sql  = $wpdb->prepare( "SELECT p.ID, p.post_parent, p.post_type {$this->from()} {$where} ORDER BY {$expr} {$dir}, p.ID ASC LIMIT %d OFFSET %d", $limit, max( 0, $offset ) );
		} elseif ( 'DESC' === $dir && '' !== $sort ) {
			$sql = $wpdb->prepare( "SELECT p.ID, p.post_parent, p.post_type {$this->from()} {$where} ORDER BY p.ID DESC LIMIT %d OFFSET %d", $limit, max( 0, $offset ) );
		} else {
			$sql = $wpdb->prepare( "SELECT p.ID, p.post_parent, p.post_type {$this->from()} {$where} AND p.ID > %d ORDER BY p.ID ASC LIMIT %d", $after, $limit );
		}
		$rows = (array) $wpdb->get_results( $sql, ARRAY_A );
		return array_map(
			static function ( $r ) {
				return array(
					'id'     => (int) $r['ID'],
					'parent' => 'product_variation' === $r['post_type'] ? (int) $r['post_parent'] : 0,
					'type'   => (string) $r['post_type'],
				);
			},
			$rows
		);
	}

	/**
	 * Counts by kind.
	 *
	 * @return array{parents:int,variations:int,total:int}
	 */
	public function count(): array {
		global $wpdb;
		$key    = 'count_' . md5( wp_json_encode( $this->filter ) . '|' . (string) wp_cache_get_last_changed( 'posts' ) );
		$cached = wp_cache_get( $key, 'lumobulk' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$this->join_meta  = true;
		$this->meta_joins = array();
		$where            = $this->where();
		$from             = $this->from();
		foreach ( $this->meta_joins as $meta_key => $alias ) {
			$from .= $wpdb->prepare( " LEFT JOIN {$wpdb->postmeta} {$alias} ON {$alias}.post_id = p.ID AND {$alias}.meta_key = %s", $meta_key );
		}
		$counter          = $this->meta_joins ? 'COUNT(DISTINCT p.ID)' : 'COUNT(*)';
		$this->join_meta  = false;
		$this->meta_joins = array();
		$rows             = (array) $wpdb->get_results( "SELECT p.post_type, {$counter} AS n {$from} {$where} GROUP BY p.post_type", ARRAY_A );
		$out  = array(
			'parents'    => 0,
			'variations' => 0,
			'total'      => 0,
		);
		foreach ( $rows as $r ) {
			if ( 'product_variation' === $r['post_type'] ) {
				$out['variations'] = (int) $r['n'];
			} else {
				$out['parents'] = (int) $r['n'];
			}
		}
		$out['total'] = $out['parents'] + $out['variations'];
		wp_cache_set( $key, $out, 'lumobulk', 300 );
		return $out;
	}

	/**
	 * Iterate every matching row in keyset batches.
	 *
	 * @param callable $callback Receives an array of rows.
	 * @param int      $batch    Batch size.
	 */
	public function each( callable $callback, int $batch = 1000 ): void {
		$after = 0;
		do {
			$rows = $this->rows( $after, $batch );
			if ( ! $rows ) {
				break;
			}
			$callback( $rows );
			$after = (int) end( $rows )['id'];
		} while ( count( $rows ) === $batch );
	}

	/**
	 * Sort expression.
	 *
	 * @param string $sort Key.
	 */
	private function sort_expr( string $sort ): string {
		if ( isset( self::POST[ $sort ] ) ) {
			return in_array( $sort, array( 'price', 'stock_quantity', 'menu_order' ), true ) ? 'CAST(' . self::POST[ $sort ] . ' AS DECIMAL(20,6))' : self::POST[ $sort ];
		}
		if ( isset( self::META[ $sort ] ) ) {
			return 'CAST(' . $this->meta_expr( self::META[ $sort ][0] ) . ' AS DECIMAL(20,6))';
		}
		return 'p.ID';
	}

	/**
	 * Search box SQL.
	 *
	 * @param string $search Search text.
	 */
	private function search_sql( string $search ): string {
		global $wpdb;
		$search = Digits::normalize( $search );
		if ( false !== strpos( $search, ',' ) ) {
			$list = array_filter( array_map( 'trim', explode( ',', $search ) ) );
			$ph   = implode( ',', array_fill( 0, count( $list ), '%s' ) );
			$ids  = array_filter( array_map( 'intval', $list ) );
			$sql  = $wpdb->prepare( "l.sku IN ({$ph})", $list );
			if ( $ids ) {
				$sql .= ' OR p.ID IN (' . implode( ',', $ids ) . ')';
			}
			return '(' . $sql . ')';
		}
		$like = '%' . $wpdb->esc_like( $search ) . '%';
		$sql  = $wpdb->prepare( '(p.post_title LIKE %s OR l.sku LIKE %s OR pp.post_title LIKE %s', $like, $like, $like );
		if ( ctype_digit( $search ) ) {
			$sql .= $wpdb->prepare( ' OR p.ID = %d', (int) $search );
		}
		$sql .= $wpdb->prepare( " OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} gm WHERE gm.post_id = p.ID AND gm.meta_key = '_global_unique_id' AND gm.meta_value = %s)", $search );
		return $sql . ')';
	}

	/**
	 * Group SQL.
	 *
	 * @param array<string, mixed> $g Group.
	 */
	private function group_sql( array $g ): string {
		$parts = array();
		foreach ( $g['rules'] as $rule ) {
			$sql = isset( $rule['group'] ) ? $this->group_sql( $rule['group'] ) : $this->rule_sql( $rule );
			if ( '' !== $sql ) {
				$parts[] = '(' . $sql . ')';
			}
		}
		if ( ! $parts ) {
			return '';
		}
		$sql = implode( 'any' === $g['match'] ? ' OR ' : ' AND ', $parts );
		return ! empty( $g['not'] ) ? 'NOT (' . $sql . ')' : $sql;
	}

	/**
	 * Owner id: the parent for variations, the product itself otherwise.
	 */
	private function owner(): string {
		return "IF(p.post_type = 'product_variation', p.post_parent, p.ID)";
	}

	/**
	 * Meta value subquery.
	 *
	 * @param string $meta_key Meta key.
	 * @param string $object   Object id expression.
	 */
	private function meta_expr( string $meta_key, string $object = 'p.ID' ): string {
		global $wpdb;
		if ( $this->join_meta && 'p.ID' === $object ) {
			if ( ! isset( $this->meta_joins[ $meta_key ] ) ) {
				$this->meta_joins[ $meta_key ] = 'mj' . count( $this->meta_joins );
			}
			return $this->meta_joins[ $meta_key ] . '.meta_value';
		}
		return $wpdb->prepare( "(SELECT m.meta_value FROM {$wpdb->postmeta} m WHERE m.post_id = {$object} AND m.meta_key = %s LIMIT 1)", $meta_key );
	}

	/**
	 * Term exists subquery.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param int[]  $ids      Term ids (empty = any term).
	 * @param string $object   Object id expression.
	 */
	private function term_exists( string $taxonomy, array $ids, string $object ): string {
		global $wpdb;
		$sql = $wpdb->prepare( "EXISTS (SELECT 1 FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tr.object_id = {$object} AND tt.taxonomy = %s", $taxonomy );
		if ( $ids ) {
			$sql .= ' AND tt.term_id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ')';
		}
		return $sql . ')';
	}

	/**
	 * One rule.
	 *
	 * @param array<string, mixed> $r Rule.
	 * @throws EngineException On unsupported fields.
	 */
	private function rule_sql( array $r ): string {
		$field = (string) $r['field'];
		$col   = Registry::get( $field );

		if ( '_problem' === $field ) {
			return Presets::sql( (string) $r['value'], $this );
		}
		if ( $col && isset( $col['filter_sql'] ) && is_callable( $col['filter_sql'] ) ) {
			return (string) call_user_func( $col['filter_sql'], $r, $this );
		}
		if ( ! $col ) {
			throw new EngineException( 'filter_unknown_field:' . $field ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Error code, not output; Messages maps it to translated text.
		}

		switch ( $col['source'] ) {
			case 'taxonomy':
				return $this->terms_sql( (string) $col['taxonomy'], $r, $this->owner() );
			case 'attribute':
				return $this->attribute_sql( (string) $col['taxonomy'], $r );
		}

		if ( 'type' === $field ) {
			return $this->type_sql( $r );
		}
		if ( 'featured' === $field ) {
			$exists = $this->term_exists( 'product_visibility', $this->visibility_ids( array( 'featured' ) ), $this->owner() );
			return $this->truthy( $r['value'] ) ? $exists : 'NOT ' . $exists;
		}
		if ( 'catalog_visibility' === $field ) {
			return $this->visibility_sql( $r );
		}
		if ( 'shipping_class' === $field ) {
			$ids = array_map( 'intval', (array) $r['value'] );
			$has = $this->term_exists( 'product_shipping_class', array_filter( $ids ), 'p.ID' );
			return 'not_in' === $r['op'] ? 'NOT ' . $has : $has;
		}
		if ( 'reviews_allowed' === $field ) {
			return $this->truthy( $r['value'] ) ? "p.comment_status = 'open'" : "p.comment_status <> 'open'";
		}

		if ( isset( self::POST[ $field ] ) ) {
			return $this->compare( self::POST[ $field ], (string) $col['type'], $r, false );
		}
		if ( isset( self::META[ $field ] ) ) {
			$def = self::META[ $field ];
			if ( 'bool' === $col['type'] ) {
				$expr = $this->meta_expr( $def[0] );
				return $this->truthy( $r['value'] ) ? $expr . " = '" . esc_sql( $def[1] ?? 'yes' ) . "'" : '(' . $expr . ' IS NULL OR ' . $expr . " <> '" . esc_sql( $def[1] ?? 'yes' ) . "')";
			}
			return $this->compare( $this->meta_expr( $def[0] ), (string) $col['type'], $r, in_array( $field, array( 'sale_from', 'sale_to' ), true ) );
		}
		if ( 'meta' === $col['source'] && '' !== $col['meta_key'] ) {
			$expr = $this->meta_expr( (string) $col['meta_key'] );
			if ( 'bool' === $col['type'] ) {
				return $this->truthy( $r['value'] ) ? "({$expr} IN ('1','yes','on','true'))" : "({$expr} IS NULL OR {$expr} NOT IN ('1','yes','on','true'))";
			}
			return $this->compare( $expr, (string) $col['type'], $r, false );
		}
		throw new EngineException( 'filter_unsupported_field:' . $field ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Error code, not output; Messages maps it to translated text.
	}

	/**
	 * Compare an expression by kind.
	 *
	 * @param string               $expr      SQL expression.
	 * @param string               $type      Column type.
	 * @param array<string, mixed> $r         Rule.
	 * @param bool                 $timestamp Whether the stored value is a unix timestamp.
	 * @throws EngineException On invalid values.
	 */
	public function compare( string $expr, string $type, array $r, bool $timestamp = false ): string {
		global $wpdb;
		$kind  = FilterValidator::kind( $type );
		$op    = (string) $r['op'];
		$value = $r['value'];
		$empty = "({$expr} IS NULL OR {$expr} = '' OR {$expr} = '0')";
		if ( 'text' === $kind || 'number' === $kind ) {
			$empty = "({$expr} IS NULL OR {$expr} = '')";
		}
		if ( 'empty' === $op ) {
			return $empty;
		}
		if ( 'not_empty' === $op ) {
			return 'NOT ' . $empty;
		}

		switch ( $kind ) {
			case 'text':
				$v = (string) $value;
				switch ( $op ) {
					case 'contains':
						return $wpdb->prepare( "{$expr} LIKE %s", '%' . $wpdb->esc_like( $v ) . '%' );
					case 'not_contains':
						return $wpdb->prepare( "({$expr} IS NULL OR {$expr} NOT LIKE %s)", '%' . $wpdb->esc_like( $v ) . '%' );
					case 'equals':
						return $wpdb->prepare( "{$expr} = %s", $v );
					case 'starts':
						return $wpdb->prepare( "{$expr} LIKE %s", $wpdb->esc_like( $v ) . '%' );
					case 'ends':
						return $wpdb->prepare( "{$expr} LIKE %s", '%' . $wpdb->esc_like( $v ) );
				}
				break;
			case 'number':
				$num = "CAST({$expr} AS DECIMAL(20,6))";
				if ( 'between' === $op ) {
					$pair = is_array( $value ) ? array_values( $value ) : explode( ',', (string) $value );
					$a    = Digits::to_number( (string) ( $pair[0] ?? '' ) );
					$b    = Digits::to_number( (string) ( $pair[1] ?? '' ) );
					if ( null === $a || null === $b ) {
						throw new EngineException( 'filter_bad_value' );
					}
					return $wpdb->prepare( "({$expr} <> '' AND {$num} BETWEEN %f AND %f)", (float) min( $a, $b ), (float) max( $a, $b ) );
				}
				$n = Digits::to_number( (string) $value );
				if ( null === $n ) {
					throw new EngineException( 'filter_bad_value' );
				}
				$map = array(
					'eq'  => '=',
					'ne'  => '<>',
					'gt'  => '>',
					'gte' => '>=',
					'lt'  => '<',
					'lte' => '<=',
				);
				return $wpdb->prepare( "({$expr} IS NOT NULL AND {$expr} <> '' AND {$num} {$map[ $op ]} %f)", (float) $n );
			case 'enum':
				$vals = is_array( $value ) ? $value : explode( ',', (string) $value );
				$vals = array_map( 'strval', $vals );
				if ( ! $vals ) {
					return '1=1';
				}
				$ph  = implode( ',', array_fill( 0, count( $vals ), '%s' ) );
				$sql = $wpdb->prepare( "{$expr} IN ({$ph})", $vals );
				return 'not_in' === $op ? "({$expr} IS NULL OR NOT ({$sql}))" : $sql;
			case 'bool':
				return $this->truthy( $value ) ? "{$expr} IN ('1','yes')" : "({$expr} IS NULL OR {$expr} NOT IN ('1','yes'))";
			case 'date':
				$d = $timestamp ? "FROM_UNIXTIME({$expr})" : $expr;
				if ( 'last_days' === $op ) {
					return $wpdb->prepare( "{$d} >= %s", gmdate( 'Y-m-d H:i:s', time() - max( 0, (int) $value ) * DAY_IN_SECONDS ) );
				}
				$pair = is_array( $value ) ? array_values( $value ) : explode( ',', (string) $value );
				foreach ( $pair as $p ) {
					if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', trim( (string) $p ) ) ) {
						throw new EngineException( 'filter_bad_value' );
					}
				}
				if ( 'before' === $op ) {
					return $wpdb->prepare( "{$d} < %s", trim( (string) $pair[0] ) . ' 00:00:00' );
				}
				if ( 'after' === $op ) {
					return $wpdb->prepare( "{$d} > %s", trim( (string) $pair[0] ) . ' 23:59:59' );
				}
				return $wpdb->prepare( "{$d} BETWEEN %s AND %s", trim( (string) $pair[0] ) . ' 00:00:00', trim( (string) ( $pair[1] ?? $pair[0] ) ) . ' 23:59:59' );
			case 'image':
				return 'NOT ' . $empty;
		}
		throw new EngineException( 'filter_bad_operator:' . $op ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Error code, not output; Messages maps it to translated text.
	}

	/**
	 * Terms rule on an object.
	 *
	 * @param string               $taxonomy Taxonomy.
	 * @param array<string, mixed> $r        Rule.
	 * @param string               $object   Object id expression.
	 */
	private function terms_sql( string $taxonomy, array $r, string $object ): string {
		$ids = array_values( array_filter( array_map( 'intval', (array) $r['value'] ) ) );
		if ( ! empty( $r['children'] ) && $ids && is_taxonomy_hierarchical( $taxonomy ) ) {
			foreach ( $ids as $id ) {
				$kids = get_term_children( $id, $taxonomy );
				if ( is_array( $kids ) ) {
					$ids = array_merge( $ids, array_map( 'intval', $kids ) );
				}
			}
			$ids = array_values( array_unique( $ids ) );
		}
		switch ( $r['op'] ) {
			case 'empty':
				return 'NOT ' . $this->term_exists( $taxonomy, array(), $object );
			case 'not_empty':
				return $this->term_exists( $taxonomy, array(), $object );
			case 'not_in':
				return $ids ? 'NOT ' . $this->term_exists( $taxonomy, $ids, $object ) : '1=1';
			case 'all':
				$parts = array();
				foreach ( $ids as $id ) {
					$parts[] = $this->term_exists( $taxonomy, array( $id ), $object );
				}
				return $parts ? implode( ' AND ', $parts ) : '1=1';
			default:
				return $ids ? $this->term_exists( $taxonomy, $ids, $object ) : '1=0';
		}
	}

	/**
	 * Attribute rule: products by term, variations by their own slug or "any" plus parent term.
	 *
	 * @param string               $taxonomy Attribute taxonomy.
	 * @param array<string, mixed> $r        Rule.
	 */
	private function attribute_sql( string $taxonomy, array $r ): string {
		global $wpdb;
		$product = $this->terms_sql( $taxonomy, $r, 'p.ID' );
		$ids     = array_values( array_filter( array_map( 'intval', (array) $r['value'] ) ) );
		$slugs   = array();
		foreach ( $ids as $id ) {
			$t = get_term( $id, $taxonomy );
			if ( $t instanceof \WP_Term ) {
				$slugs[] = $t->slug;
			}
		}
		$meta = $this->meta_expr( 'attribute_' . $taxonomy );
		switch ( $r['op'] ) {
			case 'empty':
				$var = "({$meta} IS NULL OR {$meta} = '')";
				break;
			case 'not_empty':
				$var = "({$meta} IS NOT NULL AND {$meta} <> '')";
				break;
			default:
				if ( ! $slugs ) {
					$var = '1=0';
					break;
				}
				$ph  = implode( ',', array_fill( 0, count( $slugs ), '%s' ) );
				$in  = $wpdb->prepare( "{$meta} IN ({$ph})", $slugs );
				$any = "(({$meta} IS NULL OR {$meta} = '') AND " . $this->terms_sql( $taxonomy, $r, 'p.post_parent' ) . ')';
				$var = 'not_in' === $r['op'] ? "NOT ({$in})" : "({$in} OR {$any})";
		}
		return "((p.post_type = 'product' AND {$product}) OR (p.post_type = 'product_variation' AND {$var}))";
	}

	/**
	 * Product type rule.
	 *
	 * @param array<string, mixed> $r Rule.
	 */
	private function type_sql( array $r ): string {
		global $wpdb;
		$vals   = array_map( 'strval', is_array( $r['value'] ) ? $r['value'] : explode( ',', (string) $r['value'] ) );
		$parts  = array();
		$others = array_values( array_diff( $vals, array( 'variation' ) ) );
		if ( in_array( 'variation', $vals, true ) ) {
			$parts[] = "p.post_type = 'product_variation'";
		}
		if ( $others ) {
			$ph      = implode( ',', array_fill( 0, count( $others ), '%s' ) );
			$parts[] = $wpdb->prepare( "(p.post_type = 'product' AND EXISTS (SELECT 1 FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tr.object_id = p.ID AND tt.taxonomy = 'product_type' AND t.slug IN ({$ph})))", $others );
		}
		$sql = $parts ? '(' . implode( ' OR ', $parts ) . ')' : '1=0';
		return 'not_in' === $r['op'] ? 'NOT ' . $sql : $sql;
	}

	/**
	 * Catalog visibility rule.
	 *
	 * @param array<string, mixed> $r Rule.
	 */
	private function visibility_sql( array $r ): string {
		$cat    = $this->term_exists( 'product_visibility', $this->visibility_ids( array( 'exclude-from-catalog' ) ), $this->owner() );
		$search = $this->term_exists( 'product_visibility', $this->visibility_ids( array( 'exclude-from-search' ) ), $this->owner() );
		$map    = array(
			'visible' => "(NOT {$cat} AND NOT {$search})",
			'catalog' => "(NOT {$cat} AND {$search})",
			'search'  => "({$cat} AND NOT {$search})",
			'hidden'  => "({$cat} AND {$search})",
		);
		$parts  = array();
		foreach ( (array) ( is_array( $r['value'] ) ? $r['value'] : explode( ',', (string) $r['value'] ) ) as $v ) {
			if ( isset( $map[ $v ] ) ) {
				$parts[] = $map[ $v ];
			}
		}
		$sql = $parts ? '(' . implode( ' OR ', $parts ) . ')' : '1=1';
		return 'not_in' === $r['op'] ? 'NOT ' . $sql : $sql;
	}

	/**
	 * Term ids of product_visibility terms.
	 *
	 * @param string[] $slugs Slugs.
	 * @return int[]
	 */
	private function visibility_ids( array $slugs ): array {
		$ids = array();
		foreach ( $slugs as $slug ) {
			$t = get_term_by( 'slug', $slug, 'product_visibility' );
			$ids[] = $t ? (int) $t->term_id : -1;
		}
		return $ids;
	}

	/**
	 * Truthy rule value.
	 *
	 * @param mixed $v Value.
	 */
	private function truthy( $v ): bool {
		return (bool) filter_var( $v, FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * Public helpers for presets and compat filter callbacks.
	 *
	 * @param string $meta_key Meta key.
	 */
	public function meta( string $meta_key ): string {
		return $this->meta_expr( $meta_key );
	}

	/**
	 * Term exists helper for presets.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param int[]  $ids      Ids.
	 * @param bool   $owner    Use the owner id.
	 */
	public function has_term( string $taxonomy, array $ids, bool $owner = true ): string {
		return $this->term_exists( $taxonomy, $ids, $owner ? $this->owner() : 'p.ID' );
	}
}
