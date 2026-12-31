<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

function siteflixcc_run_assistant( $t, $drafts ) {
	// The dashboard verifies the capability and nonce before dispatch.
	siteflixcc_ensure_daily_scan();
	$o = siteflixcc_options();
	if ( ! $o['policy'] ) {
		$o['policy'] = get_privacy_policy_url();
	}
	update_option( 'siteflixcc_options', siteflixcc_prepare_legal( $o ) );
	$created = 0;
	if ( $drafts && empty( $o['cookie_policy'] ) ) {
		foreach ( array( 'de', 'en' ) as $lang ) {
			if ( siteflixcc_draft( $lang ) ) {
				++$created;
			}
		}
	}
	$ok  = siteflixcc_scan_saved();
	$msg = $ok ? esc_html( $t( 'Scan gespeichert.', __( 'Scan saved.', 'siteflix-cookie-consent' ) ) ) :
		esc_html( $t( 'Scan fehlgeschlagen. Seitenzuordnung und Zeitplan separat prüfen.', __( 'Scan failed. Check page assignments and schedule separately.', 'siteflix-cookie-consent' ) ) );
	if ( $drafts ) {
		$msg .= ' · ' . esc_html( $t( 'Neue Entwürfe', __( 'New drafts', 'siteflix-cookie-consent' ) ) ) . ' ' . $created;
	}
	return $msg;
}

function siteflixcc_public_mapping( $o, $lang, $kind ) {
	$id = (int) ( $o['legal_pages'][ $lang ][ $kind ] ?? 0 );
	return $id > 0 && get_post_type( $id ) === 'page' &&
		get_post_status( $id ) === 'publish' && ! get_post_field( 'post_password', $id );
}

