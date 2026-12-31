<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}
function siteflixcc_pro_t( $de, $en ) {
	return esc_html(
		strpos( get_user_locale(), 'de' ) === 0
			? $de
			: $en,
	);
}
function siteflixcc_pro_days() {
	return max( 1, min( 90, (int) get_option( 'siteflixcc_pro_days', 30 ) ) );
}
function siteflixcc_pro_clear( $all = false ) {
	global $wpdb;
	$table = $wpdb->prefix . 'siteflixcc_daily';
	if ( ! get_option( 'siteflixcc_pro_schema' ) ) {
		return;
	}
	if ( $all ) {
		$removed = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) );
	} else {
		$removed = $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE day_utc < %s',
				$table,
				gmdate( 'Y-m-d', time() - ( siteflixcc_pro_days() - 1 ) * DAY_IN_SECONDS ),
			),
		);
	}
	if ( $all || $removed ) {
		wp_cache_delete( 'daily', 'siteflix_cookie_consent' );
	}
}
add_action( 'siteflixcc_daily_scan', 'siteflixcc_pro_clear', 1, 0 );
function siteflixcc_pro_setup() {
	global $wpdb;
	$table = $wpdb->prefix . 'siteflixcc_daily';
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta(
		"CREATE TABLE $table (
 day_utc date NOT NULL,
 choice tinyint unsigned NOT NULL,
 total bigint unsigned NOT NULL DEFAULT 0,
 PRIMARY KEY  (day_utc,choice)
 ) " .
			$wpdb->get_charset_collate() .
			';',
	);
	if (
		$wpdb->get_var(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ),
		) !== $table
	) {
		return false;
	}
	update_option( 'siteflixcc_pro_schema', 1, false );
	return true;
}
add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'siteflix-consent/v1',
			'/count',
			array(
				'methods'             => 'POST',
				'permission_callback' => function ( $req ) {
					return function_exists( 'siteflixcc_active' ) &&
						siteflixcc_active() &&
						get_option( 'siteflixcc_pro_count' ) &&
						get_option( 'siteflixcc_pro_schema' ) &&
						$req->is_json_content_type() &&
						strlen( (string) $req->get_body() ) <= 128 &&
						$req->get_header( 'origin' ) ===
							wp_parse_url( home_url(), PHP_URL_SCHEME ) .
								'://' .
								wp_parse_url( home_url(), PHP_URL_HOST ) .
								( wp_parse_url( home_url(), PHP_URL_PORT )
									? ':' . wp_parse_url( home_url(), PHP_URL_PORT )
									: '' );
				},
				'callback'            => function ( $req ) {
					global $wpdb;
					$data = $req->get_json_params();
					$v    = $data['choice'] ?? null;
					if ( ! is_array( $data ) || count( $data ) !== 1 || ! is_int( $v ) || $v < 0 || $v > 7 ) {
						return new WP_Error(
							'choice',
							'Invalid choice',
							array(
								'status' => 400,
							)
						);
					}
					$table = $wpdb->prefix . 'siteflixcc_daily';
					$ok    = $wpdb->query(
						$wpdb->prepare(
							'INSERT INTO %i (day_utc,choice,total) VALUES (%s,%d,1) ON DUPLICATE KEY UPDATE total=total+1',
							$table,
							gmdate( 'Y-m-d' ),
							$v,
						),
					);
					wp_cache_delete( 'daily', 'siteflix_cookie_consent' );
					return new WP_REST_Response( null, false === $ok ? 503 : 204 );
				},
			)
		);
	}
);
add_action(
	'wp_enqueue_scripts',
	function () {
		if (
			! function_exists( 'siteflixcc_active' ) ||
			! siteflixcc_active() ||
			! get_option( 'siteflixcc_pro_count' )
		) {
			return;
		}
		$url = wp_json_encode(
			rest_url( 'siteflix-consent/v1/count' ),
			JSON_HEX_TAG,
		);
		wp_add_inline_script(
			'siteflixcc',
			"document.addEventListener('siteflixcc:consent',function(e){const d=e.detail;fetch($url,{method:'POST',credentials:'omit',mode:'same-origin',redirect:'error',cache:'no-store',referrerPolicy:'no-referrer',keepalive:true,headers:{'Content-Type':'application/json'},body:JSON.stringify({choice:Number(d.analytics)+2*Number(d.marketing)+4*Number(d.external)})}).catch(()=>{})});",
			'before',
		);
	},
	30,
);
function siteflixcc_pro_rows() {
	global $wpdb;
	if ( ! get_option( 'siteflixcc_pro_schema' ) ) {
		return array();
	}
	siteflixcc_pro_clear();
	$rows = wp_cache_get( 'daily', 'siteflix_cookie_consent' );
	if ( false === $rows ) {
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT day_utc,choice,total FROM %i ORDER BY day_utc DESC,choice ASC', $wpdb->prefix . 'siteflixcc_daily' ),
			ARRAY_A,
		);
		if ( is_array( $rows ) ) {
			wp_cache_set( 'daily', $rows, 'siteflix_cookie_consent', MINUTE_IN_SECONDS );
		}
	}
	return is_array( $rows ) ? $rows : array();
}
add_action(
	'admin_post_siteflixcc_counts',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'siteflixcc_counts' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="siteflix-counts.csv"' );
		$f = fopen( 'php://output', 'w' );
		fputcsv(
			$f,
			array( 'UTC', 'Analytics', 'Marketing', 'External', 'Events' ),
			',',
			'"',
			'',
		);
		foreach ( siteflixcc_pro_rows() as $r ) {
			if ( ! preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', (string) $r['day_utc'] ) ) {
				continue;
			}
			$n = (int) $r['choice'];
			fputcsv(
				$f,
				array(
					$r['day_utc'],
					$n & 1,
					( $n >> 1 ) & 1,
					( $n >> 2 ) & 1,
					(int) $r['total'],
				),
				',',
				'"',
				'',
			);
		}
		fflush( $f );
		exit();
	}
);
function siteflixcc_pro_summary( $rows, $today, $days ) {
	$result = array(
		'events'     => 0,
		'choices'    => array( 0, 0, 0 ),
		'categories' => array( 0, 0, 0 ),
		'daily'      => array(),
	);
	for ( $i = $days - 1; $i >= 0; $i-- ) {
		$result['daily'][ gmdate( 'Y-m-d', $today - $i * DAY_IN_SECONDS ) ] = 0;
	}
	foreach ( $rows as $row ) {
		$date = $row['day_utc'] ?? '';
		if ( ! isset( $result['daily'][ $date ] ) ||
			! preg_match( '/^[0-7]$/D', (string) ( $row['choice'] ?? '' ) ) ||
			! preg_match( '/^[0-9]+$/D', (string) ( $row['total'] ?? '' ) ) ) {
			continue;
		}
		$mask                      = (int) $row['choice'];
		$count                     = (int) $row['total'];
		$result['daily'][ $date ] += $count;
		$result['events']         += $count;
		$result['choices'][ 7 === $mask ? 2 : ( 0 === $mask ? 0 : 1 ) ] += $count;
		foreach ( array( 1, 2, 4 ) as $index => $bit ) {
			if ( $mask & $bit ) {
				$result['categories'][ $index ] += $count;
			}
		}
	}
	return $result;
}
function siteflixcc_pro_insights( $rows ) {
	$days      = siteflixcc_pro_days();
	$requested = isset( $_GET['siteflixcc_view'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['siteflixcc_view'] ) ), 'siteflixcc_view' ) ? absint( $_GET['siteflixcc_period'] ?? 7 ) : 7;
	$span      = min( $days, max( 1, $requested ) );
	$summary   = siteflixcc_pro_summary( $rows, time(), $span );
	$total     = $summary['events'];
	echo '<section style="margin:20px 0"><h3>' . esc_html( siteflixcc_pro_t( 'Zeitraum bis heute', __( 'Period ending today', 'siteflix-cookie-consent' ) ) ) . ' · UTC</h3>';
	foreach ( array_unique( array( min( 7, $days ), min( 30, $days ), $days ) ) as $n ) {
		echo '<a class="button ' . ( $n === $span ? 'button-primary' : '' ) . '" href="' .
			esc_url( admin_url( 'admin.php?page=siteflix-cookie-consent&tab=stats&siteflixcc_period=' . $n . '&siteflixcc_view=' . wp_create_nonce( 'siteflixcc_view' ) ) ) . '">' .
			esc_html( $n ) . ' ' . esc_html( siteflixcc_pro_t( 'Tage', __( 'Days', 'siteflix-cookie-consent' ) ) ) . '</a> ';
	}
	echo '<p>' . esc_html( array_key_first( $summary['daily'] ) . ' – ' . array_key_last( $summary['daily'] ) ) . '</p>';
	echo '<div style="background:#112e50;color:white;padding:20px;border-radius:12px"><strong style="font-size:26px">' .
		esc_html( number_format_i18n( $total ) ) . '</strong> · ' . esc_html( siteflixcc_pro_t( 'Gespeicherte Entscheidungen', __( 'Recorded choices', 'siteflix-cookie-consent' ) ) ) . '</div>';
	if ( ! $total ) {
		echo '<p>' . esc_html( siteflixcc_pro_t( 'Keine Zählungen in diesem Zeitraum.', __( 'No counts in this period.', 'siteflix-cookie-consent' ) ) ) . '</p></section>';
		return;
	}
	$groups = array(
		'choices'    => array( esc_html( siteflixcc_pro_t( 'Nur notwendige', __( 'Necessary only', 'siteflix-cookie-consent' ) ) ), esc_html( siteflixcc_pro_t( 'Individuell', __( 'Custom', 'siteflix-cookie-consent' ) ) ), esc_html( siteflixcc_pro_t( 'Alle', __( 'All', 'siteflix-cookie-consent' ) ) ) ),
		'categories' => array( esc_html( siteflixcc_pro_t( 'Statistik', __( 'Analytics', 'siteflix-cookie-consent' ) ) ), 'Marketing', esc_html( siteflixcc_pro_t( 'Externe Medien', __( 'External media', 'siteflix-cookie-consent' ) ) ) ),
	);
	foreach ( $groups as $key => $names ) {
		echo '<h3>' . ( 'choices' === $key ? esc_html( siteflixcc_pro_t( 'Auswahl', __( 'Choices', 'siteflix-cookie-consent' ) ) ) :
			esc_html( siteflixcc_pro_t( 'Freigegebene Kategorien je Speicherung (Mehrfachauswahl)', __( 'Categories allowed per save (multiple selections)', 'siteflix-cookie-consent' ) ) ) ) . '</h3>';
		foreach ( $names as $i => $label ) {
			$n = $summary[ $key ][ $i ];
			echo '<p><label>' . esc_html( $label ) . ' · ' . esc_html( number_format_i18n( $n ) ) . ' · ' .
				esc_html( number_format_i18n( 100 * $n / $total, 1 ) ) . '%<progress style="display:block;width:100%;accent-color:#127769" max="' .
				esc_html( $total ) . '" value="' . esc_html( $n ) . '"></progress></label></p>';
		}
	}
	$max = max( $summary['daily'] );
	echo '<details><summary style="cursor:pointer">' .
		esc_html( siteflixcc_pro_t( 'Tagesverlauf anzeigen', __( 'Show daily activity', 'siteflix-cookie-consent' ) ) ) . '</summary><table class="widefat striped"><thead><tr><th>UTC</th><th>' .
		esc_html( siteflixcc_pro_t( 'Speicherungen', __( 'Saves', 'siteflix-cookie-consent' ) ) ) . '</th></tr></thead><tbody>';
	foreach ( array_reverse( $summary['daily'], true ) as $date => $n ) {
		echo '<tr><th scope="row">' . esc_html( $date ) . '</th><td><progress aria-hidden="true" style="width:65%" max="' .
			esc_html( $max ) . '" value="' . esc_html( $n ) . '"></progress> ' . esc_html( number_format_i18n( $n ) ) . '</td></tr>';
	}
	echo '</tbody></table></details></section>';
}
function siteflixcc_pro_report() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( isset( $_POST['siteflixcc_stats'] ) ) {
		check_admin_referer( 'siteflixcc_stats' );
		if ( 'clear' === $_POST['siteflixcc_stats'] ) {
			update_option( 'siteflixcc_pro_count', 0 );
			siteflixcc_pro_clear( true );
		} else {
			update_option(
				'siteflixcc_pro_days',
				min( 90, max( 1, absint( $_POST['days'] ?? 30 ) ) ),
			);
			$enable = isset( $_POST['count'] );
			if ( $enable && ! siteflixcc_pro_setup() ) {
				echo '<p>' .
					esc_html( siteflixcc_pro_t( 'Tabelle fehlt', __( 'Table unavailable', 'siteflix-cookie-consent' ) ) ) .
					'</p>';
				$enable = false;
			}
			update_option( 'siteflixcc_pro_count', (int) $enable );
		}
	}
	echo '<div class="wrap" style="max-width:900px;background:white;border-radius:16px;padding:24px"><h2>' .
		esc_html( siteflixcc_pro_t( 'Lokale Auswahlstatistik', __( 'Local choice statistics', 'siteflix-cookie-consent' ) ) ) .
		'</h2><p>' .
		esc_html(
			siteflixcc_pro_t( 'Zählt Speichervorgänge pro UTC-Tag. Keine Besucher-ID. Mehrfachzählungen und künstliche Meldungen möglich. Serverlogs separat prüfen. Nach Änderungen Cache leeren.', __( 'Counts saves per UTC day. No visitor ID. Repeated or fabricated counts are possible. Review server logs separately. Clear caches after changes.', 'siteflix-cookie-consent' ) )
		) .
		'</p><form method="post">';
	wp_nonce_field( 'siteflixcc_stats' );
	echo '<label><input type="checkbox" name="count" ' .
		checked( get_option( 'siteflixcc_pro_count' ), 1, false ) .
		'>' .
		esc_html( siteflixcc_pro_t( 'Zählung aktivieren', __( 'Enable counting', 'siteflix-cookie-consent' ) ) ) .
		'</label> <label>' .
		esc_html( siteflixcc_pro_t( 'Tage', __( 'Days', 'siteflix-cookie-consent' ) ) ) .
		' <input name="days" type="number" min="1" max="90" value="' .
		esc_html( siteflixcc_pro_days() ) .
		'"></label> <button class="button button-primary" name="siteflixcc_stats" value="save">' .
		esc_html( siteflixcc_pro_t( 'Speichern', __( 'Save', 'siteflix-cookie-consent' ) ) ) .
		'</button> <button class="button" name="siteflixcc_stats" value="clear">' .
		esc_html( siteflixcc_pro_t( 'Stoppen und Zahlen löschen', __( 'Stop and erase counts', 'siteflix-cookie-consent' ) ) ) .
		'</button></form>';
	siteflixcc_pro_insights( (array) siteflixcc_pro_rows() );
	echo '<a class="button" href="' .
		esc_url(
			wp_nonce_url(
				admin_url( 'admin-post.php?action=siteflixcc_counts' ),
				'siteflixcc_counts',
			),
		) .
		'">CSV · UTC · ' . esc_html( siteflixcc_pro_t( 'Gesamter Speicherzeitraum', __( 'Full retention period', 'siteflix-cookie-consent' ) ) ) . '</a></div>';
}
function siteflixcc_pro_coverage() {
	$scan     = get_option( 'siteflixcc_scan_result', array() );
	$profiles = get_option( 'siteflixcc_profiles', array() );
	$services = $scan['services'] ?? array();
	$approved = 0;
	$items    = array();
	foreach ( $services as $name => $category ) {
		$item   = $profiles[ $name ] ?? array();
		$active = ! empty( $item['public'] );
		if ( $active ) {
			++$approved;
		}
		$status  = $active ? ( ( $item['draft'] ?? array() ) === $item['public'] ?
			esc_html( siteflixcc_pro_t( 'Freigegeben', __( 'Approved', 'siteflix-cookie-consent' ) ) ) : esc_html( siteflixcc_pro_t( 'Neuerer Entwurf', __( 'Newer draft', 'siteflix-cookie-consent' ) ) ) ) :
			( isset( $item['draft'] ) ? esc_html( siteflixcc_pro_t( 'Entwurf', __( 'Draft', 'siteflix-cookie-consent' ) ) ) : esc_html( siteflixcc_pro_t( 'Offen', __( 'Pending', 'siteflix-cookie-consent' ) ) ) );
		$slug    = sanitize_title( $name );
		$url     = admin_url( 'admin.php?page=siteflix-cookie-consent&tab=services&entry=' . $slug . '&siteflixcc_view=' . wp_create_nonce( 'siteflixcc_view' ) ) . '#siteflixcc-' . $slug;
		$items[] = '<tr><td><a href="' . esc_url( $url ) . '">' . esc_html( $name ) .
			'</a></td><td>' . $status . '</td></tr>';
	}
	echo '<section class="wrap" style="padding:18px;background:#fff;border-radius:12px"><h2>' .
		esc_html( siteflixcc_pro_t( 'Freigaben für erkannte Dienste', __( 'Approvals for detected services', 'siteflix-cookie-consent' ) ) ) . '</h2>';
	if ( ! $items ) {
		echo '<p>' . esc_html( siteflixcc_pro_t( 'Keine Scan-Treffer vorhanden.', __( 'No scan matches available.', 'siteflix-cookie-consent' ) ) ) . '</p></section>';
		return;
	}
	if ( get_option( 'siteflixcc_scan_failure' ) || in_array( 'failed', $scan['pages'] ?? array(), true ) ) {
		echo '<p>' . esc_html( siteflixcc_pro_t( 'Unvollständiger Scan. Ältere Ergebnisse möglich.', __( 'Incomplete scan. Earlier findings may be included.', 'siteflix-cookie-consent' ) ) ) . '</p>';
	}
	echo '<label>' . esc_html( $approved ) . ' / ' . count( $items ) . ' ' .
		esc_html( siteflixcc_pro_t( 'Beschreibungen freigegeben', __( 'descriptions approved', 'siteflix-cookie-consent' ) ) ) .
		'<progress style="display:block;width:100%;accent-color:#127769" max="' . count( $items ) .
		'" value="' . esc_html( $approved ) . '"></progress></label><table class="widefat striped"><thead><tr><th>' .
		esc_html( siteflixcc_pro_t( 'Dienst bearbeiten', __( 'Edit service', 'siteflix-cookie-consent' ) ) ) . '</th><th>Status</th></tr></thead><tbody>' .
		wp_kses_post( implode( '', $items ) ) . '</tbody></table></section>';
}
add_action(
	'siteflixcc_scan_completed',
	function ( $r ) {
		$previous = get_option( 'siteflixcc_pro_new_services', array() );
		$log      = $previous['log'] ?? array();
		if ( ! $log && ! empty( $previous['services'] ) ) {
			$log[] = array(
				'time'     => $previous['time'],
				'services' => $previous['services'],
				'hosts'    => array(),
			);
		}
		if ( empty( $r['new'] ) && empty( $r['new_hosts'] ) ) {
			return;
		}
		$entry = array(
			'time'     => $r['time'] ?? time(),
			'services' => array_values( $r['new'] ?? array() ),
			'hosts'    => array_values( $r['new_hosts'] ?? array() ),
			'partial'  => in_array( 'failed', $r['pages'] ?? array(), true ) || ! empty( $r['truncated'] ),
		);
		array_unshift( $log, $entry );
		update_option( 'siteflixcc_pro_new_services', $entry + array( 'log' => array_slice( $log, 0, 30 ) ), false );
	}
);
function siteflixcc_history_panel( $entries, $scan, $failure ) {
	$time = (int) ( $scan['time'] ?? 0 );
	$valid = ! $failure && $time > 0 && $time <= time() && time() - $time <= 2 * DAY_IN_SECONDS
		&& ! empty( $scan['pages'] ) && ! array_diff( array_values( $scan['pages'] ), array( 'ok' ) )
		&& empty( $scan['retained'] ) && empty( $scan['truncated'] )
		&& is_array( $scan['unknown'] ?? null ) && is_array( $scan['services'] ?? null );
	$stamp = $time ? wp_date( 'd.m.Y H:i', $time ) : '';
	echo '<h2>' . esc_html( siteflixcc_pro_t( 'Letzter gespeicherter Scan', __( 'Last saved scan', 'siteflix-cookie-consent' ) ) ) . ' · ' . esc_html( $stamp ) . '</h2>';
	if ( $valid ) {
		echo '<p><strong>' . esc_html( siteflixcc_host_count_label( $scan['unknown'] ) ) . '</strong> · ' .
			esc_html( siteflixcc_pro_t( 'Erkannte Dienste', __( 'Detected services', 'siteflix-cookie-consent' ) ) ) . ' · ' . count( $scan['services'] ) . '</p>';
		foreach ( $scan['unknown'] as $host ) {
			echo '<p><code>' . esc_html( $host ) . '</code></p>';
		}
	} else {
		echo '<p>' . esc_html( siteflixcc_pro_t( 'Kein vollständiger, aktueller Vergleich möglich. Bitte erneut scannen.', __( 'No complete, recent comparison available. Please scan again.', 'siteflix-cookie-consent' ) ) ) . '</p>';
	}
	echo '<h3>' . esc_html( siteflixcc_pro_t( 'Verlauf der Diensthinweise', __( 'Service finding history', 'siteflix-cookie-consent' ) ) ) . '</h3>';
	echo '<p>' . esc_html( siteflixcc_pro_t( 'Die letzten 30 Scans mit neuen Hinweisen. Der Vergleich bezieht sich nur auf die zuletzt geprüften Seiten.', __( 'Last 30 scans with new findings. The comparison covers only the pages checked in the last scan.', 'siteflix-cookie-consent' ) ) ) . '</p>';
	if ( ! $entries ) {
		echo '<p>' . esc_html( siteflixcc_pro_t( 'Noch keine Hinweise im Verlauf.', __( 'No findings in history yet.', 'siteflix-cookie-consent' ) ) ) . '</p>';
	}
	foreach ( $entries as $entry ) {
		$compare = $valid && ! empty( $entry['time'] ) && $entry['time'] <= $time;
		$hosts = $entry['hosts'] ?? array();
		$services = $entry['services'] ?? array();
		$present = $compare ? count( array_intersect( $hosts, $scan['unknown'] ) ) + count( array_intersect( $services, array_keys( $scan['services'] ) ) ) : 0;
		$pending = siteflixcc_pro_t( 'Status offen', __( 'Status pending', 'siteflix-cookie-consent' ) );
		$past = siteflixcc_pro_t( 'Nur im Verlauf', __( 'History only', 'siteflix-cookie-consent' ) );
		$active = siteflixcc_pro_t( 'Im letzten Scan enthalten', __( 'Present in last scan', 'siteflix-cookie-consent' ) );
		$label = $compare ? $past : $pending;
		if ( $present ) {
			$label = $active . ' · ' . $present . '/' . ( count( $hosts ) + count( $services ) );
		}
		echo '<details><summary><strong>' . esc_html( wp_date( 'd.m.Y H:i', $entry['time'] ) ) . '</strong> · ' . esc_html( $label );
		if ( ! empty( $entry['partial'] ) ) {
			echo ' · ' . esc_html( siteflixcc_pro_t( 'Damals unvollständig', __( 'Original scan incomplete', 'siteflix-cookie-consent' ) ) );
		}
		echo '</summary>';
		foreach ( $services as $name ) {
			$status = $compare ? ( isset( $scan['services'][ $name ] ) ? $active : $past ) : $pending;
			echo '<p>' . esc_html( $name ) . ' · ' . esc_html( $status ) . '</p>';
		}
		foreach ( $hosts as $host ) {
			$status = $pending;
			if ( $compare ) {
				$status = in_array( $host, $scan['unknown'], true )
					? siteflixcc_pro_t( 'Weiterhin unbekannt', __( 'Still unknown', 'siteflix-cookie-consent' ) )
					: siteflixcc_pro_t( 'Im letzten Scan nicht mehr als unbekannt gemeldet', __( 'No longer reported as unknown in the last scan', 'siteflix-cookie-consent' ) );
			}
			echo '<p><code>' . esc_html( $host ) . '</code> · ' . esc_html( $status ) . '</p>';
		}
		echo '</details>';
	}
}

