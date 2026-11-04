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
