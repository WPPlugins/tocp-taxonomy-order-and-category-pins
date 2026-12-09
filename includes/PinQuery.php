<?php
/**
 * Puts pinned posts first in post queries.
 *
 * @package TOCP
 */

namespace TOCP;

use WP_Post;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Which queries get pins, set with the tocp_pins query var:
 *
 * - Category archive main query: on by default. Set tocp_pins => false in pre_get_posts to turn off.
 *   Search, date, tag and author views that also filter by a category are left alone.
 * - Any other WP_Query: off by default. tocp_pins => true pins from the queried category;
 *   tocp_pins => <term ID> pins from that term.
 *
 * The decision is made late in pre_get_posts (priority PREPARE_PRIORITY), so themes can set
 * tocp_pins at the default priority. "Page 1" is paged <= 1 with no offset, unless the query
 * says otherwise with tocp_first_page (the Query Loop block does, since it uses offset to page).
 *
 * Like core sticky posts, pinned posts sit above the normal results on page 1, so page 1
 * holds up to posts_per_page + the number of pins. Unlike sticky posts, pinned posts are
 * left out of the normal results on every page, so they never show twice.
 *
 * Queries with suppress_filters (get_posts() by default) are left alone, because WordPress
 * skips the the_posts filter for them.
 */
final class PinQuery {

	/**
	 * Query var holding the term a query pins from, resolved in pre_get_posts.
	 */
	private const TERM_VAR = 'tocp_pin_term';

	/**
	 * Late enough that themes and plugins setting tocp_pins in pre_get_posts run first.
	 */
	private const PREPARE_PRIORITY = 9999;

	/**
	 * Hook the query filters.
	 */
	public static function register(): void {
		add_action( 'pre_get_posts', array( self::class, 'prepare' ), self::PREPARE_PRIORITY );
		add_filter( 'the_posts', array( self::class, 'add_pins' ), 10, 2 );
	}

	/**
	 * Work out which term the query pins from, and keep its pins out of the normal results.
	 *
	 * @param WP_Query $query Query.
	 */
	public static function prepare( $query ): void {
		$query->set( self::TERM_VAR, 0 );
		$term_id = self::pin_term( $query );
		if ( ! $term_id ) {
			return;
		}
		$pins = Pins::get( $term_id );
		if ( ! $pins ) {
			return;
		}
		$query->set( self::TERM_VAR, $term_id );
		$query->set( 'post__not_in', array_merge( (array) $query->get( 'post__not_in' ), $pins ) );
	}

	/**
	 * The term whose pins this query shows, or 0 for none.
	 *
	 * @param WP_Query $query Query.
	 */
	private static function pin_term( WP_Query $query ): int {
		$setting = $query->get( 'tocp_pins', null );

		$whole_posts = in_array( (string) $query->get( 'fields' ), array( '', 'all' ), true );
		if ( $query->get( 'suppress_filters' ) || false === $setting || ! $whole_posts ) {
			return 0;
		}

		if ( null === $setting || '' === $setting ) {
			// Not asked for: only the front-end category archive gets pins.
			$is_archive = $query->is_main_query() && $query->is_category() && ! is_admin()
				&& ! $query->is_feed() && ! $query->is_search() && ! $query->is_date()
				&& ! $query->is_tag() && ! $query->is_tax() && ! $query->is_author();
			return $is_archive ? self::queried_term( $query ) : 0;
		}

		if ( true === $setting || 'true' === $setting ) {
			return self::queried_term( $query );
		}

		$term = get_term( (int) $setting );
		return $term instanceof \WP_Term && in_array( $term->taxonomy, Pins::TAXONOMIES, true ) ? $term->term_id : 0;
	}

	/**
	 * The query's category, if it is a single-category query.
	 *
	 * @param WP_Query $query Query.
	 */
	private static function queried_term( WP_Query $query ): int {
		if ( ! $query->is_category() ) {
			return 0;
		}
		$term = $query->get_queried_object();
		return $term instanceof \WP_Term && in_array( $term->taxonomy, Pins::TAXONOMIES, true ) ? $term->term_id : 0;
	}

	/**
	 * On page 1, put the pinned posts above the results, in pin order.
	 *
	 * @param WP_Post[] $posts Query results.
	 * @param WP_Query  $query Query.
	 * @return WP_Post[]
	 */
	public static function add_pins( $posts, $query ) {
		$term_id = (int) $query->get( self::TERM_VAR );
		if ( ! $term_id || ! self::is_first_page( $query ) ) {
			return $posts;
		}
		$term = get_term( $term_id );
		if ( ! $term instanceof \WP_Term ) {
			return $posts;
		}

		$pins = Pins::get( $term_id );
		// Only posts of the right type that are still in the term, and that the visitor may
		// read (published, or private to those allowed), are shown.
		$pinned = get_posts(
			array(
				'post__in'         => $pins,
				'orderby'          => 'post__in',
				'post_type'        => $query->get( 'post_type' ) ? $query->get( 'post_type' ) : 'post',
				// Private posts only for logged-in users core lets read them (perm readable).
				'post_status'      => is_user_logged_in() ? array( 'publish', 'private' ) : 'publish',
				'perm'             => 'readable',
				'posts_per_page'   => count( $pins ),
				'tax_query'        => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Limited to a handful of pinned IDs.
					array(
						'taxonomy' => $term->taxonomy,
						'terms'    => $term_id,
					),
				),
				// Let other plugins filter this fetch (a language plugin, say), as core does for
				// sticky posts. tocp_pins => false keeps this plugin's own hooks out of it.
				'suppress_filters' => false,
				'tocp_pins'        => false,
				'no_found_rows'    => true,
			)
		);

		// Drop pinned posts from the normal results too, in case other code undid post__not_in.
		$pinned_ids = wp_list_pluck( $pinned, 'ID' );
		$rest       = array_filter( $posts, fn( $post ) => ! in_array( (int) $post->ID, $pinned_ids, true ) );

		return array_merge( $pinned, array_values( $rest ) );
	}

	/**
	 * Whether the query is showing its first page.
	 *
	 * @param WP_Query $query Query.
	 */
	private static function is_first_page( WP_Query $query ): bool {
		$first = $query->get( 'tocp_first_page', null );
		if ( null !== $first && '' !== $first ) {
			return (bool) $first;
		}
		return (int) $query->get( 'paged' ) <= 1 && (int) $query->get( 'offset' ) <= 0;
	}
}
