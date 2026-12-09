<?php
/**
 * Pinning in the admin: editor assets, classic meta box, Posts column and the Pinned Posts screen.
 *
 * @package TOCP
 */

namespace TOCP\Admin;

use TOCP\Pins;
use TOCP\Rest\PinsController;
use WP_Post;
use const TOCP\PLUGIN_FILE;
use const TOCP\VERSION;

defined( 'ABSPATH' ) || exit;

/**
 * Where editors pin, see and reorder pinned posts.
 */
final class PinsAdmin {

	private const PAGE  = 'tocp-pinned-posts';
	private const NONCE = 'tocp_pins_nonce';

	/**
	 * Hook suffix of the Pinned Posts screen.
	 *
	 * @var string
	 */
	private static string $hook = '';

	/**
	 * Hook everything up.
	 */
	public static function register(): void {
		add_action( 'enqueue_block_editor_assets', array( self::class, 'enqueue_editor' ) );
		add_action( 'add_meta_boxes_post', array( self::class, 'add_meta_box' ) );
		add_action( 'save_post_post', array( self::class, 'save_meta_box' ) );
		add_filter( 'manage_post_posts_columns', array( self::class, 'add_column' ) );
		add_action( 'manage_post_posts_custom_column', array( self::class, 'render_column' ), 10, 2 );
		add_action( 'admin_menu', array( self::class, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_page' ) );
	}

	/**
	 * Register and enqueue a script built in build/, with its style if it has one.
	 *
	 * @param string $name Entry name, such as "editor".
	 */
	private static function enqueue_build( string $name ): void {
		$dir   = dirname( PLUGIN_FILE ) . '/build/';
		$url   = plugins_url( 'build/', PLUGIN_FILE );
		$asset = is_readable( $dir . $name . '.asset.php' ) ? require $dir . $name . '.asset.php' : array(
			'dependencies' => array(),
			'version'      => VERSION,
		);

		wp_enqueue_script( 'tocp-' . $name, $url . $name . '.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'tocp-' . $name, 'tocp-taxonomy-order-and-category-pins' );
		if ( is_readable( $dir . $name . '.css' ) ) {
			wp_enqueue_style( 'tocp-' . $name, $url . $name . '.css', array( 'wp-components' ), $asset['version'] );
			wp_style_add_data( 'tocp-' . $name, 'rtl', 'replace' );
		}
	}

	/**
	 * Block editor: the "Pin to top" panel and the Query Loop toggle.
	 */
	public static function enqueue_editor(): void {
		self::enqueue_build( 'editor' );
		wp_add_inline_script(
			'tocp-editor',
			'var tocpEditor = ' . wp_json_encode( array( 'canPin' => current_user_can( Pins::CAP ) ) ) . ';',
			'before'
		);
	}

	/**
	 * Classic editor meta box. The block editor uses the panel instead.
	 */
	public static function add_meta_box(): void {
		if ( ! current_user_can( Pins::CAP ) ) {
			return;
		}
		add_meta_box(
			'tocp-pins',
			__( 'Pin to top', 'tocp-taxonomy-order-and-category-pins' ),
			array( self::class, 'render_meta_box' ),
			'post',
			'side',
			'default',
			array( '__back_compat_meta_box' => true )
		);
	}

	/**
	 * One checkbox per category the post is saved in.
	 *
	 * @param WP_Post $post Post being edited.
	 */
	public static function render_meta_box( $post ): void {
		$terms = Pins::post_terms( $post->ID );
		if ( ! $terms ) {
			echo '<p>' . esc_html__( 'Add this post to a category and save it, then you can pin it there.', 'tocp-taxonomy-order-and-category-pins' ) . '</p>';
			return;
		}
		$pinned = Pins::pinned_in( $post->ID );
		wp_nonce_field( 'tocp_pins_' . $post->ID, self::NONCE );
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Pin to top', 'tocp-taxonomy-order-and-category-pins' ) . '</legend>';
		foreach ( $terms as $term_id ) {
			$term = get_term( $term_id );
			if ( ! $term instanceof \WP_Term ) {
				continue;
			}
			printf(
				'<label style="display:block;margin:4px 0"><input type="checkbox" name="%1$s[]" value="%2$d" %3$s> %4$s</label>',
				esc_attr( PinsController::FIELD ),
				(int) $term_id,
				checked( in_array( $term_id, $pinned, true ), true, false ),
				/* translators: %s: category name. */
				esc_html( sprintf( __( 'Pin to top of %s', 'tocp-taxonomy-order-and-category-pins' ), $term->name ) )
			);
		}
		echo '</fieldset>';
	}

	/**
	 * Save the meta box. Runs only for the classic editor form, which carries the nonce.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function save_meta_box( $post_id ): void {
		$nonce = isset( $_POST[ self::NONCE ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ) : '';
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'tocp_pins_' . $post_id ) ) {
			return;
		}
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! current_user_can( Pins::CAP ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$term_ids = isset( $_POST[ PinsController::FIELD ] ) ? array_map( 'absint', (array) wp_unslash( $_POST[ PinsController::FIELD ] ) ) : array();
		Pins::set_post_pins( (int) $post_id, $term_ids );
	}

	/**
	 * Add the Pinned column after Categories.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public static function add_column( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'categories' === $key ) {
				$new['tocp_pinned'] = __( 'Pinned', 'tocp-taxonomy-order-and-category-pins' );
			}
		}
		return isset( $new['tocp_pinned'] ) ? $new : $columns + array( 'tocp_pinned' => __( 'Pinned', 'tocp-taxonomy-order-and-category-pins' ) );
	}

	/**
	 * The categories a post is pinned to.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 */
	public static function render_column( $column, $post_id ): void {
		if ( 'tocp_pinned' !== $column ) {
			return;
		}
		$names = array();
		foreach ( Pins::pinned_in( (int) $post_id ) as $term_id ) {
			$term = get_term( $term_id );
			if ( $term instanceof \WP_Term ) {
				$names[] = $term->name;
			}
		}
		if ( $names ) {
			echo esc_html( implode( ', ', $names ) );
		} else {
			echo '<span aria-hidden="true">&#8212;</span><span class="screen-reader-text">' . esc_html__( 'Not pinned', 'tocp-taxonomy-order-and-category-pins' ) . '</span>';
		}
	}

	/**
	 * Posts → Pinned Posts.
	 */
	public static function add_page(): void {
		$hook       = add_posts_page(
			__( 'Pinned Posts', 'tocp-taxonomy-order-and-category-pins' ),
			__( 'Pinned Posts', 'tocp-taxonomy-order-and-category-pins' ),
			Pins::CAP,
			self::PAGE,
			array( self::class, 'render_page' )
		);
		self::$hook = $hook ? $hook : '';
	}

	/**
	 * Load the Pinned Posts app on its screen only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public static function enqueue_page( $hook_suffix ): void {
		if ( '' !== self::$hook && self::$hook === $hook_suffix ) {
			self::enqueue_build( 'pinned' );
		}
	}

	/**
	 * Render the page shell the app mounts into.
	 */
	public static function render_page(): void {
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<p><?php esc_html_e( 'Pinned posts sit at the top of their category page, in this order. Pin a post from its edit screen. Pins also lead Query Loop blocks set to "Pinned posts first"; other homepage blocks from your theme may not show them.', 'tocp-taxonomy-order-and-category-pins' ); ?></p>
			<div id="tocp-pinned-root"></div>
			<noscript><p><?php esc_html_e( 'This screen needs JavaScript.', 'tocp-taxonomy-order-and-category-pins' ); ?></p></noscript>
		</div>
		<?php
	}
}
