<?php
/**
 * Custom term order: storage and the term-query filters that apply it.
 *
 * @package TOCP
 */

namespace TOCP;

use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Each term's position among its siblings is stored in term meta (tocp_order).
 * Term queries on ordered taxonomies that sort by name (WordPress's default) sort by it
 * instead, then by name for terms never ordered.
 *
 * SQL sorts by position, which is right for one level at a time. Lists that mix levels
 * (a post's categories, a flat list of every category) are then put into tree order in
 * PHP, so a child never sorts between top-level terms.
 */
final class TermOrder {

	public const META_KEY = 'tocp_order';

	/**
	 * Sort keys already worked out this request, by term ID.
	 *
	 * @var array<int, list<array{0: int, 1: string}>>
	 */
	private static array $keys = array();

	/**
	 * Hook the query filters and the parent-change cleanup.
	 */
	public static function register(): void {
		add_filter( 'terms_clauses', array( self::class, 'filter_clauses' ), 10, 3 );
		add_filter( 'get_terms', array( self::class, 'sort_tree' ), 10, 3 );
		add_action( 'edit_terms', array( self::class, 'forget_position_on_move' ), 10, 3 );
	}

	/**
	 * Save an order: each term's position in the list becomes its tocp_order (1-based).
	 * Callers pass siblings (same taxonomy and parent); validation lives in the caller.
	 * Only positions that changed are written, so moving one term among thousands is cheap.
	 *
	 * @param int[] $term_ids Term IDs in their new order.
	 */
	public static function set_order( array $term_ids ): void {
		$term_ids = array_map( 'intval', array_values( $term_ids ) );
		update_meta_cache( 'term', $term_ids ); // One query for every current position.
		foreach ( $term_ids as $index => $term_id ) {
			if ( (int) get_term_meta( $term_id, self::META_KEY, true ) !== $index + 1 ) {
				update_term_meta( $term_id, self::META_KEY, $index + 1 );
			}
		}
		self::$keys = array();
	}

	/**
	 * Whether a term query should use the custom order: every queried taxonomy is ordered,
	 * the query sorts by name, and no column sort was clicked on the terms admin screen.
	 *
	 * @param string[]             $taxonomies Taxonomies being queried.
	 * @param array<string, mixed> $args       Term query arguments.
	 */
	private static function applies( array $taxonomies, array $args ): bool {
		if ( ! $taxonomies || 'name' !== ( $args['orderby'] ?? '' ) ) {
			return false;
		}
		if ( array_diff( $taxonomies, Settings::ordered_taxonomies() ) ) {
			return false;
		}
		// On the Categories/Tags screen, a column the user clicked to sort by wins.
		$clicked = isset( $_GET['orderby'] ) && 'edit-tags.php' === ( $GLOBALS['pagenow'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only sort parameter.
		return ! ( is_admin() && $clicked );
	}

	/**
	 * Sort term queries by tocp_order.
	 *
	 * @param array<string, string> $clauses    SQL clauses for the term query.
	 * @param list<string>          $taxonomies Taxonomies being queried.
	 * @param array<string, mixed>  $args       Term query arguments.
	 * @return array<string, string>
	 */
	public static function filter_clauses( $clauses, $taxonomies, $args ) {
		if ( empty( $clauses['orderby'] ) || ! self::applies( (array) $taxonomies, (array) $args ) ) {
			return $clauses; // Count queries and the like have nothing to sort.
		}

		global $wpdb;
		$direction = 'DESC' === strtoupper( (string) ( $clauses['order'] ?? '' ) ) ? 'DESC' : 'ASC';

		$clauses['join'] .= $wpdb->prepare(
			" LEFT JOIN {$wpdb->termmeta} AS tocp_tm ON ( t.term_id = tocp_tm.term_id AND tocp_tm.meta_key = %s )",
			self::META_KEY
		);
		// Ordered terms first, by position; never-ordered terms after them, by name.
		// WP_Term_Query appends $clauses['order'] after this, so it applies to t.name.
		$clauses['orderby'] = "ORDER BY ( tocp_tm.meta_value IS NULL ), CAST( tocp_tm.meta_value AS SIGNED ) {$direction}, t.name";

		return $clauses;
	}

	/**
	 * Put a hierarchical result into tree order: by top-level position, then each child
	 * level's position, so terms from different levels never interleave.
	 *
	 * @param mixed                $terms      Query result.
	 * @param string[]|null        $taxonomies Taxonomies queried.
	 * @param array<string, mixed> $args       Term query arguments.
	 * @return mixed
	 */
	public static function sort_tree( $terms, $taxonomies, $args ) {
		if ( ! is_array( $terms ) || count( $terms ) < 2 || ! self::applies( (array) $taxonomies, (array) $args ) ) {
			return $terms;
		}
		if ( ! in_array( $args['fields'] ?? 'all', array( 'all', 'all_with_object_id' ), true ) ) {
			return $terms; // IDs and names alone carry no parent to sort by.
		}
		if ( ! array_filter( (array) $taxonomies, 'is_taxonomy_hierarchical' ) ) {
			return $terms;
		}
		foreach ( $terms as $term ) {
			if ( ! $term instanceof WP_Term ) {
				return $terms;
			}
		}

		$sorted = array_values( $terms );
		usort( $sorted, fn( WP_Term $a, WP_Term $b ) => self::compare( self::key( $a ), self::key( $b ) ) );
		if ( 'DESC' === strtoupper( (string) ( $args['order'] ?? 'ASC' ) ) ) {
			$sorted = array_reverse( $sorted );
		}
		return $sorted;
	}

	/**
	 * A term's sort key: one [position, name] pair per level, from the top level down.
	 *
	 * @param WP_Term $term Term.
	 * @return list<array{0: int, 1: string}>
	 */
	private static function key( WP_Term $term ): array {
		if ( isset( self::$keys[ $term->term_id ] ) ) {
			return self::$keys[ $term->term_id ];
		}
		$key = array();
		if ( $term->parent ) {
			$parent = get_term( $term->parent, $term->taxonomy );
			$key    = $parent instanceof WP_Term ? self::key( $parent ) : array();
		}
		$position = get_term_meta( $term->term_id, self::META_KEY, true );
		$key[]    = array( '' === $position ? PHP_INT_MAX : (int) $position, strtolower( $term->name ) );

		self::$keys[ $term->term_id ] = $key;
		return $key;
	}

	/**
	 * Compare two sort keys level by level; a parent sorts before its children.
	 *
	 * @param list<array{0: int, 1: string}> $a Key.
	 * @param list<array{0: int, 1: string}> $b Key.
	 */
	private static function compare( array $a, array $b ): int {
		$levels = min( count( $a ), count( $b ) );
		for ( $i = 0; $i < $levels; $i++ ) {
			$diff = $a[ $i ][0] <=> $b[ $i ][0];
			if ( 0 === $diff ) {
				$diff = strcmp( $a[ $i ][1], $b[ $i ][1] );
			}
			if ( 0 !== $diff ) {
				return $diff;
			}
		}
		return count( $a ) <=> count( $b );
	}

	/**
	 * A term moved to a new parent loses its old position, which belonged to its old siblings.
	 *
	 * @param int                  $term_id  Term ID.
	 * @param string               $taxonomy Taxonomy.
	 * @param array<string, mixed> $args     Update arguments.
	 */
	public static function forget_position_on_move( $term_id, $taxonomy, $args = array() ): void {
		if ( ! isset( $args['parent'] ) ) {
			return;
		}
		$term = get_term( (int) $term_id, (string) $taxonomy );
		if ( $term instanceof WP_Term && (int) $args['parent'] !== $term->parent ) {
			delete_term_meta( $term->term_id, self::META_KEY );
			self::$keys = array();
		}
	}
}
