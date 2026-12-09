<?php
/**
 * Pinned posts: storage, permission and cleanup.
 *
 * @package TOCP
 */

namespace TOCP;

defined( 'ABSPATH' ) || exit;

/**
 * Each term keeps an ordered list of pinned post IDs in term meta (tocp_pins).
 * Who may pin comes from the "Who can pin posts" setting, checked as tocp_pin_posts.
 */
final class Pins {

	public const META_KEY = 'tocp_pins';
	public const CAP      = 'tocp_pin_posts';

	/**
	 * Taxonomies whose archives show pinned posts first.
	 */
	public const TAXONOMIES = array( 'category' );

	/**
	 * Hook the capability and cleanup.
	 */
	public static function register(): void {
		add_filter( 'user_has_cap', array( self::class, 'grant_cap' ), 10, 4 );
		add_action( 'set_object_terms', array( self::class, 'unpin_from_removed_terms' ), 10, 6 );
		add_action( 'deleted_term_relationships', array( self::class, 'unpin_from_deleted_relationships' ), 10, 3 );
		add_action( 'before_delete_post', array( self::class, 'unpin_deleted_post' ) );
	}

	/**
	 * Pinned post IDs for a term, in pin order.
	 *
	 * @param int $term_id Term ID.
	 * @return list<int>
	 */
	public static function get( int $term_id ): array {
		$pins = get_term_meta( $term_id, self::META_KEY, true );
		return is_array( $pins ) ? array_values( array_filter( array_map( 'intval', $pins ) ) ) : array();
	}

	/**
	 * Replace a term's pins. An empty list removes the meta.
	 *
	 * When the pins change, the posts that moved in or out get their WordPress caches cleared
	 * (clean_post_cache, which page-cache plugins often listen to), and tocp_pins_changed fires.
	 *
	 * @param int   $term_id  Term ID.
	 * @param int[] $post_ids Post IDs in pin order.
	 */
	public static function set( int $term_id, array $post_ids ): void {
		$post_ids = array_values( array_unique( array_filter( array_map( 'intval', $post_ids ), fn( $id ) => $id > 0 ) ) );
		$old      = self::get( $term_id );
		if ( $post_ids === $old ) {
			return;
		}
		if ( $post_ids ) {
			update_term_meta( $term_id, self::META_KEY, $post_ids );
		} else {
			delete_term_meta( $term_id, self::META_KEY );
		}

		foreach ( array_unique( array_merge( array_diff( $post_ids, $old ), array_diff( $old, $post_ids ) ) ) as $changed ) {
			clean_post_cache( $changed );
		}

		/**
		 * Fires after a term's pinned posts change. Use it to clear page caches.
		 *
		 * @param int       $term_id  Term ID.
		 * @param list<int> $post_ids Pinned post IDs now, in order.
		 * @param list<int> $old      Pinned post IDs before.
		 */
		do_action( 'tocp_pins_changed', $term_id, $post_ids, $old );
	}

	/**
	 * Pin a post to the top of a term, above earlier pins.
	 *
	 * @param int $term_id Term ID.
	 * @param int $post_id Post ID.
	 */
	public static function pin( int $term_id, int $post_id ): void {
		self::set( $term_id, array_merge( array( $post_id ), self::get( $term_id ) ) );
	}

	/**
	 * Unpin a post from a term.
	 *
	 * @param int $term_id Term ID.
	 * @param int $post_id Post ID.
	 */
	public static function unpin( int $term_id, int $post_id ): void {
		$pins = self::get( $term_id );
		if ( in_array( $post_id, $pins, true ) ) {
			self::set( $term_id, array_diff( $pins, array( $post_id ) ) );
		}
	}

	/**
	 * IDs of the post's terms in pinnable taxonomies.
	 *
	 * @param int $post_id Post ID.
	 * @return list<int>
	 */
	public static function post_terms( int $post_id ): array {
		$terms = wp_get_object_terms( $post_id, self::TAXONOMIES, array( 'fields' => 'ids' ) );
		return is_array( $terms ) ? array_map( 'intval', $terms ) : array();
	}

