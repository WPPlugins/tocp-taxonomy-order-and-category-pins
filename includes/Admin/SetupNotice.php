<?php
/**
 * One-time notice after activation, pointing to the settings page.
 *
 * @package TOCP
 */

namespace TOCP\Admin;

use TOCP\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Custom order is off until a taxonomy is ticked, so a new user would otherwise see no
 * Order screen and wonder why. After activation, the Plugins screen and Dashboard show a
 * notice linking to the settings. It goes away for good once the settings page is opened
 * or the notice is dismissed.
 */
final class SetupNotice {

	public const OPTION  = 'tocp_setup_notice';
	private const ACTION = 'tocp_dismiss_setup';

	/**
	 * Remember to show the notice. Runs on plugin activation.
	 */
	public static function activate(): void {
		if ( ! Settings::ordered_taxonomies() ) {
			update_option( self::OPTION, 1, false );
		}
	}

	/**
	 * Hook the notice, the dismiss link and the settings-page visit.
	 */
	public static function register(): void {
		add_action( 'admin_notices', array( self::class, 'render' ) );
		add_action( 'admin_init', array( self::class, 'maybe_dismiss' ) );
		add_action( 'load-settings_page_tocp-taxonomy-order-and-category-pins', array( self::class, 'forget' ) );
	}

	/**
	 * Stop showing the notice.
	 */
	public static function forget(): void {
		delete_option( self::OPTION );
	}

	/**
	 * Handle the notice's Dismiss link.
	 */
	public static function maybe_dismiss(): void {
		if ( ! isset( $_GET[ self::ACTION ] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( self::ACTION );
		self::forget();
		wp_safe_redirect( remove_query_arg( array( self::ACTION, '_wpnonce' ) ) );
		exit;
	}

	/**
	 * Show the notice on the Plugins screen and the Dashboard.
	 */
	public static function render(): void {
		$screen = get_current_screen();
		if ( ! get_option( self::OPTION ) || ! current_user_can( 'manage_options' ) || ! $screen || ! in_array( $screen->id, array( 'plugins', 'dashboard' ), true ) ) {
			return;
		}
		$settings = admin_url( 'options-general.php?page=tocp-taxonomy-order-and-category-pins' );
		$dismiss  = wp_nonce_url( add_query_arg( self::ACTION, '1' ), self::ACTION );
		?>
		<div class="notice notice-info">
			<p>
				<strong><?php esc_html_e( 'TOCP - Taxonomy Order and Category Pins is active.', 'tocp-taxonomy-order-and-category-pins' ); ?></strong>
				<?php esc_html_e( 'Pinning is ready in the post editor. To put categories or other lists in your own order, choose them in the settings first.', 'tocp-taxonomy-order-and-category-pins' ); ?>
			</p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( $settings ); ?>"><?php esc_html_e( 'Choose what to order', 'tocp-taxonomy-order-and-category-pins' ); ?></a>
				<a class="button-link" href="<?php echo esc_url( $dismiss ); ?>"><?php esc_html_e( 'Dismiss', 'tocp-taxonomy-order-and-category-pins' ); ?></a>
			</p>
		</div>
		<?php
	}
}
