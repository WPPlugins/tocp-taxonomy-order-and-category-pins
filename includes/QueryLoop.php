<?php
/**
 * Query Loop block: "Pinned posts first".
 *
 * @package TOCP
 */

namespace TOCP;

use WP_Block;

defined( 'ABSPATH' ) || exit;

/**
 * The block editor toggle (src/editor) stores query.tocpPins on the Query Loop block.
 * When it's on and the loop is filtered by a category, that category's pins lead the loop.
 * Loops that inherit the main query need nothing: the archive already has pins.
 */
final class QueryLoop {

	/**
	 * Hook the query-vars filter.
	 */
	public static function register(): void {
		add_filter( 'query_loop_block_query_vars', array( self::class, 'query_vars' ), 10, 3 );
	}

	/**
	 * Add tocp_pins when the block asks for pins.
	 *
	 * @param array<string, mixed> $query Query vars for WP_Query.
	 * @param WP_Block             $block The Post Template block inside the Query Loop.
	 * @param int                  $page  The loop's current page.
	 * @return array<string, mixed>
	 */
	public static function query_vars( $query, $block, $page = 1 ) {
		$settings = $block->context['query'] ?? array();
		if ( ! is_array( $settings ) || empty( $settings['tocpPins'] ) ) {
			return $query;
		}
		$term_id = self::category( $settings );
		if ( $term_id ) {
			$query['tocp_pins'] = $term_id;
			// The block pages with offset, which also holds the loop's own Offset setting.
			$query['tocp_first_page'] = (int) $page <= 1;
		}
		return $query;
	}

	/**
	 * The first category the loop is filtered by, in any of the formats the block has used.
	 *
	 * @param array<string, mixed> $settings The block's query attribute.
	 */
	private static function category( array $settings ): int {
		$tax = isset( $settings['taxQuery'] ) && is_array( $settings['taxQuery'] ) ? $settings['taxQuery'] : array();
		$ids = $tax['include']['category'] ?? $tax['category'] ?? $settings['categoryIds'] ?? array();
		$ids = is_array( $ids ) ? array_filter( array_map( 'intval', $ids ) ) : array();
		return $ids ? (int) reset( $ids ) : 0;
	}
}
