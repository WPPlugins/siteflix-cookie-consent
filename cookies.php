<?php
defined( 'ABSPATH' ) || exit();

// Return only fixed labels. Never persist response cookie values or variable suffixes.
function siteflixcc_response_indicators( $cookies ) {
	$patterns = array(
		'_ga'                       => '/^_ga(?:_|$)/',
		'_gid'                      => '/^_gid$/',
		'_gat'                      => '/^_gat(?:_|$)/',
		'_gcl'                      => '/^_gcl_/',
		'_fbp'                      => '/^_fbp$/',
		'_fbc'                      => '/^_fbc$/',
		'_clck'                     => '/^_clck$/',
		'_clsk'                     => '/^_clsk$/',
		'_hj'                       => '/^_hj(?:Session|AbsoluteSession|FirstSeen)/',
		'_pk'                       => '/^_pk_(?:id|ses|ref|cvar)\./',
		'_pin_unauth'               => '/^_pin_unauth$/',
		'_uetsid'                   => '/^_uetsid$/',
		'_uetvid'                   => '/^_uetvid$/',
		'_ttp'                      => '/^_ttp$/',
		'PHPSESSID'                 => '/^PHPSESSID$/',
		'wordpress_test_cookie'     => '/^wordpress_test_cookie$/',
		'wp_woocommerce_session'    => '/^wp_woocommerce_session_/',
		'woocommerce_cart_hash'     => '/^woocommerce_cart_hash$/',
		'woocommerce_items_in_cart' => '/^woocommerce_items_in_cart$/',
	);
	$labels   = array();
	$other    = 0;
	foreach ( (array) $cookies as $cookie ) {
		$name = $cookie->name ?? '';
		if ( ! is_string( $name ) || '' === $name ) {
			continue;
		}
		foreach ( $patterns as $label => $pattern ) {
			if ( preg_match( $pattern, $name ) ) {
				$labels[ $label ] = true;
				continue 2;
			}
		}
		++$other;
	}
	return array(
		'families' => array_keys( $labels ),
		'other'    => $other,
	);
}
function siteflixcc_cookie_summary( $scan ) {
	$labels = array();
	$pages  = 0;
	$other  = 0;
	foreach ( $scan['evidence'] ?? array() as $url => $row ) {
		if ( ( $scan['pages'][ $url ] ?? '' ) !== 'ok' || ! isset( $row['response'] ) ) {
			continue;
		}
		++$pages;
		foreach ( $row['response']['families'] as $label ) {
			$labels[ $label ] = ( $labels[ $label ] ?? 0 ) + 1;
		}
		$other += $row['response']['other'];
	}
	arsort( $labels );
	return array(
		'pages'    => $pages,
		'families' => $labels,
		'other'    => $other,
	);
}
function siteflixcc_cookie_report( $scan, $t ) {
	$summary = siteflixcc_cookie_summary( $scan );
	echo '<h3>' . esc_html( $t( 'Cookie-Hinweise aus Serverantworten', __( 'Response cookie indicators', 'siteflix-cookie-consent' ) ) ) . '</h3>';
	if ( ! $summary['pages'] ) {
		echo '<p>' . esc_html( $t( 'Für diese Auswertung einen neuen Scan starten.', __( 'Run a new scan to populate this report.', 'siteflix-cookie-consent' ) ) ) . '</p>';
		return;
	}
	echo '<p>' . esc_html( $t( 'Anonyme Seitenabrufe', __( 'Anonymous page requests', 'siteflix-cookie-consent' ) ) ) . ' · ' . (int) $summary['pages'] .
		' · ' . esc_html( $t( 'Weitere Cookie-Einträge', __( 'Other cookie entries', 'siteflix-cookie-consent' ) ) ) . ' · ' . (int) $summary['other'] . '</p>';
	if ( $summary['families'] ) {
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html( $t( 'Namensmuster', __( 'Name pattern', 'siteflix-cookie-consent' ) ) ) .
			'</th><th>' . esc_html( $t( 'Seiten mit Treffer', __( 'Pages with matches', 'siteflix-cookie-consent' ) ) ) . '</th></tr></thead><tbody>';
		foreach ( $summary['families'] as $label => $n ) {
			echo '<tr><th scope="row"><code>' . esc_html( $label ) . '</code></th><td>' . (int) $n . '</td></tr>';
		}
		echo '</tbody></table>';
	} else {
		echo '<p>' . esc_html( $t( 'Keines der bekannten Namensmuster gefunden.', __( 'No known name patterns found.', 'siteflix-cookie-consent' ) ) ) . '</p>';
	}
	echo '<p>' . esc_html(
		$t( 'Auch Löschanweisungen können Treffer erzeugen. Der Scan führt kein JavaScript aus. Frühere Befunde einzelner fehlgeschlagener Abrufe sind hier ausgeschlossen.', __( 'Deletion instructions can also match. This scan does not run JavaScript. Earlier results from individual failed requests are excluded.', 'siteflix-cookie-consent' ) )
	) . '</p>';
}
