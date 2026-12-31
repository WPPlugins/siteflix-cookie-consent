<?php
defined( 'ABSPATH' ) || exit();

function siteflixcc_snapshot( $old ) {
	$keys    = array( 'enabled', 'google', 'color', 'policy', 'cookie_policy', 'legal_pages', 'design', 'days', 'region', 'locale_mode', 'disabled', 'selected', 'rules', 'credit' );
	$data    = array_intersect_key( $old, array_flip( $keys ) );
	$history = (array) get_option( 'siteflixcc_recovery', array() );
	if ( ( $history[0]['values'] ?? null ) === $data ) {
		return;
	}
	array_unshift(
		$history,
		array(
			'id'     => wp_generate_uuid4(),
			'time'   => time(),
			'values' => $data,
		)
	);
	update_option( 'siteflixcc_recovery', array_slice( $history, 0, 5 ), false );
}
add_action(
	'updated_option',
	function ( $name, $old, $updated ) {
		if ( 'siteflixcc_options' === $name && is_array( $old ) ) {
			siteflixcc_snapshot( $old );
		}
	},
	10,
	3
);
add_action(
	'added_option',
	function ( $name ) {
		if ( 'siteflixcc_options' === $name ) {
			siteflixcc_snapshot( array() );
		}
	}
);

function siteflixcc_restore_settings( $id ) {
	foreach ( (array) get_option( 'siteflixcc_recovery', array() ) as $entry ) {
		if ( $entry['id'] !== $id ) {
			continue;
		}
		$v = $entry['values'];
		$o = siteflixcc_options();
		foreach ( array( 'days', 'region', 'locale_mode', 'disabled', 'selected', 'rules', 'credit' ) as $key ) {
			if ( isset( $v[ $key ] ) ) {
				$o[ $key ] = $v[ $key ];
			}
		}
		$o['revision']      = max( 3, (int) $o['revision'] ) + 1;
		$o['google']        = (int) (bool) ( $v['google'] ?? 1 );
		$o['enabled']       = (int) ! empty( $v['enabled'] );
		$o['color']         = sanitize_hex_color( $v['color'] ?? '' ) ? sanitize_hex_color( $v['color'] ?? '' ) : '#2459d3';
		$o['policy']        = esc_url_raw( $v['policy'] ?? '' );
		$o['cookie_policy'] = esc_url_raw( $v['cookie_policy'] ?? '' );
		$o['legal_pages']   = siteflixcc_sanitize_legal( $v['legal_pages'] ?? array() );
		$o['design']        = ! empty( $v['design'] ) ? siteflixcc_design_clean( $v['design'] ) : array();
		// The settings form only accepts individual sections. Restore the validated set together.
		$replace = function () use ( $o ) {
			return $o;
		};
		add_filter( 'pre_update_option_siteflixcc_options', $replace, 99 );
		try {
			return update_option( 'siteflixcc_options', $o );
		} finally {
			remove_filter( 'pre_update_option_siteflixcc_options', $replace, 99 );
		}
	}
	return false;
}
add_action(
	'admin_post_siteflixcc_restore',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden', '', array( 'response' => 403 ) );
		}
		$id = sanitize_key( wp_unslash( $_POST['snapshot'] ?? '' ) );
		check_admin_referer( 'siteflixcc_restore_' . $id );
		$ok = ! empty( $_POST['confirm'] ) && siteflixcc_restore_settings( $id );
		wp_safe_redirect( admin_url( 'admin.php?page=siteflix-cookie-consent&tab=migration&restored=' . (int) $ok . '&siteflixcc_view=' . wp_create_nonce( 'siteflixcc_view' ) ) );
		exit;
	}
);

