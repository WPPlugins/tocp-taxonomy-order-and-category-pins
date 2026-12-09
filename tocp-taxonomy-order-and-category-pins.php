<?php
/**
 * Plugin Name:       TOCP - Taxonomy Order and Category Pins
 * Description:       Order categories and other taxonomy terms, and pin posts to the top of a category.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.3
 * Author:            Abhishek Deshpande
 * Author URI:        https://whoisabhi.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tocp-taxonomy-order-and-category-pins
 *
 * @package TOCP
 */

namespace TOCP;

defined( 'ABSPATH' ) || exit;

const VERSION     = '1.0.0';
const PLUGIN_FILE = __FILE__;

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = __NAMESPACE__ . '\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}
		$file = __DIR__ . '/includes/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

register_activation_hook( __FILE__, array( Admin\SetupNotice::class, 'activate' ) );
add_action( 'plugins_loaded', array( Plugin::class, 'boot' ) );
