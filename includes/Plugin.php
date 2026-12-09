<?php
/**
 * Plugin bootstrap.
 *
 * @package TOCP
 */

namespace TOCP;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the plugin's hooks. Feature modules are added here as they are built.
 */
final class Plugin {

	/**
	 * Hook everything up. Runs on plugins_loaded.
	 */
	public static function boot(): void {
		Settings::register();
		TermOrder::register();
		Rest\TermOrderController::register();
		Pins::register();
		PinQuery::register();
		Rest\PinsController::register();
		QueryLoop::register();

		if ( is_admin() ) {
			Admin\SettingsPage::register();
			Admin\OrderPage::register();
			Admin\PinsAdmin::register();
			Admin\SetupNotice::register();
		}

		/**
		 * Fires after TOCP - Taxonomy Order and Category Pins has registered its hooks.
		 */
		do_action( 'tocp_loaded' );
	}
}