	/**
	 * IDs of the post's terms it is pinned to.
	 *
	 * @param int $post_id Post ID.
	 * @return list<int>
	 */
	public static function pinned_in( int $post_id ): array {
		return array_values(
			array_filter(
				self::post_terms( $post_id ),
				fn( $term_id ) => in_array( $post_id, self::get( $term_id ), true )
			)
		);
	}

	/**
	 * Pin the post in exactly the given terms, among the terms it belongs to.
	 * Terms the post isn't in are ignored. Newly pinned posts go above earlier pins.
	 *
	 * @param int   $post_id  Post ID.
	 * @param int[] $term_ids Term IDs the post should be pinned to.
	 */
	public static function set_post_pins( int $post_id, array $term_ids ): void {
		$pinned = self::pinned_in( $post_id );
		foreach ( self::post_terms( $post_id ) as $term_id ) {
			$want = in_array( $term_id, $term_ids, true );
			$have = in_array( $term_id, $pinned, true );
			if ( $want && ! $have ) {
				self::pin( $term_id, $post_id );
			} elseif ( ! $want && $have ) {
				self::unpin( $term_id, $post_id );
			}
		}
	}

	/**
	 * Grant tocp_pin_posts to administrators and to the roles chosen in settings.
	 *
	 * @param array<string, bool> $allcaps The user's capabilities.
	 * @param string[]            $caps    Primitive capabilities being checked.
	 * @param mixed[]             $args    Requested capability and arguments.
	 * @param \WP_User            $user    The user.
	 * @return array<string, bool>
	 */
	public static function grant_cap( $allcaps, $caps, $args, $user ) {
		if ( in_array( self::CAP, $caps, true ) ) {
			$allcaps[ self::CAP ] = ! empty( $allcaps['manage_options'] )
				|| (bool) array_intersect( $user->roles, Settings::pin_roles() );
		}
		return $allcaps;
	}

	/**
	 * When a post leaves a term, it stops being pinned there.
	 *
	 * @param int     $object_id  Post ID.
	 * @param mixed[] $terms      New terms (unused).
	 * @param int[]   $tt_ids     New term taxonomy IDs.
	 * @param string  $taxonomy   Taxonomy.
	 * @param bool    $append     Whether terms were appended (unused).
	 * @param int[]   $old_tt_ids Previous term taxonomy IDs.
	 */
	public static function unpin_from_removed_terms( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ): void {
		if ( ! in_array( $taxonomy, self::TAXONOMIES, true ) ) {
			return;
		}
		foreach ( array_diff( array_map( 'intval', $old_tt_ids ), array_map( 'intval', $tt_ids ) ) as $tt_id ) {
			$term = get_term_by( 'term_taxonomy_id', $tt_id, $taxonomy );
			if ( $term instanceof \WP_Term ) {
				self::unpin( $term->term_id, (int) $object_id );
			}
		}
	}

	/**
	 * Same as above for wp_remove_object_terms(), which fires its own hook.
	 *
	 * @param int    $object_id Post ID.
	 * @param int[]  $tt_ids    Removed term taxonomy IDs.
	 * @param string $taxonomy  Taxonomy.
	 */
	public static function unpin_from_deleted_relationships( $object_id, $tt_ids, $taxonomy ): void {
		self::unpin_from_removed_terms( $object_id, array(), array(), $taxonomy, false, (array) $tt_ids );
	}

	/**
	 * A deleted post is unpinned everywhere it was pinned.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function unpin_deleted_post( $post_id ): void {
		$terms = wp_get_object_terms( (int) $post_id, self::TAXONOMIES, array( 'fields' => 'ids' ) );
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term_id ) {
				self::unpin( (int) $term_id, (int) $post_id );
			}
		}
	}
}
