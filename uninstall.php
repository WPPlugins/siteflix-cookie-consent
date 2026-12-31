<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit();
}
wp_clear_scheduled_hook( 'siteflixcc_daily_scan' );
foreach (
	array( 'migrated', 'scan_result', 'scan_failure', 'history', 'options', 'local_fonts', 'recovery', 'integrity', 'profiles' )
	as $siteflixcc_key
) {
	delete_option( 'siteflixcc_' . $siteflixcc_key );
}
// User pages and potentially shared font files remain untouched.

if ( ! defined( 'SITEFLIXCC_PRO_BUILD' ) ) {
	global $wpdb;
	if ( get_option( 'siteflixcc_pro_schema' ) ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'siteflixcc_daily' ) );
		wp_cache_delete( 'daily', 'siteflix_cookie_consent' );
	}
	foreach ( array( 'schema', 'days', 'count', 'new_services', 'license_state' ) as $siteflixcc_key ) {
		delete_option( 'siteflixcc_pro_' . $siteflixcc_key );
	}
}