function siteflixcc_recovery_panel( $t ) {
	$theme  = wp_get_theme();
	$checks = array(
		'WordPress 6.9+'        => version_compare( get_bloginfo( 'version' ), '6.9', '>=' ),
		'PHP 7.4+'              => PHP_VERSION_ID >= 70400,
		'WP_HTML_Tag_Processor' => class_exists( 'WP_HTML_Tag_Processor' ),
		'HTTPS'                 => is_ssl(),
		esc_html( $t( 'Kein Complianz-Konflikt', __( 'No Complianz conflict', 'siteflix-cookie-consent' ) ) ) => ! siteflixcc_conflict(),
		esc_html( $t( 'Täglicher Scan geplant', __( 'Daily scan scheduled', 'siteflix-cookie-consent' ) ) ) => (bool) wp_next_scheduled( 'siteflixcc_daily_scan' ),
	);
	foreach ( array( 'banner.js', 'guard.js', 'banner.css', 'designer.js', 'assistant.js' ) as $file ) {
		$checks[ $file ] = is_readable( __DIR__ . '/' . $file ) && filesize( __DIR__ . '/' . $file ) > 0;
	}
	echo '<h2>' . esc_html( $t( 'Lokaler Systemcheck', __( 'Local system checks', 'siteflix-cookie-consent' ) ) ) . '</h2><p>' .
		esc_html( $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) . ' · ' . $theme->get_template() ) .
		' · WooCommerce ' . ( defined( 'WC_VERSION' ) ? esc_html( WC_VERSION ) : esc_html( $t( 'nicht erkannt', __( 'not detected', 'siteflix-cookie-consent' ) ) ) ) .
		'</p><table class="widefat striped"><tbody>';
	foreach ( $checks as $name => $ok ) {
		echo '<tr><th scope="row">' . esc_html( $name ) . '</th><td>' .
			( $ok ? '✓ OK' : esc_html( $t( 'Prüfen', __( 'Review', 'siteflix-cookie-consent' ) ) ) ) . '</td></tr>';
	}
	echo '</tbody></table><p>' . esc_html( $t( 'Divi-Layout und WooCommerce-Kasse separat im Browser testen.', __( 'Test Divi layout and WooCommerce checkout separately in a browser.', 'siteflix-cookie-consent' ) ) ) .
		'</p><h2>' . esc_html( $t( 'Einstellungen wiederherstellen', __( 'Restore settings', 'siteflix-cookie-consent' ) ) ) . '</h2>';
	if ( isset( $_GET['siteflixcc_view'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['siteflixcc_view'] ) ), 'siteflixcc_view' ) && isset( $_GET['restored'] ) ) {
		echo '<p>' . ( '1' === $_GET['restored'] ?
		esc_html( $t( 'Wiederhergestellt. Cache leeren.', __( 'Restored. Purge caches.', 'siteflix-cookie-consent' ) ) ) :
		esc_html( $t( 'Wiederherstellung fehlgeschlagen.', __( 'Restore failed.', 'siteflix-cookie-consent' ) ) ) ) . '</p>';
	}
	echo '<p>' . esc_html(
		$t( 'Bis zu fünf vorherige Stände. Die Wiederherstellung ändert Banner, Blockierung, Design und Links und fordert eine neue Auswahl an. Seiten, Dateien und Berichtsdaten bleiben erhalten.', __( 'Up to five previous versions. Restoring changes banner, blocking, design and links and requests a new choice. Pages, files and report data are preserved.', 'siteflix-cookie-consent' ) )
	) . '</p>';
	$history = get_option( 'siteflixcc_recovery', array() );
	if ( ! $history ) {
		echo '<p>' . esc_html( $t( 'Noch keine Sicherung.', __( 'No snapshots yet.', 'siteflix-cookie-consent' ) ) ) . '</p>';
	}
	foreach ( $history as $entry ) {
		$v = $entry['values'];
		echo '<details style="padding:12px;border:1px solid #dae3ed"><summary>' .
			esc_html( wp_date( 'Y-m-d H:i:s', $entry['time'] ) ) . ' · ' .
			( empty( $v['enabled'] ) ? esc_html( $t( 'Banner aus', __( 'Banner off', 'siteflix-cookie-consent' ) ) ) : esc_html( $t( 'Banner an', __( 'Banner on', 'siteflix-cookie-consent' ) ) ) ) .
			' · ' . esc_html( $v['color'] ?? '#2459d3' ) . '</summary>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'siteflixcc_restore_' . $entry['id'] );
		echo '<input type="hidden" name="action" value="siteflixcc_restore"><input type="hidden" name="snapshot" value="' .
			esc_attr( $entry['id'] ) . '"><label><input type="checkbox" required name="confirm" value="1"> ' .
			esc_html( $t( 'Diesen Stand übernehmen', __( 'Use this snapshot', 'siteflix-cookie-consent' ) ) ) . '</label><button class="button">' .
			esc_html( $t( 'Wiederherstellen', __( 'Restore', 'siteflix-cookie-consent' ) ) ) . '</button></form></details>';
	}
}
