<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}
function siteflixcc_admin() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$de     = strpos( get_user_locale(), 'de' ) === 0;
	$t      = function ( $a, $b ) use ( $de ) {

		return esc_html( $de ? $a : $b );
	};
	$notice = '';
	if ( isset( $_POST['siteflixcc_action'] ) ) {
		check_admin_referer( 'siteflixcc_dashboard' );
		$action = sanitize_key( wp_unslash( $_POST['siteflixcc_action'] ) );
		if ( 'assistant' === $action ) {
			$notice = siteflixcc_run_assistant( $t, ! empty( $_POST['siteflixcc_drafts'] ) );
		}
		if ( 'unlink' === $action ) {
			delete_option( 'siteflixcc_local_fonts' );
			$notice = esc_html(
				$t( 'Zuordnung entfernt. Cache leeren.', __( 'Mapping removed. Purge caches.', 'siteflix-cookie-consent' ) )
			);
		}
		if ( in_array( $action, array( 'de', 'en' ), true ) ) {
			$notice = siteflixcc_draft( $action )
				? esc_html(
					$t( 'Entwurf erstellt. Sprache und Inhalt prüfen.', __( 'Draft created. Check language and content.', 'siteflix-cookie-consent' ) )
				)
				: esc_html(
					$t( 'Kein Entwurf erstellt. Vorhandene Seiten und Rechte prüfen.', __( 'No draft created. Check existing pages and permissions.', 'siteflix-cookie-consent' ) )
				);
		}
		if ( 'fonts' === $action ) {
			$n      = siteflixcc_font_import();
			$notice =
				false === $n
					? esc_html( $t( 'Font-Import fehlgeschlagen.', __( 'Font import failed.', 'siteflix-cookie-consent' ) ) )
					: esc_html(
						$t( 'Lokale CSS-Dateien importiert: ', __( 'Local CSS files imported: ', 'siteflix-cookie-consent' ) )
					) . (int) $n;
		}
		if ( 'scan' === $action ) {
			$notice = siteflixcc_scan_saved()
				? esc_html( $t( 'Scan gespeichert.', __( 'Scan saved.', 'siteflix-cookie-consent' ) ) )
				: esc_html( $t( 'Scan fehlgeschlagen.', __( 'Scan failed.', 'siteflix-cookie-consent' ) ) );
		}
		if ( 'prepare' === $action ) {
			$o = siteflixcc_options();
			if ( ! $o['policy'] ) {
				$o['policy'] = get_privacy_policy_url();
			}
			$o = siteflixcc_prepare_legal( $o );
			update_option( 'siteflixcc_options', $o );
			$notice = esc_html(
				$t( 'Datenschutzlink vorbereitet.', __( 'Privacy link prepared.', 'siteflix-cookie-consent' ) )
			);
		}
	}
	$o    = siteflixcc_options();
	$r    = get_option( 'siteflixcc_scan_result', array() );
	$tabs = array(
		'wizard'    => esc_html( $t( 'Schnellstart', __( 'Quick setup', 'siteflix-cookie-consent' ) ) ),
		'overview'  => esc_html( $t( 'Übersicht', __( 'Overview', 'siteflix-cookie-consent' ) ) ),
		'setup'     => esc_html( $t( 'Einrichtung', __( 'Setup', 'siteflix-cookie-consent' ) ) ),
		'scan'      => esc_html( $t( 'Dienstescan', __( 'Service scan', 'siteflix-cookie-consent' ) ) ),
		'services'  => esc_html( $t( 'Dienste verwalten', __( 'Manage services', 'siteflix-cookie-consent' ) ) ),
		'fonts'     => esc_html( $t( 'Schriftarten', __( 'Fonts', 'siteflix-cookie-consent' ) ) ),
		'banner'    => esc_html( $t( 'Banner', __( 'Banner', 'siteflix-cookie-consent' ) ) ),
		'stats'     => esc_html( $t( 'Berichte', __( 'Reports', 'siteflix-cookie-consent' ) ) ),
		'migration' => esc_html( $t( 'Wechsel & Diagnose', __( 'Migration & diagnostics', 'siteflix-cookie-consent' ) ) ),
	);
	$tab  = sanitize_key( $_GET['tab'] ?? 'overview' );
	if ( ! isset( $tabs[ $tab ] ) ) {
		$tab = 'overview';
	}
	$conflict = siteflixcc_conflict();
	$active   = ! $conflict && ! empty( $o['enabled'] );
	$status   = $conflict ? $t( 'Standby · Complianz', __( 'Standby · Complianz', 'siteflix-cookie-consent' ) ) :
		( $active ? $t( 'Banner aktiviert', __( 'Banner enabled', 'siteflix-cookie-consent' ) ) : $t( 'Banner deaktiviert', __( 'Banner disabled', 'siteflix-cookie-consent' ) ) );
	$base     = admin_url( 'admin.php?page=siteflix-cookie-consent&tab=' );
	?>
	<div class="wrap siteflixcc-admin">
	<header><div><b>SITEFLIX &nbsp; / &nbsp; COOKIE CONSENT</b>
	<h1><?php echo esc_html( $t( 'Dein Arbeitsbereich', __( 'Your workspace', 'siteflix-cookie-consent' ) ) ); ?></h1></div>
	<a class="badge<?php echo $active ? ' live' : ''; ?>" href="<?php echo esc_url( $base . ( $conflict ? 'migration' : 'setup' ) ); ?>"><?php echo esc_html( $status ); ?></a>
	</header><hr class="wp-header-end">
	<div class="layout siteflixcc-layout">
	<nav class="siteflixcc-nav" aria-label="Siteflix Cookie Consent">
	<?php foreach ( $tabs as $k => $v ) { ?>
		<a <?php echo $tab === $k ? 'class="current" aria-current="page"' : ''; ?> href="<?php echo esc_url( $base . $k ); ?>"><?php echo esc_html( $v ); ?></a>
	<?php } ?>
	</nav>
	<main class="siteflixcc-main"><section class="siteflixcc-content"><h2><?php echo esc_html( $tabs[ $tab ] ); ?></h2>
	<?php
		if ( $notice ) {
			echo '<p role="status">' . esc_html( $notice ) . '</p>';
		}
		if ( 'wizard' === $tab ) {
			siteflixcc_wizard( $o, $r, $t );
		}
		if ( 'stats' === $tab ) {
			siteflixcc_pro_admin();
		}
		if ( 'overview' === $tab ) {
			?>
			<div class="hero"><div>
			<h3><?php echo esc_html( $active ? $t( 'Wie reagiert dein Banner?', __( 'How does your banner behave?', 'siteflix-cookie-consent' ) ) : $t( 'Richte dein Cookie-Banner ein', __( 'Set up your cookie banner', 'siteflix-cookie-consent' ) ) ); ?></h3>
			<p><?php echo esc_html( $active ? $t( 'Prüfe die Blockierung vor und nach der Einwilligung im Browser.', __( 'Verify blocking in the browser before and after consent.', 'siteflix-cookie-consent' ) ) : $t( 'Wähle Dienste, Kategorien und Design im Schnellstart.', __( 'Choose services, categories and design in Quick setup.', 'siteflix-cookie-consent' ) ) ); ?></p></div>
			<a class="main" href="<?php echo esc_url( $base . 'wizard' ); ?>"><?php echo esc_html( $t( 'Einrichtung starten', __( 'Start setup', 'siteflix-cookie-consent' ) ) ); ?></a></div>
			<?php
			siteflixcc_cards( $r, $t );
			siteflixcc_setup_panel( $o, $r, $t );
			siteflixcc_inventory_status( $t );
			echo '<h2>' .
				esc_html( $t( 'Systemübersicht', __( 'System overview', 'siteflix-cookie-consent' ) ) ) .
				'</h2><p>Google Consent Mode v2: ' .
				( $o['google'] ? 'ON' : 'OFF' ) .
				'</p><p>' .
				esc_html( $t( 'Erkannte Dienste', __( 'Detected services', 'siteflix-cookie-consent' ) ) ) .
				': ' .
				count( $r['services'] ?? array() ) .
				'</p><p>' .
				esc_html( $t( 'Browserprüfung ausstehend.', __( 'Browser verification pending.', 'siteflix-cookie-consent' ) ) ) .
				'</p>';
			?>
			<?php siteflixcc_newsletter_link( $de, $t ); ?>
			<details class="siteflixcc-more">
				<summary><?php echo esc_html( $t( 'Weitere Plugins von Siteflix', __( 'More plugins by Siteflix', 'siteflix-cookie-consent' ) ) ); ?></summary>
				<p><b>Siteflix Admin Clean</b> · <?php echo esc_html( $t( 'Blende ungenutzte Menüpunkte und Widgets in WordPress aus.', __( 'Hide unused WordPress menu items and dashboard widgets.', 'siteflix-cookie-consent' ) ) ); ?></p>
				<p><b>KI Content Pilot</b> · <?php echo esc_html( $t( 'Plane Beiträge und bereite Inhalte für Social Media vor.', __( 'Plan posts and prepare content for social media.', 'siteflix-cookie-consent' ) ) ); ?></p>
				<a href="https://www.siteflix.ch/" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $t( 'Siteflix.ch besuchen ↗', __( 'Visit Siteflix.ch ↗', 'siteflix-cookie-consent' ) ) ); ?></a>
			</details>
			<?php
		}
		if (
		'setup' === $tab
		) {
			?>
			<form method="post" action="options.php">
			<?php
			settings_fields(
				'siteflixcc',
			);
			?>
			<label><input type="checkbox" name="siteflixcc_options[enabled]" value="1" 
			<?php
			checked(
				$o['enabled'],
				1,
			);
			?>
			> 
			<?php
			echo esc_html(
				$t( 'Banner und Blockierung aktivieren', __( 'Enable banner and blocking', 'siteflix-cookie-consent' ) )
			);
			?>
		</label><label><input type="checkbox" name="siteflixcc_options[google]" value="1" 
			<?php
			checked(
				$o['google'],
				1,
			);
			?>
		> Google Consent Mode v2</label><input type="hidden" name="siteflixcc_options[color]" value="<?php echo esc_attr( $o['color'] ); ?>"><label>
			<?php
			echo esc_html(
				$t( 'Alternative Datenschutz-URL', __( 'Fallback privacy URL', 'siteflix-cookie-consent' ) )
			);
			?>
		<input type="url" name="siteflixcc_options[policy]" value="<?php echo esc_attr( $o['policy'] ); ?>"></label><label>
			<?php
			echo esc_html(
				$t( 'Alternative Cookie-Richtlinie URL', __( 'Fallback cookie policy URL', 'siteflix-cookie-consent' ) )
			);
			?>
		<input type="url" name="siteflixcc_options[cookie_policy]" value="<?php echo esc_attr( $o['cookie_policy'] ); ?>"></label><label><input type="checkbox" name="siteflixcc_options[reset]" value="1"> 
			<?php
			echo esc_html(
				$t( 'Einwilligungen erneuern', __( 'Request consent again', 'siteflix-cookie-consent' ) )
			);
			?>
			</label>
			<?php
			siteflixcc_legal_fields( $o, $t );
			submit_button();
			?>
</form><form method="post">
			<?php
			wp_nonce_field(
				'siteflixcc_dashboard',
			);
			?>
							<button class="button" name="siteflixcc_action" value="prepare">
							<?php
							echo esc_html(
								$t( 'Datenschutzlink vorbereiten', __( 'Prepare privacy link', 'siteflix-cookie-consent' ) )
							);
							?>
		</button></form><form method="post">
			<?php
			wp_nonce_field( 'siteflixcc_dashboard' );
			echo esc_html(
				$t( 'Fehlende Cookie-Richtlinie als Entwurf', __( 'Draft missing cookie policy', 'siteflix-cookie-consent' ) )
			);
			?>
<button class="button" name="siteflixcc_action" value="de">Deutsch</button> <button class="button" name="siteflixcc_action" value="en">English</button></form><p><code>[siteflix_cookie_policy]</code></p>
			<?php
		}
		if ( 'fonts' === $tab ) {
			foreach ( (array) get_option( 'siteflixcc_local_fonts', array() ) as $url => $file ) {
				echo '<p>' .
					esc_html( $url ) .
					' → <code>' .
					esc_html( $file ) .
					'</code></p>';
			}
			?>
			<form method="post">
			<?php
			wp_nonce_field(
				'siteflixcc_dashboard',
			);
			?>
			<button class="button" name="siteflixcc_action" value="unlink">
			<?php
			echo esc_html(
				$t( 'Lokale Zuordnung aufheben', __( 'Remove local mapping', 'siteflix-cookie-consent' ) )
			);
			?>
		</button></form><h2>
			<?php
			echo esc_html(
				$t( 'Google Fonts lokal bereitstellen', __( 'Host Google Fonts locally', 'siteflix-cookie-consent' ) )
			);
			?>
		</h2><p>
			<?php
			echo esc_html(
				$t( 'Importiert erkannte Google-Fonts-Stylesheets der Startseite serverseitig. Prüfe Schriftlizenzen und leere danach den Cache.', __( 'Imports detected homepage Google Fonts stylesheets server-side. Check font licenses and purge caches afterwards.', 'siteflix-cookie-consent' ) )
			);
			?>
		</p><form method="post">
			<?php
			wp_nonce_field(
				'siteflixcc_dashboard',
			);
			?>
		<button class="button button-primary" name="siteflixcc_action" value="fonts">
			<?php
			echo esc_html(
				$t( 'Schriftarten lokal importieren', __( 'Import fonts locally', 'siteflix-cookie-consent' ) )
			);
			?>
		</button></form><p>
			<?php
			echo esc_html(
				$t( 'Gespeicherte Stylesheets: ', __( 'Saved stylesheets: ', 'siteflix-cookie-consent' ) )
			) . count( (array) get_option( 'siteflixcc_local_fonts', array() ) );
			?>
		</p>
			<?php
		}
		if ( 'banner' === $tab ) {
			siteflixcc_designer( $o, $t );
		}
		if ( 'services' === $tab ) {
			siteflixcc_profiles_panel( $r, $t );
		}
		if ( 'scan' === $tab ) {
			echo '<h2>' . esc_html( $t( 'Lokaler Browser-Test', __( 'Local browser test', 'siteflix-cookie-consent' ) ) ) . '</h2><p>' . esc_html( $t( 'Als Administrator die gewünschte Seite öffnen und in der WordPress-Leiste Cookie-Test wählen. Der Test beobachtet 30 Sekunden lang sichtbare Cookie-Namen. Die Werte werden weder gespeichert noch übertragen.', __( 'Open a page as administrator and choose Cookie test in the WordPress toolbar. The test monitors visible cookie names for 30 seconds. Values are neither saved nor transmitted.', 'siteflix-cookie-consent' ) ) ) . '</p><p><a class="button" href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( $t( 'Startseite öffnen', __( 'Open homepage', 'siteflix-cookie-consent' ) ) ) . '</a></p>';

			siteflixcc_cards( $r, $t );
			siteflixcc_inventory_report( $r, $t );
			siteflixcc_history_table( $t );
			?>
	<form method="post">
			<?php
			wp_nonce_field(
				'siteflixcc_dashboard',
			);
			?>
						<button class="button button-primary" name="siteflixcc_action" value="scan">
						<?php
						echo esc_html(
							$t( 'Scan starten', __( 'Run scan', 'siteflix-cookie-consent' ) )
						);
						?>
		</button></form><p>
			<?php
			echo esc_html(
				$t( 'HTML-Hinweise, keine Browser-Cookie-Messung.', __( 'HTML indicators, not browser cookie measurement.', 'siteflix-cookie-consent' ) )
			);
			?>
		</p>
			<?php
			if ( isset( $r['time'] ) ) {
				echo '<p>' . esc_html( wp_date( 'Y-m-d H:i', $r['time'] ) ) . '</p>';
			}
			foreach ( $r['services'] ?? array() as $n => $c ) {
				echo '<p>' . esc_html( $n . ' — ' . $c ) . '</p>';
			}
		}
		if ( 'migration' === $tab ) {
			siteflixcc_integrity_panel( $t );
			siteflixcc_live_status( $o, $r, $t );
			siteflixcc_recovery_panel( $t );
			echo '<p>' .
				esc_html(
					$t( 'Complianz erst nach Browserprüfung in einer Testumgebung deaktivieren. Backup erstellen, Cache leeren und beide Sprachen prüfen. Bei Fehlern Siteflix deaktivieren, Complianz reaktivieren und Cache leeren.', __( 'Disable Complianz only after browser verification in staging. Back up, purge caches and test both languages. On failure disable Siteflix, reactivate Complianz and purge caches.', 'siteflix-cookie-consent' ) )
				) .
				'</p><p>' .
				esc_html(
					$t( 'Dynamische Skripte und CSS sind nicht vollständig abgedeckt.', __( 'Dynamic scripts and CSS are not fully covered.', 'siteflix-cookie-consent' ) )
				) .
				'</p>';
		}
		?>
		</section>
		<footer><span><a href="https://www.siteflix.ch/" target="_blank" rel="noopener noreferrer">Siteflix.ch ↗</a> · Cookie Consent 1.0.15</span><a href="<?php echo esc_url( $base . 'migration' ); ?>"><?php echo esc_html( $tabs['migration'] ); ?></a></footer>
		</main></div></div>
	<?php
}

