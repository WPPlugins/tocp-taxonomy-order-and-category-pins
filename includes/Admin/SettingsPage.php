<?php
/**
 * Settings → TOCP.
 *
 * @package TOCP
 */

namespace TOCP\Admin;

use TOCP\Settings;
use const TOCP\PLUGIN_FILE;

defined( 'ABSPATH' ) || exit;

/**
 * Settings screen: which taxonomies are ordered, and which roles can pin posts.
 */
final class SettingsPage {

	private const SLUG = 'tocp-taxonomy-order-and-category-pins';

	/**
	 * Hook the menu entry, fields and plugin-list link.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_page' ) );
		add_action( 'admin_init', array( self::class, 'add_fields' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PLUGIN_FILE ), array( self::class, 'action_links' ) );
	}

	/**
	 * Add the page under Settings.
	 */
	public static function add_page(): void {
		add_options_page(
			__( 'TOCP - Taxonomy Order and Category Pins', 'tocp-taxonomy-order-and-category-pins' ),
			__( 'TOCP', 'tocp-taxonomy-order-and-category-pins' ),
			'manage_options',
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Register the section and fields.
	 */
	public static function add_fields(): void {
		add_settings_section( 'tocp_main', '', '__return_false', self::SLUG );
		add_settings_field( 'tocp_ordered_taxonomies', __( 'Use custom order for', 'tocp-taxonomy-order-and-category-pins' ), array( self::class, 'taxonomies_field' ), self::SLUG, 'tocp_main' );
		add_settings_field( 'tocp_pin_roles', __( 'Who can pin posts', 'tocp-taxonomy-order-and-category-pins' ), array( self::class, 'roles_field' ), self::SLUG, 'tocp_main' );
	}

	/**
	 * Add a Settings link on the Plugins screen.
	 *
	 * @param array<string, string> $links Existing action links.
	 * @return array<string, string>
	 */
	public static function action_links( $links ) {
		$url = admin_url( 'options-general.php?page=' . self::SLUG );
		return array( 'settings' => '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'tocp-taxonomy-order-and-category-pins' ) . '</a>' ) + $links;
	}

	/**
	 * Render the page.
	 */
	public static function render(): void {
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<form action="options.php" method="post">
				<?php
				settings_fields( Settings::GROUP );
				do_settings_sections( self::SLUG );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Checkboxes for taxonomies, with a link to each enabled taxonomy's Order screen.
	 */
	public static function taxonomies_field(): void {
		$enabled = Settings::ordered_taxonomies();
		?>
		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'Use custom order for', 'tocp-taxonomy-order-and-category-pins' ); ?></legend>
			<?php foreach ( Settings::orderable_taxonomies() as $slug => $taxonomy ) : ?>
				<label>
					<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION ); ?>[ordered_taxonomies][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $enabled, true ) ); ?>>
					<?php echo esc_html( $taxonomy->labels->name ); ?>
				</label>
				<code aria-hidden="true"><?php echo esc_html( $slug ); ?></code>
				<?php
				$order_url = OrderPage::url( $slug );
				if ( $order_url && in_array( $slug, $enabled, true ) ) {
					printf(
						' &mdash; <a href="%1$s">%2$s</a>',
						esc_url( $order_url ),
						/* translators: %s: taxonomy name, such as Categories. */
						esc_html( sprintf( __( 'Order %s', 'tocp-taxonomy-order-and-category-pins' ), $taxonomy->labels->name ) )
					);
				}
				?>
				<br>
			<?php endforeach; ?>
			<p class="description"><?php esc_html_e( 'Each ticked list gets its own Order screen, and the site shows its items in the order you set.', 'tocp-taxonomy-order-and-category-pins' ); ?></p>
		</fieldset>
		<?php
	}

	/**
	 * Checkboxes for roles allowed to pin posts.
	 */
	public static function roles_field(): void {
		$allowed = Settings::pin_roles();
		?>
		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'Who can pin posts', 'tocp-taxonomy-order-and-category-pins' ); ?></legend>
			<label>
				<input type="checkbox" checked disabled>
				<?php echo esc_html( translate_user_role( 'Administrator' ) ); ?>
			</label>
			<br>
			<?php foreach ( Settings::pinnable_roles() as $slug => $name ) : ?>
				<label>
					<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION ); ?>[pin_roles][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $allowed, true ) ); ?>>
					<?php echo esc_html( translate_user_role( $name ) ); ?>
				</label>
				<br>
			<?php endforeach; ?>
			<p class="description"><?php esc_html_e( 'Administrators can always pin posts.', 'tocp-taxonomy-order-and-category-pins' ); ?></p>
		</fieldset>
		<?php
	}
}
