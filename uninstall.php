<?php
/**
 * Remove everything the plugin stored: its settings, term order and pins.
 * On multisite, every site is cleaned.
 *
 * @package TOCP
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Clean the current site.
 */
function tocp_uninstall_site(): void {
	delete_option( 'tocp_settings' );
	delete_option( 'tocp_setup_notice' );
	delete_metadata( 'term', 0, 'tocp_order', '', true );
	delete_metadata( 'term', 0, 'tocp_pins', '', true );
	wp_cache_set_terms_last_changed();
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $tocp_site_id ) {
		switch_to_blog( (int) $tocp_site_id );
		tocp_uninstall_site();
		restore_current_blog();
	}
} else {
	tocp_uninstall_site();
}