function siteflixcc_pro_admin() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	if ( function_exists( 'siteflixcc_profile_change' ) ) {
		siteflixcc_pro_coverage();
	}
	if ( function_exists( 'siteflixcc_cookie_summary' ) && siteflixcc_cookie_summary( get_option( 'siteflixcc_scan_result', array() ) )['pages'] ) {
		echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=siteflixcc_response_csv' ), 'siteflixcc_response_csv' ) ) .
			'">' . esc_html( siteflixcc_pro_t( 'Cookie-Hinweise als CSV', __( 'Cookie indicators CSV', 'siteflix-cookie-consent' ) ) ) . '</a></p>';
	}
	siteflixcc_pro_report();
	$r = get_option( 'siteflixcc_pro_new_services', array() );
	echo '<div class="wrap"><p>' .
		esc_html(
			siteflixcc_pro_t( 'HTML-Scan bis 15 Seiten. Browserprüfung erforderlich.', __( 'Extended HTML inventory: up to 15 pages. Browser verification is still required.', 'siteflix-cookie-consent' ) )
		) .
		'</p>';
	$entries = $r['log'] ?? ( $r ? array( $r ) : array() );
	siteflixcc_history_panel( $entries, get_option( 'siteflixcc_scan_result', array() ), get_option( 'siteflixcc_scan_failure' ) );
	echo '<p>' . esc_html( siteflixcc_pro_t( 'Aktuelles Dienstinventar', __( 'Current service inventory', 'siteflix-cookie-consent' ) ) ) . '</p>';
	echo '<p><a class="button" href="' .
		esc_url(
			wp_nonce_url(
				admin_url( 'admin-post.php?action=siteflixcc_pro_export' ),
				'siteflixcc_pro_export',
			),
		) .
		'">CSV</a></p></div>';
}
add_action(
	'admin_post_siteflixcc_pro_export',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'siteflixcc_pro_export' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="siteflix-services.csv"' );
		$f = fopen( 'php://output', 'w' );
		fputcsv( $f, array( 'Service', 'Category' ), ',', '"', '' );
		foreach (
		get_option( 'siteflixcc_scan_result', array() )['services'] ?? array()
		as $name => $category
		) {
			fputcsv( $f, array( $name, $category ), ',', '"', '' );
		}
		fflush( $f );
		exit();
	}
);

