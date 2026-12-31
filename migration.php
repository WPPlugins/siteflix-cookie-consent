<?php
defined( 'ABSPATH' ) || exit;

/** Copy data from the pre-directory builds once, without overwriting new values. */
function siteflixcc_migrate() {
	if ( get_option( 'siteflixcc_migrated' ) ) {
		return;
	}
	$legacy = get_option( 'scc_options' );
	if ( is_array( $legacy ) && isset( $legacy['enabled'], $legacy['revision'] ) ) {
		foreach ( array( 'options', 'profiles', 'history', 'local_fonts', 'scan_result', 'scan_failure', 'recovery', 'pro_new_services', 'pro_days', 'pro_count' ) as $key ) {
			$value = get_option( 'scc_' . $key, null );
			if ( null !== $value && null === get_option( 'siteflixcc_' . $key, null ) ) {
				add_option( 'siteflixcc_' . $key, $value, '', false );
				if ( null === get_option( 'siteflixcc_' . $key, null ) ) {
					return;
				}
			}
		}
		wp_clear_scheduled_hook( 'scc_daily_scan' );
		if ( get_option( 'scc_pro_schema' ) ) {
			global $wpdb;
			$old = $wpdb->prefix . 'scc_daily';
			$new = $wpdb->prefix . 'siteflixcc_daily';
			if ( $old === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $old ) ) ) ) {
				if ( ! function_exists( 'siteflixcc_pro_setup' ) || ! siteflixcc_pro_setup() ) {
					return;
				}
				$copied = $wpdb->query(
					$wpdb->prepare(
						'INSERT INTO %i (day_utc, choice, total) SELECT o.day_utc, o.choice, o.total FROM %i o LEFT JOIN %i n ON o.day_utc = n.day_utc AND o.choice = n.choice WHERE n.day_utc IS NULL',
						$new,
						$old,
						$new
					)
				);
				if ( false === $copied ) {
					return;
				}
				wp_cache_delete( 'daily', 'siteflix_cookie_consent' );
			}
		}
	}
	add_option( 'siteflixcc_migrated', 1, '', false );
}
add_action( 'plugins_loaded', 'siteflixcc_migrate', 25 );
register_activation_hook( __DIR__ . '/siteflix-cookie-consent.php', 'siteflixcc_migrate' );