function siteflixcc_newsletter_link( $de, $t ) {
	$url = $de ? 'https://www.siteflix.ch/newsletter/?interest=cookie-consent' : 'https://www.siteflix.ch/en/newsletter/?interest=cookie-consent';
	?>
	<section class="siteflixcc-news" aria-labelledby="siteflixcc-news-title">
		<div>
			<h3 id="siteflixcc-news-title">Siteflix Newsletter</h3>
			<p><?php echo esc_html( $t( 'Tipps und Neuigkeiten zu Siteflix Cookie Consent. Die Anmeldung ist freiwillig und wird per E-Mail bestätigt.', __( 'Get tips and updates about Siteflix Cookie Consent. Sign-up is optional and requires email confirmation.', 'siteflix-cookie-consent' ) ) ); ?></p>
		</div>
		<a class="button" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer nofollow" referrerpolicy="no-referrer"><?php echo esc_html( $t( 'Auf Siteflix.ch anmelden', __( 'Sign up on Siteflix.ch', 'siteflix-cookie-consent' ) ) ); ?><span aria-hidden="true"> ↗</span><span class="screen-reader-text"><?php echo esc_html( $t( ' (neuer Tab)', __( ' (new tab)', 'siteflix-cookie-consent' ) ) ); ?></span></a>
	</section>
	<?php
}
