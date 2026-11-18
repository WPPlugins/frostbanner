<?php
/**
 * Removes the plugin's data when it is deleted.
 *
 * @package FrostBanner
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'frostbanner_site_id' );
delete_option( 'frostbanner_active_since' );
delete_metadata( 'user', 0, 'frostbanner_review', '', true );
