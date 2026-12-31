<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}
function siteflixcc_history( $r ) {
	$rows = (array) get_option( 'siteflixcc_history', array() );
	array_unshift(
		$rows,
		array(
			'time'    => time(),
			'pages'   => count(
				array_filter(
					$r['pages'],
					function ( $s ) {
						return 'ok' === $s;
					}
				),
			),
			'failed'  => count(
				array_filter(
					$r['pages'],
					function ( $s ) {
						return 'failed' === $s;
					}
				),
			),
			'count'   => count( $r['services'] ),
			'unknown' => count( $r['unknown'] ),
			'new'     => $r['new'],
		)
	);
	update_option( 'siteflixcc_history', array_slice( $rows, 0, 30 ), false );
}
add_action( 'siteflixcc_scan_completed', 'siteflixcc_history' );
function siteflixcc_cards( $r, $t ) {
	echo '<div class="siteflixcc-cards">';
	foreach (
		array(
			esc_html( $t( 'Geprüfte Seiten', __( 'Pages checked', 'siteflix-cookie-consent' ) ) ) => count(
				array_keys( $r['pages'] ?? array(), 'ok', true ),
			),
			esc_html( $t( 'Dienste', __( 'Services', 'siteflix-cookie-consent' ) ) ) => count( $r['services'] ?? array() ),
			esc_html( $t( 'Unbekannte Hosts', __( 'Unknown hosts', 'siteflix-cookie-consent' ) ) ) => count(
				$r['unknown'] ?? array(),
			),
			esc_html( $t( 'Neue Hinweise', __( 'New indicators', 'siteflix-cookie-consent' ) ) ) => count( $r['new'] ?? array() ) + count( $r['new_hosts'] ?? array() ),
		)
		as $k => $v
	) {
		echo '<article>' . esc_html( $k ) . '<strong>' . (int) $v . '</strong></article>';
	}
	echo '</div>';
	$next = wp_next_scheduled( 'siteflixcc_daily_scan' );
	echo '<p>' . esc_html( $t( 'Nächster geplanter Scan', __( 'Next scheduled scan', 'siteflix-cookie-consent' ) ) ) . ' · ' .
		( $next ? esc_html( wp_date( 'Y-m-d H:i', $next ) ) : esc_html( $t( 'Ausstehend', __( 'Pending', 'siteflix-cookie-consent' ) ) ) ) . '</p>';
	if ( get_option( 'siteflixcc_scan_failure' ) || in_array( 'failed', $r['pages'] ?? array(), true ) ) {
		echo '<p class="notice notice-warning inline">' .
			esc_html( $t( 'Scan unvollständig. Frühere Befunde können enthalten sein.', __( 'Scan incomplete. Earlier findings may be included.', 'siteflix-cookie-consent' ) ) ) . '</p>';
	}
	if ( ! empty( $r['truncated'] ) ) {
		echo '<p>' . esc_html( $t( 'Hostliste auf 100 Einträge begrenzt.', __( 'Host list limited to 100 entries.', 'siteflix-cookie-consent' ) ) ) . '</p>';
	}
	$changes = array_merge( $r['new'] ?? array(), $r['new_hosts'] ?? array() );
	if ( $changes ) {
		echo '<p style="overflow-wrap:anywhere"><strong>' .
		esc_html( $t( 'Neu im letzten Scan', __( 'New in the last scan', 'siteflix-cookie-consent' ) ) ) . '</strong> · ' .
		esc_html( implode( ', ', array_slice( $changes, 0, 8 ) ) ) .
		( count( $changes ) > 8 ? ' …' : '' ) . '</p>';
	}
	if ( empty( $r['time'] ) ) {
		echo '<p>' .
			esc_html(
				$t( 'Starte zuerst einen Dienstescan.', __( 'Start a service scan first.', 'siteflix-cookie-consent' ) )
			) .
			'</p>';
	} elseif ( ! empty( $r['unknown'] ) ) {
		echo '<p>' .
			esc_html(
				$t( 'Prüfe unbekannte Hosts im Dienstescan vor der Freigabe.', __( 'Review unknown hosts in the service scan before launch.', 'siteflix-cookie-consent' ) )
			) .
			'</p>';
	}
}
function siteflixcc_history_table( $t ) {
	echo '<h2>' .
		esc_html( $t( 'Letzte 30 Scans', __( 'Last 30 scans', 'siteflix-cookie-consent' ) ) ) .
		'</h2><table class="widefat striped"><thead><tr><th>' .
		esc_html( $t( 'Zeit', __( 'Time', 'siteflix-cookie-consent' ) ) ) .
		'</th><th>OK</th><th>' .
		esc_html( $t( 'Fehler', __( 'Failures', 'siteflix-cookie-consent' ) ) ) .
		'</th><th>' .
		esc_html( $t( 'Dienste', __( 'Services', 'siteflix-cookie-consent' ) ) ) .
		'</th><th>' .
		esc_html( $t( 'Neu', __( 'New', 'siteflix-cookie-consent' ) ) ) .
		'</th></tr></thead><tbody>';
	foreach ( (array) get_option( 'siteflixcc_history', array() ) as $r ) {
		echo '<tr><td>' .
			esc_html( wp_date( 'd.m.Y H:i', $r['time'] ) ) .
			'</td><td>' .
			(int) $r['pages'] .
			'</td><td>' .
			(int) $r['failed'] .
			'</td><td>' .
			(int) $r['count'] .
			'</td><td>' .
			esc_html( implode( ', ', $r['new'] ) ) .
			'</td></tr>';
	}
	echo '</tbody></table>';
}
function siteflixcc_draft( $lang ) {
	if (
		! current_user_can( 'edit_pages' ) ||
		! in_array( $lang, array( 'de', 'en' ), true )
	) {
		return false;
	}
	$title    = 'de' === $lang ? 'Cookie-Richtlinie' : 'Cookie Policy';
	$existing = get_posts(
		array(
			'post_type'        => 'page',
			'post_status'      => 'any',
			'title'            => $title,
			'suppress_filters' => false,
			'lang'             => '',
		)
	);
	$o        = siteflixcc_options();
	if ( $existing || ! empty( $o['legal_pages'][ $lang ]['cookie_policy'] ) ) {
		return false;
	}
	$id = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'draft',
			'post_title'   => $title,
			'post_content' => '[siteflix_cookie_policy]',
		),
		true,
	);
	if ( is_wp_error( $id ) || ! $id ) {
		return false;
	}
	if ( function_exists( 'pll_set_post_language' ) ) {
		pll_set_post_language( $id, $lang );
	}
	$o['legal_pages'][ $lang ]['cookie_policy'] = $id;
	update_option( 'siteflixcc_options', $o );
	return true;
}
function siteflixcc_css_inventory( $html, &$fonts, &$found, &$budget, $depth = 0 ) {
	if ( $depth > 2 ) {
		return;
	}
	preg_match_all(
		'~(?:@import\s+(?:url\()?|href\s*=\s*)[\x22\x27]?(https://[^\s\x22\x27<>\)]+)~i',
		$html,
		$matches,
	);
	foreach ( array_unique( $matches[1] ) as $url ) {
		$url = html_entity_decode( $url, ENT_QUOTES, 'UTF-8' );
		if ( preg_match( '~^https://fonts\.googleapis\.com/css2?\?~i', $url ) ) {
			if ( count( $fonts ) < 50 ) {
				$fonts[] = $url;
			}
			$found['Google Fonts'] = 'external';
			continue;
		}
		if (
			$budget <= 0 ||
			$depth >= 2 ||
			! preg_match( '~\.css(?:\?|$)~i', $url ) ||
			wp_parse_url( $url, PHP_URL_HOST ) !==
				wp_parse_url( home_url(), PHP_URL_HOST )
		) {
			continue;
		}
		--$budget;
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 3,
				'redirection'         => 0,
				'limit_response_size' => 350000,
			)
		);
		if (
			is_wp_error( $response ) ||
			wp_remote_retrieve_response_code( $response ) !== 200
		) {
			continue;
		}
		$css = wp_remote_retrieve_body( $response );
		foreach ( siteflixcc_catalog() as $name => $rule ) {
			if ( preg_match( $rule[1], $css ) ) {
				$found[ $name ] = $rule[0];
			}
		}
		siteflixcc_css_inventory( $css, $fonts, $found, $budget, $depth + 1 );
	}
}
