<?php
/**
 * REST: the post field the editor saves pins through, and the Pinned Posts screen's endpoints.
 *
 * @package TOCP
 */

namespace TOCP\Rest;

use TOCP\Pins;
use WP_Error;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * - Post field tocp_pinned_in: IDs of the post's categories it is pinned to. Saved with the post.
 * - GET  /tocp-taxonomy-order-and-category-pins/v1/pins  Every category with pins, and its pinned posts.
 * - POST /tocp-taxonomy-order-and-category-pins/v1/pins  Set a category's pins: reorder, unpin or pin.
 */
final class PinsController {

	public const FIELD = 'tocp_pinned_in';

	/**
	 * Longest list any pin request may send.
	 */
	private const MAX_ITEMS = 100;

	/**
	 * Hook registration.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	/**
	 * Register the field and routes.
	 */
	public static function register_routes(): void {
		register_rest_field(
			'post',
			self::FIELD,
			array(
				'get_callback'    => array( self::class, 'get_field' ),
				'update_callback' => array( self::class, 'update_field' ),
				'schema'          => array(
					'description' => __( 'IDs of the categories this post is pinned to the top of. Writing it replaces the whole set: categories left out are unpinned, and categories the post is not in are ignored. Needs the "pin posts" permission.', 'tocp-taxonomy-order-and-category-pins' ),
					'type'        => 'array',
					'items'       => array( 'type' => 'integer' ),
					'maxItems'    => self::MAX_ITEMS,
					'context'     => array( 'edit' ),
				),
			)
		);

		register_rest_route(
			TermOrderController::NAMESPACE,
			'/pins',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( self::class, 'get_pins' ),
					'permission_callback' => array( self::class, 'can_pin' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( self::class, 'save_pins' ),
					'permission_callback' => array( self::class, 'can_pin' ),
					'args'                => array(
						'term'     => array(
							'description' => __( 'Category ID whose pins to set.', 'tocp-taxonomy-order-and-category-pins' ),
							'type'        => 'integer',
							'required'    => true,
						),
						'posts'    => array(
							'description' => __( 'Post IDs to pin, in order, top first. Replaces the category\'s pins: an empty list unpins all. Each post must be in the category.', 'tocp-taxonomy-order-and-category-pins' ),
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'maxItems'    => self::MAX_ITEMS,
							'required'    => true,
						),
						'expected' => array(
							'description' => __( 'The pins you last read for this category, in order. If given and the pins have changed since, nothing is saved and a 409 error returns the current pins.', 'tocp-taxonomy-order-and-category-pins' ),
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'maxItems'    => self::MAX_ITEMS,
						),
					),
				),
			)
		);
	}

	/**
	 * The user must be allowed to pin.
	 *
	 * @return true|WP_Error
	 */
	public static function can_pin() {
		if ( current_user_can( Pins::CAP ) ) {
			return true;
		}
		return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to pin posts.', 'tocp-taxonomy-order-and-category-pins' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * The post's categories it is pinned to.
	 *
	 * @param array<string, mixed> $post Post data being prepared.
	 * @return list<int>
	 */
	public static function get_field( $post ): array {
		return Pins::pinned_in( (int) $post['id'] );
	}

	/**
	 * Pin or unpin the post in each of its categories to match $value.
	 * IDs of categories the post isn't in are ignored.
	 *
	 * @param mixed   $value Category IDs to be pinned to.
	 * @param WP_Post $post  The saved post.
	 * @return true|WP_Error
	 */
	public static function update_field( $value, $post ) {
		if ( ! current_user_can( Pins::CAP ) ) {
			return new WP_Error( 'rest_cannot_pin', __( 'Sorry, you are not allowed to pin posts.', 'tocp-taxonomy-order-and-category-pins' ), array( 'status' => rest_authorization_required_code() ) );
		}
		Pins::set_post_pins( $post->ID, array_map( 'intval', (array) $value ) );
		return true;
	}

	/**
	 * The posts in $post_ids the current user can read, in the same order.
	 *
	 * @param int[] $post_ids Post IDs.
	 * @return list<int>
	 */
	private static function readable( array $post_ids ): array {
		return array_values( array_filter( $post_ids, fn( $id ) => current_user_can( 'read_post', $id ) ) );
	}

	/**
	 * Every category that has pins the user can read, with those pinned posts in order.
	 * Pinned posts the user can't read are left out entirely.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_pins() {
		$terms  = get_terms(
			array(
				'taxonomy'   => Pins::TAXONOMIES,
				'hide_empty' => false,
				'meta_key'   => Pins::META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only terms with pins.
			)
		);
		$groups = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$posts = array();
			foreach ( self::readable( Pins::get( $term->term_id ) ) as $post_id ) {
				$post = get_post( $post_id );
				if ( ! $post instanceof WP_Post ) {
					continue;
				}
				$title   = html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
				$posts[] = array(
					'id'      => $post->ID,
					'title'   => '' !== trim( $title ) ? $title : __( '(no title)', 'tocp-taxonomy-order-and-category-pins' ),
					'status'  => $post->post_status,
					'link'    => (string) get_edit_post_link( $post->ID, 'raw' ),
					'canEdit' => current_user_can( 'edit_post', $post->ID ),
				);
			}
			if ( ! $posts ) {
				continue;
			}
			$groups[] = array(
				'term'  => array(
					'id'   => $term->term_id,
					'name' => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
				),
				'posts' => $posts,
			);
		}
		return rest_ensure_response( $groups );
	}

	/**
	 * Set a category's pins: reorder, unpin, or pin.
	 *
	 * - If `expected` is sent and the stored pins differ from it, nothing is saved (409),
	 *   so a screen opened earlier can't undo pins made since.
	 * - Every post must be a post in this category that the user can read.
	 * - Adding or removing a pin needs permission to edit that post. Reordering doesn't.
	 * - Pins the user can't read are never sent to them, so they stay pinned in their places.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_pins( WP_REST_Request $request ) {
		$term_id = (int) $request['term'];
		$term    = get_term( $term_id );
		if ( ! $term instanceof \WP_Term || ! in_array( $term->taxonomy, Pins::TAXONOMIES, true ) ) {
			return new WP_Error( 'tocp_bad_term', __( 'That category does not exist.', 'tocp-taxonomy-order-and-category-pins' ), array( 'status' => 400 ) );
		}

		$stored  = Pins::get( $term_id );
		$current = self::readable( $stored );
		if ( null !== $request['expected'] && array_map( 'intval', (array) $request['expected'] ) !== $current ) {
			return new WP_Error(
				'tocp_pins_stale',
				__( 'Someone changed these pins while you had them open. The list has been refreshed; your last change was not saved.', 'tocp-taxonomy-order-and-category-pins' ),
				array(
					'status' => 409,
					'pins'   => $current,
				)
			);
		}

		$posts = array_values( array_unique( array_map( 'intval', (array) $request['posts'] ) ) );
		foreach ( $posts as $post_id ) {
			if ( 'post' !== get_post_type( $post_id ) || ! current_user_can( 'read_post', $post_id ) || ! has_term( $term_id, $term->taxonomy, $post_id ) ) {
				return new WP_Error(
					'tocp_not_in_category',
					/* translators: 1: post ID, 2: category name. */
					sprintf( __( 'Post %1$d is not in %2$s, so it cannot be pinned there.', 'tocp-taxonomy-order-and-category-pins' ), $post_id, $term->name ),
					array( 'status' => 400 )
				);
			}
		}

		foreach ( array_merge( array_diff( $posts, $current ), array_diff( $current, $posts ) ) as $post_id ) {
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				return new WP_Error(
					'tocp_cannot_edit_post',
					/* translators: %d: post ID. */
					sprintf( __( 'Sorry, you are not allowed to pin or unpin post %d.', 'tocp-taxonomy-order-and-category-pins' ), $post_id ),
					array( 'status' => rest_authorization_required_code() )
				);
			}
		}

		// Fill the readable slots with the new list; hidden pins keep their slots.
		$queue  = $posts;
		$merged = array();
		foreach ( $stored as $post_id ) {
			if ( ! in_array( $post_id, $current, true ) ) {
				$merged[] = $post_id;
			} elseif ( $queue ) {
				$merged[] = array_shift( $queue );
			}
		}
		Pins::set( $term_id, array_merge( $merged, $queue ) );
		return rest_ensure_response( array( 'pins' => self::readable( Pins::get( $term_id ) ) ) );
	}
}