function siteflixcc_setup_panel( $o, $r, $t ) {
	$stale  = ! empty( $r['time'] ) && time() - (int) $r['time'] > 2 * DAY_IN_SECONDS;
	$scan   = ! $stale && ! empty( $r['time'] ) && ! get_option( 'siteflixcc_scan_failure' ) &&
		! empty( $r['pages'] ) && ! in_array( 'failed', $r['pages'], true ) &&
		empty( $r['truncated'] );
	$next   = wp_next_scheduled( 'siteflixcc_daily_scan' );
	$hosts = $r['unknown'] ?? array();
	if ( ! $scan ) {
		$host_label = $t( 'Hostprüfung offen – Scan erneut starten', __( 'Host check pending – run the scan again', 'siteflix-cookie-consent' ) );
	} elseif ( $hosts ) {
		$host_label = siteflixcc_host_count_label( $hosts ) . ' · ' . reset( $hosts );
	} else {
		$host_label = $t( 'Keine unbekannten Hosts im Scan', __( 'No unknown hosts in scan', 'siteflix-cookie-consent' ) );
	}
	$checks = array(
		array( esc_html( $t( 'Täglicher Scan geplant', __( 'Daily scan scheduled', 'siteflix-cookie-consent' ) ) ), $next && $next > time() - DAY_IN_SECONDS, 'scan' ),
		array( esc_html( $t( 'Scan innerhalb von 48 Stunden ohne gemeldete Abruffehler', __( 'Scan within 48 hours without reported request errors', 'siteflix-cookie-consent' ) ) ), $scan, 'scan' ),
		array( $host_label, $scan && ! $hosts, 'scan#siteflixcc-hosts' ),
		array( esc_html( $t( 'Kein Complianz-Konflikt erkannt', __( 'No Complianz conflict detected', 'siteflix-cookie-consent' ) ) ), ! siteflixcc_conflict(), 'migration' ),
	);
	foreach ( array( 'de', 'en' ) as $lang ) {
		foreach ( array( 'policy', 'cookie_policy' ) as $kind ) {
			$label    = 'policy' === $kind ? esc_html( $t( 'Datenschutz', __( 'Privacy', 'siteflix-cookie-consent' ) ) ) : esc_html( $t( 'Cookie-Richtlinie', __( 'Cookie policy', 'siteflix-cookie-consent' ) ) );
			$checks[] = array( strtoupper( $lang ) . ' · ' . $label, siteflixcc_public_mapping( $o, $lang, $kind ), 'setup' );
		}
	}
	$done = count(
		array_filter(
			$checks,
			function ( $row ) {
				return $row[1];
			}
		)
	);
	?>
	<section class="siteflixcc-wizard">
	<h2 id="siteflixcc-check-title"><?php echo esc_html( $t( 'Einrichtung prüfen', __( 'Setup checks', 'siteflix-cookie-consent' ) ) ) . ' · ' . esc_html( $done ) . '/' . count( $checks ); ?></h2>
	<progress aria-labelledby="siteflixcc-check-title" max="<?php echo count( $checks ); ?>" value="<?php echo esc_html( $done ); ?>"></progress>
	<?php
	if ( $stale || ( $next && $next < time() - DAY_IN_SECONDS ) ) {
		echo '<p style="background:#fff3dc;padding:12px;border-left:4px solid #ad580a">' .
			esc_html( $t( 'Scan überfällig. Zeitplan und WP-Cron prüfen oder den Dienstescan erneut starten.', __( 'Scan overdue. Check the schedule and WP-Cron or run the service scan again.', 'siteflix-cookie-consent' ) ) ) . '</p>';
	}
	?>
	<ul>
	<?php
	foreach ( $checks as [$label, $ok, $tab] ) {
		echo '<li class="' . ( $ok ? 'siteflixcc-ok' : 'siteflixcc-open' ) . '"><a href="' .
			esc_url( admin_url( 'admin.php?page=siteflix-cookie-consent&tab=' . $tab ) ) . '">' .
			( $ok ? '✓ ' : esc_html( $t( 'Prüfen', __( 'Review', 'siteflix-cookie-consent' ) ) ) . ' · ' ) . esc_html( $label ) . '</a></li>';
	}
	?>
	</ul>
	<p><?php echo esc_html( $t( 'Der Assistent ergänzt fehlende Zuordnungen, prüft den Zeitplan und startet einen Scan. Banner und Blockierung bleiben unverändert.', __( 'The assistant fills missing mappings, checks scheduling and runs a scan. Banner and blocking settings stay unchanged.', 'siteflix-cookie-consent' ) ) ); ?></p>
	<p><?php echo esc_html( $t( 'Die Sprachprüfung zählt nur zugeordnete, veröffentlichte Seiten ohne Passwort. Alternative URLs und Inhalte bitte separat prüfen.', __( 'Language checks count mapped, published pages without passwords only. Review fallback URLs and content separately.', 'siteflix-cookie-consent' ) ) ); ?></p>
	<form method="post" id="siteflixcc-assistant">
	<?php wp_nonce_field( 'siteflixcc_dashboard' ); ?>
	<input type="hidden" name="siteflixcc_action" value="assistant">
	<?php if ( current_user_can( 'edit_pages' ) && empty( $o['cookie_policy'] ) ) { ?>
	<label><input type="checkbox" name="siteflixcc_drafts" value="1"> <?php echo esc_html( $t( 'Fehlende Cookie-Richtlinien auf Deutsch und Englisch als Entwürfe anlegen', __( 'Create missing German and English cookie policies as drafts', 'siteflix-cookie-consent' ) ) ); ?></label>
	<?php } ?>
	<button class="button button-primary" type="submit"><?php echo esc_html( $t( 'Automatisch einrichten', __( 'Run automatic setup', 'siteflix-cookie-consent' ) ) ); ?></button>
	<span role="status" hidden><?php echo esc_html( $t( 'Einrichtung läuft. Bitte diese Seite geöffnet lassen.', __( 'Setup in progress. Keep this page open.', 'siteflix-cookie-consent' ) ) ); ?></span>
	</form></section>
	<?php
	wp_enqueue_script( 'siteflixcc-assistant', plugins_url( 'assistant.js', __FILE__ ), array(), '1.0.15', true );
}
