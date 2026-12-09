<?php
/**
 * Plugin settings, stored in one option.
 *
 * @package TOCP
 */

namespace TOCP;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, registers and sanitizes the tocp_settings option.
 */
final class Settings {

	public const OPTION = 'tocp_settings';
	public const GROUP  = 'tocp_settings_group';

	/**
	 * Taxonomies never offered for ordering: WordPress internals, and WooCommerce
	 * product categories, which WooCommerce already orders itself.
	 */
	private const NOT_ORDERABLE = array( 'post_format', 'link_category', 'wp_pattern_category', 'product_cat' );

	/**
	 * Roles that can pin when the admin hasn't chosen. Administrators always can.
	 */
	private const DEFAULT_PIN_ROLES = array( 'editor' );

	/**
	 * Hook up registration and side effects of settings changes.
	 */
	public static function register(): void {
		add_action( 'admin_init', array( self::class, 'register_setting' ) );

		// get_terms() results are cached; turning ordering on or off must invalidate them.
		add_action( 'add_option_' . self::OPTION, 'wp_cache_set_terms_last_changed', 10, 0 );
		add_action( 'update_option_' . self::OPTION, 'wp_cache_set_terms_last_changed', 10, 0 );
	}

	/**
	 * Register the option with the Settings API so options.php can save it.
	 */
	public static function register_setting(): void {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'object',
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'default'           => array(
					'ordered_taxonomies' => array(),
					'pin_roles'          => self::DEFAULT_PIN_ROLES,
				),
			)
		);
	}

	/**
	 * Keep only taxonomies that can be ordered and roles that exist (administrator is implied).
	 *
	 * @param mixed $value Submitted settings.
	 * @return array{ordered_taxonomies: list<string>, pin_roles: list<string>}
	 */
	public static function sanitize( $value ): array {
		$value = is_array( $value ) ? $value : array();

		$taxonomies = array_filter( (array) ( $value['ordered_taxonomies'] ?? array() ), 'is_string' );
		$roles      = array_filter( (array) ( $value['pin_roles'] ?? array() ), 'is_string' );

		return array(
			'ordered_taxonomies' => array_values( array_intersect( $taxonomies, array_keys( self::orderable_taxonomies() ) ) ),
			'pin_roles'          => array_values( array_intersect( $roles, array_keys( self::pinnable_roles() ) ) ),
		);
	}

	/**
	 * Taxonomies the admin can turn ordering on for.
	 *
	 * @return array<string, \WP_Taxonomy>
	 */
	public static function orderable_taxonomies(): array {
		$taxonomies = get_taxonomies( array( 'show_ui' => true ), 'objects' );
		return array_diff_key( $taxonomies, array_flip( self::NOT_ORDERABLE ) );
	}

	/**
	 * Roles the admin can allow to pin, keyed by role slug with display names.
	 *
	 * @return array<string, string>
	 */
	public static function pinnable_roles(): array {
		$roles = wp_roles()->get_names();
		unset( $roles['administrator'] );
		return $roles;
	}

	/**
	 * Taxonomies whose terms use the custom order. Empty until the admin turns ordering on.
	 *
	 * @return list<string>
	 */
	public static function ordered_taxonomies(): array {
		return self::get_list( 'ordered_taxonomies' ) ?? array();
	}

	/**
	 * Roles allowed to pin posts, besides administrators.
	 *
	 * @return list<string>
	 */
	public static function pin_roles(): array {
		return self::get_list( 'pin_roles' ) ?? self::DEFAULT_PIN_ROLES;
	}

	/**
	 * Read one list-of-strings setting.
	 *
	 * @param string $key Setting key.
	 * @return list<string>|null Null when the setting was never saved.
	 */
	private static function get_list( string $key ): ?array {
		$settings = get_option( self::OPTION );
		if ( ! is_array( $settings ) || ! isset( $settings[ $key ] ) || ! is_array( $settings[ $key ] ) ) {
			return null;
		}
		return array_values( array_filter( $settings[ $key ], 'is_string' ) );
	}
}
