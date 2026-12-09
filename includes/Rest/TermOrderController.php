<?php
/**
 * REST endpoints used by the Order screen.
 *
 * @package TOCP
 */

namespace TOCP\Rest;

use TOCP\Settings;
use TOCP\TermOrder;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * GET  /tocp-taxonomy-order-and-category-pins/v1/terms        One parent's children, in their current order.
 * POST /tocp-taxonomy-order-and-category-pins/v1/terms/order  Save a new order for one parent's children.
 *
 * Both work on one set of siblings at a time, so large taxonomies never load in full.
 */
final class TermOrderController {

	public const NAMESPACE = 'tocp-taxonomy-order-and-category-pins/v1';

	/**
	 * Hook route registration.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	/**
	 * Register the routes.
	 */
	public static function register_routes(): void {
		$common = array(
			'taxonomy' => array(
				'description' => __( 'Taxonomy name, such as category. Ordering must be turned on for it in Settings.', 'tocp-taxonomy-order-and-category-pins' ),
				'type'        => 'string',
				'required'    => true,
			),
			'parent'   => array(
				'description' => __( 'Parent term ID whose children to list or order; 0 for the top level.', 'tocp-taxonomy-order-and-category-pins' ),
				'type'        => 'integer',
				'minimum'     => 0,
				'default'     => 0,
			),
		);

		register_rest_route(
			self::NAMESPACE,
			'/terms',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'get_terms' ),
				'permission_callback' => array( self::class, 'can_order' ),
				'args'                => $common,
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/terms/order',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'save_order' ),
				'permission_callback' => array( self::class, 'can_order' ),
				'args'                => $common + array(
					'order' => array(
						'description' => __( 'Every child term ID of the parent, in the new order. The list must hold exactly the current children.', 'tocp-taxonomy-order-and-category-pins' ),
						'type'        => 'array',
						'items'       => array( 'type' => 'integer' ),
						'required'    => true,
					),
				),
			)
		);
	}

	/**
	 * The taxonomy must have ordering turned on, and the user must be able to edit its terms.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function can_order( WP_REST_Request $request ) {
		$taxonomy = get_taxonomy( (string) $request['taxonomy'] );
		if ( ! $taxonomy || ! in_array( $taxonomy->name, Settings::ordered_taxonomies(), true ) ) {
			return new WP_Error( 'tocp_not_ordered', __( 'Custom order is turned off for this list. Turn it on in Settings, TOCP.', 'tocp-taxonomy-order-and-category-pins' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( $taxonomy->cap->edit_terms ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to reorder this list.', 'tocp-taxonomy-order-and-category-pins' ), array( 'status' => rest_authorization_required_code() ) );
		}
		return true;
	}

	/**
	 * List one parent's children, with the parent's ancestors for the breadcrumb.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_terms( WP_REST_Request $request ) {
		$taxonomy  = (string) $request['taxonomy'];
		$parent_id = (int) $request['parent'];
		$error     = self::check_parent( $taxonomy, $parent_id );
		if ( $error ) {
			return $error;
		}

		$hierarchy = is_taxonomy_hierarchical( $taxonomy ) ? _get_term_hierarchy( $taxonomy ) : array();
		$items     = array();
		foreach ( self::children( $taxonomy, $parent_id ) as $term ) {
			$items[] = array(
				'id'          => $term->term_id,
				'name'        => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
				'count'       => $term->count,
				'hasChildren' => ! empty( $hierarchy[ $term->term_id ] ),
			);
		}

		$ancestors = array();
		if ( $parent_id ) {
			foreach ( array_reverse( array_merge( array( $parent_id ), get_ancestors( $parent_id, $taxonomy, 'taxonomy' ) ) ) as $id ) {
				$term        = get_term( $id, $taxonomy );
				$ancestors[] = array(
					'id'   => $id,
					'name' => $term instanceof \WP_Term ? html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) : '',
				);
			}
		}

		return rest_ensure_response(
			array(
				'items'     => $items,
				'ancestors' => $ancestors,
			)
		);
	}

	/**
	 * Save a new order. The list must hold exactly the parent's current children,
	 * so a stale screen can't drop or misplace terms someone else added or moved.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_order( WP_REST_Request $request ) {
		$taxonomy  = (string) $request['taxonomy'];
		$parent_id = (int) $request['parent'];
		$error     = self::check_parent( $taxonomy, $parent_id );
		if ( $error ) {
			return $error;
		}

		$order   = array_map( 'intval', (array) $request['order'] );
		$current = wp_list_pluck( self::children( $taxonomy, $parent_id ), 'term_id' );
		$sorted  = $order;
		sort( $sorted );
		sort( $current );
		if ( $sorted !== $current ) {
			return new WP_Error( 'tocp_order_stale', __( 'An item was added or removed here while you had this list open. The list has been refreshed; your last change was not saved.', 'tocp-taxonomy-order-and-category-pins' ), array( 'status' => 409 ) );
		}

		TermOrder::set_order( $order );
		return rest_ensure_response( array( 'saved' => true ) );
	}

	/**
	 * A non-zero parent must be a term in the same taxonomy.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @param int    $parent_id Parent term ID, or 0 for top level.
	 */
	private static function check_parent( string $taxonomy, int $parent_id ): ?WP_Error {
		if ( 0 === $parent_id ) {
			return null;
		}
		$term = get_term( $parent_id, $taxonomy );
		if ( ! $term instanceof \WP_Term || ! is_taxonomy_hierarchical( $taxonomy ) ) {
			return new WP_Error( 'tocp_bad_parent', __( 'That parent term does not exist.', 'tocp-taxonomy-order-and-category-pins' ), array( 'status' => 400 ) );
		}
		return null;
	}

	/**
	 * A parent's direct children, in their current order.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @param int    $parent_id Parent term ID, or 0 for top level.
	 * @return list<\WP_Term>
	 */
	private static function children( string $taxonomy, int $parent_id ): array {
		$args = array(
			'taxonomy'               => $taxonomy,
			'hide_empty'             => false,
			'orderby'                => 'name', // Custom order applies to the default name sort.
			'update_term_meta_cache' => false,
		);
		if ( is_taxonomy_hierarchical( $taxonomy ) ) {
			$args['parent'] = $parent_id;
		}
		$terms = get_terms( $args );
		return is_array( $terms ) ? array_values( $terms ) : array();
	}
}
