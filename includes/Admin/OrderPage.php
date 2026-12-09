<?php
/**
 * The Order screen for each ordered taxonomy.
 *
 * @package TOCP
 */

namespace TOCP\Admin;

use TOCP\Settings;
use const TOCP\PLUGIN_FILE;
use const TOCP\VERSION;

defined( 'ABSPATH' ) || exit;

/**
 * Adds an "Order <Taxonomy>" submenu next to each ordered taxonomy. The screen itself
 * is the React app in src/order, which talks to the REST endpoints in TermOrderController.
 */
final class OrderPage {

	/**
	 * Hook suffixes of the pages added, keyed by taxonomy.
	 *
	 * @var array<string, string>
	 */
	private static array $hooks = array();

	/**
	 * Hook the menu entries and assets.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_pages' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Admin page slug for a taxonomy.
	 *
	 * @param string $taxonomy Taxonomy name.
	 */
	public static function slug( string $taxonomy ): string {
		return 'tocp-order-' . $taxonomy;
	}

	/**
	 * URL of a taxonomy's Order screen, or '' if it has no menu to sit under.
	 *
	 * @param string $taxonomy Taxonomy name.
	 */
	public static function url( string $taxonomy ): string {
		$parent = self::parent_slug( $taxonomy );
		if ( '' === $parent ) {
			return '';
		}
		$base = str_contains( $parent, '.php' ) ? $parent : 'admin.php';
		return add_query_arg( 'page', self::slug( $taxonomy ), admin_url( $base ) );
	}

	/**
	 * The menu the Order screen sits under: the taxonomy's first post type's menu.
	 *
	 * @param string $taxonomy Taxonomy name.
	 */
	private static function parent_slug( string $taxonomy ): string {
		$tax = get_taxonomy( $taxonomy );
		if ( ! $tax || empty( $tax->object_type ) ) {
			return '';
		}
		$post_type = get_post_type_object( $tax->object_type[0] );
		if ( ! $post_type || ! $post_type->show_in_menu ) {
			return '';
		}
		if ( is_string( $post_type->show_in_menu ) ) {
			return $post_type->show_in_menu;
		}
		return match ( $post_type->name ) {
			'post'       => 'edit.php',
			'attachment' => 'upload.php',
			default      => 'edit.php?post_type=' . $post_type->name,
		};
	}

	/**
	 * Add one Order page per ordered taxonomy the user can edit terms in.
	 */
	public static function add_pages(): void {
		foreach ( Settings::ordered_taxonomies() as $taxonomy ) {
			$tax    = get_taxonomy( $taxonomy );
			$parent = self::parent_slug( $taxonomy );
			if ( ! $tax || '' === $parent ) {
				continue;
			}
			/* translators: %s: taxonomy name, such as Categories. */
			$title = sprintf( __( 'Order %s', 'tocp-taxonomy-order-and-category-pins' ), $tax->labels->name );
			$hook  = add_submenu_page( $parent, $title, $title, $tax->cap->edit_terms, self::slug( $taxonomy ), array( self::class, 'render' ) );
			if ( $hook ) {
				self::$hooks[ $taxonomy ] = $hook;
			}
		}
	}

	/**
	 * Load the Order app on Order screens only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public static function enqueue( $hook_suffix ): void {
		if ( ! in_array( $hook_suffix, self::$hooks, true ) ) {
			return;
		}
		$asset_file = dirname( PLUGIN_FILE ) . '/build/order.asset.php';
		$asset      = is_readable( $asset_file ) ? require $asset_file : array(
			'dependencies' => array(),
			'version'      => VERSION,
		);
		$url        = plugins_url( 'build/', PLUGIN_FILE );

		wp_enqueue_script( 'tocp-order', $url . 'order.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'tocp-order', 'tocp-taxonomy-order-and-category-pins' );
		wp_enqueue_style( 'tocp-order', $url . 'order.css', array( 'wp-components' ), $asset['version'] );
		wp_style_add_data( 'tocp-order', 'rtl', 'replace' );
	}

	/**
	 * Render the page shell the app mounts into.
	 */
	public static function render(): void {
		$taxonomy = (string) array_search( get_current_screen()?->id, self::$hooks, true );
		$tax      = get_taxonomy( $taxonomy );
		if ( ! $tax ) {
			return;
		}
		$config = array(
			'taxonomy'     => $taxonomy,
			'hierarchical' => $tax->hierarchical,
			'labels'       => array(
				'name'     => $tax->labels->name,
				'notFound' => $tax->labels->not_found,
			),
		);
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<div id="tocp-order-root" data-config="<?php echo esc_attr( (string) wp_json_encode( $config ) ); ?>"></div>
			<noscript><p><?php esc_html_e( 'The Order screen needs JavaScript.', 'tocp-taxonomy-order-and-category-pins' ); ?></p></noscript>
		</div>
		<?php
	}
}
