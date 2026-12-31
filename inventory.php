<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}
function siteflixcc_inventory_urls( $limit = 5 ) {
	$urls = array( home_url( '/' ) );
	if ( $limit <= 1 ) {
		return $urls;
	}
	$groups = array();
	foreach ( array( 'page', 'post' ) as $type ) {
		$groups[] = get_posts(
			array(
				'post_type'        => $type,
				'has_password'     => false,
				'post_status'      => 'publish',
				'numberposts'      => $limit,
				'suppress_filters' => false,
				'lang'             => '',
			)
		);
	}
	for ( $i = 0; $i < $limit && count( $urls ) < $limit; $i++ ) {
		foreach ( $groups as $group ) {
			if ( ! isset( $group[ $i ] ) ) {
				continue;
			}
			$url = get_permalink( $group[ $i ] );
			if ( $url && ! in_array( $url, $urls, true ) ) {
				$urls[] = $url;
			}
		}
	}
	return array_slice( array_unique( $urls ), 0, $limit );
}
function siteflixcc_inventory_scan() {
	$old       = get_option( 'siteflixcc_scan_result', array() );
	$found     = array();
	$unknown   = array();
	$pages     = array();
	$font_urls = array();
	$budget    = 6;
	$evidence  = array();
	$retained  = array();
	$truncated = false;
	foreach (
		siteflixcc_inventory_urls(
			max( 1, min( 25, (int) apply_filters( 'siteflixcc_scan_limit', 15 ) ) ),
		)
		as $url
	) {
		$r = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 8,
				'redirection'         => 0,
				'limit_response_size' => 2000000,
			)
		);
		if ( is_wp_error( $r ) || wp_remote_retrieve_response_code( $r ) !== 200 ) {
			$pages[ $url ] = 'failed';
			if ( isset( $old['evidence'][ $url ] ) ) {
				$evidence[ $url ] = $old['evidence'][ $url ];
				$retained[ $url ] = true;
				$found           += $evidence[ $url ]['services'];
				$unknown         += array_fill_keys( $evidence[ $url ]['hosts'], true );
			}
			continue;
		}
		$pages[ $url ] = 'ok';
		$html          = wp_remote_retrieve_body( $r );
		$signals       = array(
			'banner'  => strpos( $html, '/siteflix-cookie-consent/banner.js' ) !== false,
			'guard'   => strpos( $html, 'siteflixcc-guard' ) !== false,
			'default' => strpos( $html, 'siteflixcc-guard-js-before' ) !== false && strpos( $html, 'ad_personalization' ) !== false,
			'held'    => substr_count( $html, 'data-siteflixcc-category=' ),
		);
		$html          = preg_replace(
			'~<script[^>]+id=[\x22\x27](?:siteflixcc-guard|siteflixcc-guard-js-before|siteflixcc-js-extra)[\x22\x27][^>]*>.*?</script\s*>~is',
			'',
			$html,
		);
		$local         = array();
		$hosts         = array();
		siteflixcc_css_inventory( $html, $font_urls, $local, $budget );
		foreach ( siteflixcc_catalog() as $name => $rule ) {
			if ( preg_match( $rule[1], $html ) ) {
				$local[ $name ] = $rule[0];
			}
		}
		$found           += $local;
		$evidence[ $url ] = array(
			'time'     => time(),
			'services' => $local,
			'hosts'    => array(),
			'signals'  => $signals,
			'response' => siteflixcc_response_indicators( wp_remote_retrieve_cookies( $r ) ),
		);
		if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			continue;
		}
		$p = new WP_HTML_Tag_Processor( $html );
		while ( $p->next_tag() ) {
			if (
				! in_array(
					$p->get_tag(),
					array( 'SCRIPT', 'LINK', 'IFRAME', 'IMG', 'VIDEO', 'AUDIO', 'SOURCE' ),
					true,
				)
			) {
				continue;
			}
			$keys = $p->get_tag() === 'LINK'
				? array( 'href', 'imagesrcset' ) : array( 'src', 'srcset', 'poster' );
			foreach ( $keys as $key ) {
				$raw = $p->get_attribute( 'data-siteflixcc-held-' . $key ) ? $p->get_attribute( 'data-siteflixcc-held-' . $key ) : $p->get_attribute( $key );
				if ( ! $raw && 'src' === $key ) {
					$raw = $p->get_attribute( 'data-siteflixcc-url' );
				}
				if ( 'href' === $key ) {
					$hint = $raw ?: $p->get_attribute( 'data-siteflixcc-google-hint' );
					if ( is_string( $hint ) && siteflixcc_google_connection_hint( $hint, $p->get_attribute( 'rel' ) ) ) {
						$rel = strtolower( trim( $p->get_attribute( 'rel' ) ) );
						$evidence[ $url ]['google_hints'][ $rel ] = ! empty( $raw ) || ! empty( $evidence[ $url ]['google_hints'][ $rel ] );
						continue;
					}
				}
				if ( ! is_string( $raw ) ) {
					continue;
				}
				$urls = array( $raw );
				if ( strpos( $key, 'srcset' ) !== false ) {
					preg_match_all( '~(?:^|,\s*|\s+)((?:https?:)?//[^\s,]+)~i', $raw, $matches );
					$urls = $matches[1];
				}
				foreach ( $urls as $u ) {
					$u = trim( $u );
					if ( strpos( $u, '//' ) === 0 ) {
						$u = 'https:' . $u;
					}
					$host = strtolower( rtrim( (string) wp_parse_url( $u, PHP_URL_HOST ), '.' ) );
					if ( ! $host || strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) === $host ) {
						continue;
					}
					if ( 'fonts.googleapis.com' === $host && count( $font_urls ) < 50 ) {
						$font_urls[] = $u;
					}
					$probe = $host . (string) wp_parse_url( $u, PHP_URL_PATH );
					foreach ( siteflixcc_patterns() as $pattern ) {
						if ( preg_match( $pattern, $probe ) ) {
							continue 2;
						}
					}
					if ( count( $unknown ) >= 100 && ! isset( $unknown[ $host ] ) ) {
						$truncated = true;
						continue;
					}
					$kind = $p->get_tag();
					if ( 'LINK' === $kind ) {
						$rel = strtolower( (string) $p->get_attribute( 'rel' ) );
						if ( in_array( $rel, array( 'stylesheet', 'preload', 'preconnect', 'dns-prefetch', 'canonical', 'alternate', 'icon', 'prefetch', 'modulepreload' ), true ) ) {
							$kind .= ' (' . $rel . ')';
						}
					}
					$evidence[ $url ]['host_types'][ $host ][ $kind ] = true;
					$hosts[ $host ]   = true;
					$unknown[ $host ] = true;
				}
			}
		}
		$evidence[ $url ]['hosts'] = array_keys( $hosts );
	}
	if ( ! in_array( 'ok', $pages, true ) ) {
		update_option( 'siteflixcc_scan_failure', time(), false );
		return false;
	}
	$result = array(
		'time'      => time(),
		'services'  => $found,
		'pages'     => $pages,
		'unknown'   => array_slice( array_keys( $unknown ), 0, 100 ),
		'evidence'  => $evidence,
		'retained'  => $retained,
		'truncated' => $truncated || count( $unknown ) > 100,
		'new_hosts' => array_values( array_diff( array_slice( array_keys( $unknown ), 0, 100 ), $old['unknown'] ?? array() ) ),
		'font_urls' => array_values( array_unique( $font_urls ) ),
		'new'       => array_keys( array_diff_key( $found, $old['services'] ?? array() ) ),
	);
	update_option( 'siteflixcc_scan_result', $result, false );
	delete_option( 'siteflixcc_scan_failure' );
	do_action( 'siteflixcc_scan_completed', $result );
	return true;
}
function siteflixcc_prepare_legal( $o ) {
	$titles = array(
		'de' => array(
			'policy'        => 'Datenschutzerklärung',
			'cookie_policy' => 'Cookie-Richtlinie',
		),
		'en' => array(
			'policy'        => 'Privacy Policy',
			'cookie_policy' => 'Cookie Policy',
		),
	);
	foreach ( $titles as $lang => $items ) {
		foreach ( $items as $kind => $title ) {
			if ( ! empty( $o['legal_pages'][ $lang ][ $kind ] ) ) {
				continue;
			}
			$matches = get_posts(
				array(
					'post_type'        => 'page',
					'post_status'      => 'publish',
					'title'            => $title,
					'numberposts'      => 2,

					'suppress_filters' => false,

					'lang'             => '',
				)
			);
			if ( count( $matches ) === 1 ) {
				$o['legal_pages'][ $lang ][ $kind ] = $matches[0]->ID;
			}
		}
	}
	return $o;
}
function siteflixcc_inventory_status( $t ) {
	echo '<h2>' .
		esc_html( $t( 'Technische Diagnose', __( 'Technical diagnostics', 'siteflix-cookie-consent' ) ) ) .
		'</h2><p>WordPress ' .
		esc_html( get_bloginfo( 'version' ) ) .
		' · PHP ' .
		esc_html( PHP_VERSION ) .
		'</p>';
	foreach (
		array(
			'HTML processor' => class_exists( 'WP_HTML_Tag_Processor' ),
			'WP-Cron'        => ! defined( 'DISABLE_WP_CRON' ) || ! DISABLE_WP_CRON,
			'Divi'           =>
				stripos( wp_get_theme()->get( 'Name' ), 'Divi' ) !== false ||
				stripos( wp_get_theme()->get_template(), 'Divi' ) !== false,
			'Site Kit'       => in_array(
				'google-site-kit/google-site-kit.php',
				(array) get_option( 'active_plugins' ),
				true,
			),
		)
		as $name => $ok
	) {
		echo '<p>' .
			esc_html( $name ) .
			' — ' .
			( $ok
				? esc_html( $t( 'Erkannt / verfügbar', __( 'Detected / available', 'siteflix-cookie-consent' ) ) )
				: esc_html(
					$t( 'Nicht erkannt / deaktiviert', __( 'Not detected / disabled', 'siteflix-cookie-consent' ) )
				) ) .
			'</p>';
	}
}
function siteflixcc_host_count_label( $hosts ) {
	$count = count( $hosts );
	if ( 1 === $count ) {
		return siteflixcc_pro_t( '1 unbekannter Host', __( '1 unknown host', 'siteflix-cookie-consent' ) );
	}
	return $count . ' ' . siteflixcc_pro_t( 'unbekannte Hosts', __( 'unknown hosts', 'siteflix-cookie-consent' ) );
}