add_action(
	'admin_post_siteflixcc_response_csv',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'siteflixcc_cookie_summary' ) ) {
			wp_die( 'Forbidden', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'siteflixcc_response_csv' );
		$scan  = get_option( 'siteflixcc_scan_result', array() );
		$stats = siteflixcc_cookie_summary( $scan );
		if ( ! $stats['pages'] ) {
			wp_die( 'No scan data' );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="siteflix-cookie-indicators.csv"' );
		$f = fopen( 'php://output', 'w' );
		fputcsv( $f, array( 'Last saved scan UTC', 'Coverage', 'Metric', 'Count' ), ',', '"', '' );
		$date     = gmdate( 'Y-m-d H:i:s', (int) $scan['time'] );
		$coverage = get_option( 'siteflixcc_scan_failure' ) ? 'previous' :
		( in_array( 'failed', $scan['pages'], true ) ? 'partial' : 'sample' );
		fputcsv( $f, array( $date, $coverage, 'Pages checked', (int) $stats['pages'] ), ',', '"', '' );
		fputcsv( $f, array( $date, $coverage, 'Other cookie entries', (int) $stats['other'] ), ',', '"', '' );
		foreach ( $stats['families'] as $label => $count ) {
			if ( preg_match( '/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $label ) ) {
				fputcsv( $f, array( $date, $coverage, 'Pages with ' . $label, (int) $count ), ',', '"', '' );
			}
		}
		fflush( $f );
		exit;
	}
);