function siteflixcc_inventory_report( $r, $t ) {
	if ( get_option( 'siteflixcc_scan_failure' ) ) {
		echo '<p>' .
			esc_html(
				$t( 'Letzter Scan fehlgeschlagen. Frühere Ergebnisse bleiben erhalten.', __( 'Last scan failed. Previous results retained.', 'siteflix-cookie-consent' ) )
			) .
			'</p>';
	}
	echo '<div id="siteflixcc-hosts" tabindex="-1" style="scroll-margin-top:65px;overflow-wrap:anywhere">';
	if ( ! empty( $r['unknown'] ) ) {
		echo '<h3>' . esc_html( siteflixcc_host_count_label( $r['unknown'] ) ) . '</h3>';
		foreach ( $r['unknown'] as $host ) {
			echo '<p><code>' . esc_html( $host ) . '</code></p>';
		}
		echo '<p>' . esc_html( $t( 'Jeder Host zählt hier einmal. Der HTML-Verweis allein belegt keinen Datenabruf. Öffne eine Seite unten und prüfe im Netzwerk-Tab des Browsers, ob vor der Zustimmung eine Anfrage erfolgt.', __( 'Each host is counted once. An HTML reference alone does not prove a request occurred. Expand a page below and check the browser Network panel for requests before consent.', 'siteflix-cookie-consent' ) ) ) . '</p>';
	}
	echo '</div>';
	siteflixcc_cookie_report( $r, $t );
	echo '<h3>' . esc_html( $t( 'Fundstellen pro Seite', __( 'Findings by page', 'siteflix-cookie-consent' ) ) ) . '</h3>';
	foreach ( $r['pages'] ?? array() as $url => $status ) {
		$row    = $r['evidence'][ $url ] ?? null;
		$failed = 'ok' !== $status;
		$active_hint = in_array( true, $row['google_hints'] ?? array(), true );
		$label  = $failed ? esc_html( $t( 'Abruf fehlgeschlagen', __( 'Request failed', 'siteflix-cookie-consent' ) ) ) : esc_html( $t( 'Geprüft', __( 'Checked', 'siteflix-cookie-consent' ) ) );
		if ( ! $failed && $active_hint ) {
			$label = $t( 'Google-Verbindungshinweis prüfen', __( 'Review Google connection hint', 'siteflix-cookie-consent' ) );
		}
		if ( ! $failed && ! empty( $row['hosts'] ) ) {
			$label = $t( 'Host prüfen', __( 'Review host', 'siteflix-cookie-consent' ) );
		}
		echo '<details style="background:white;padding:12px;margin:6px 0;overflow-wrap:anywhere;border-left:4px solid ' .
			( $failed || $active_hint || ! empty( $row['hosts'] ) ? '#bb5210' : '#167869' ) . '"><summary style="cursor:pointer"><strong>' .
			esc_html( $label ) . '</strong> · ' . esc_html( $url );
		if ( ! $row ) {
			echo '</summary><p>' . esc_html( $t( 'Keine Detaildaten vorhanden.', __( 'No details available.', 'siteflix-cookie-consent' ) ) ) . '</p></details>';
			continue;
		}
		echo ' · ' . count( $row['services'] ) . ' ' . esc_html( 1 === count( $row['services'] ) ? $t( 'Dienst', __( 'Service', 'siteflix-cookie-consent' ) ) : $t( 'Dienste', __( 'Services', 'siteflix-cookie-consent' ) ) ) .
			' · ' . esc_html( siteflixcc_host_count_label( $row['hosts'] ) );
		if ( ! empty( $row['hosts'] ) ) {
			echo ' · <code>' . esc_html( reset( $row['hosts'] ) ) . '</code>';
		}
		if ( $failed ) {
			echo ' · ' . esc_html( $t( 'Früherer Stand vom', __( 'Previous findings from', 'siteflix-cookie-consent' ) ) ) .
			' ' . esc_html( wp_date( 'Y-m-d H:i', $row['time'] ) );
		}
		echo '</summary><ul>';
		if ( isset( $row['response'] ) ) {
			echo '<li>Set-Cookie · ' . esc_html( implode( ', ', $row['response']['families'] ) ? implode( ', ', $row['response']['families'] ) : '—' ) .
				' · ' . esc_html( $t( 'Weitere', __( 'Other', 'siteflix-cookie-consent' ) ) ) . ' ' . (int) $row['response']['other'] . '</li>';
		}
		foreach ( $row['services'] as $name => $category ) {
			echo '<li>' . esc_html( $name . ' · ' . $category ) . '</li>';
		}
		foreach ( $row['google_hints'] ?? array() as $rel => $active ) {
			$status = $active ? $t( 'Im HTML aktiv – Cache und Filter prüfen', __( 'Active in HTML – check cache and filters', 'siteflix-cookie-consent' ) ) : $t( 'Im HTML entfernt', __( 'Removed from HTML', 'siteflix-cookie-consent' ) );
			echo '<li>googletagmanager.com · ' . esc_html( $rel ) . ' · ' . esc_html( $status ) . '</li>';
		}
		foreach ( $row['hosts'] as $host ) {
			$types = array_keys( $row['host_types'][ $host ] ?? array() );
			echo '<li><code>' . esc_html( $host ) . '</code> · ' . esc_html( $types ? implode( ', ', $types ) : $t( 'Für Details erneut scannen', __( 'Rescan for details', 'siteflix-cookie-consent' ) ) ) . '</li>';
		}
		echo '</ul></details>';
	}
}
