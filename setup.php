<?php
defined( 'ABSPATH' ) || exit();

function siteflixcc_material_change( $a, $b ) {
	foreach ( array( 'google', 'days', 'region', 'disabled', 'rules', 'selected', 'policy', 'cookie_policy', 'legal_pages', 'locale_mode', 'enabled' ) as $key ) {
		if ( ( $a[ $key ] ?? null ) !== ( $b[ $key ] ?? null ) ) {
			return true;
		}
	}
	return false;
}
function siteflixcc_parse_hosts( $text ) {
	$rules = array();
	if ( ! is_string( $text ) || strlen( $text ) > 10000 ) {
		return false;
	}
	foreach ( preg_split( '/\R/', trim( $text ) ) as $line ) {
		if ( trim( $line ) === '' ) {
			continue;
		}
		$parts = preg_split( '/\s+/', strtolower( trim( $line ) ) );
		if ( count( $parts ) !== 2 ) {
			return false;
		}
		[$host, $category] = $parts;
		if ( ! in_array( $category, array( 'analytics', 'external', 'marketing' ), true ) ||
			! preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D', $host ) ||
			strlen( $host ) > 253 || isset( $rules[ $host ] ) ) {
			return false;
		}
		foreach ( array( home_url(), site_url(), plugins_url() ) as $local ) {
			$domain = strtolower( (string) wp_parse_url( $local, PHP_URL_HOST ) );
			if ( $domain === $host || substr( $domain, -strlen( $host ) - 1 ) === '.' . $host ) {
				return false;
			}
		}
		$rules[ $host ] = $category;
		if ( count( $rules ) > 40 ) {
			return false;
		}
	}
	ksort( $rules );
	return $rules;
}
function siteflixcc_wizard_values( $raw, $o ) {
	$hosts = siteflixcc_parse_hosts( $raw['hosts'] ?? '' );
	if ( false === $hosts ) {
		return 'hosts';
	}
	$new          = $o;
	$new['rules'] = $hosts;
	foreach ( array(
		'locale_mode' => array( 'auto', 'de', 'en' ),
		'region'      => array( 'global', 'ch', 'eu', 'both' ),
	) as $k => $values ) {
		if ( ! in_array( $raw[ $k ] ?? '', $values, true ) ) {
			return 'invalid';
		}
		$new[ $k ] = $raw[ $k ];
	}
	$new['days']     = min( 365, max( 1, (int) ( $raw['days'] ?? 180 ) ) );
	$new['credit']   = (int) ! empty( $raw['credit'] );
	$new['google']   = (int) ! empty( $raw['google'] );
	$new['selected'] = array_values( array_intersect( array_keys( siteflixcc_catalog() ), array_filter( (array) ( $raw['services'] ?? array() ), 'is_string' ) ) );
	$new['disabled'] = array_values( array_diff( array( 'analytics', 'marketing', 'external' ), array_filter( (array) ( $raw['categories'] ?? array() ), 'is_string' ) ) );
	$new['enabled']  = (int) ! empty( $raw['enabled'] );
	$id              = absint( $raw['privacy'] ?? 0 );
	if ( $id ) {
		if ( get_post_type( $id ) !== 'page' || get_post_status( $id ) !== 'publish' || get_post_field( 'post_password', $id ) ) {
			return 'privacy';
		}
		$new['policy'] = get_permalink( $id );
		if ( 'auto' !== $new['locale_mode'] ) {
			$new['legal_pages'][ $new['locale_mode'] ]['policy'] = $id;
		}
	}
	if ( $new['enabled'] && siteflixcc_conflict() ) {
		return 'conflict';
	}
	$preview = $new;
	if ( $new['enabled'] && ! siteflixcc_legal_url( 'policy', $preview ) ) {
		return 'privacy';
	}
	$themes = array(
		'blue'  => array( '#ffffff', '#142543', '#2459d3', 'right' ),
		'dark'  => array( '#101c33', '#f3f7ff', '#66e4ce', 'center' ),
		'green' => array( '#f0fbf7', '#14372f', '#086554', 'bottom' ),
		'sand'  => array( '#fff8ed', '#342418', '#904121', 'left' ),
	);
	$preset = sanitize_key( $raw['preset'] ?? '' );
	if ( isset( $themes[ $preset ] ) ) {
		$design = wp_parse_args( $o['design'] ?? array(), siteflixcc_design_defaults() );
		[$design['background'], $design['text'], $design['accent'], $design['position']] = $themes[ $preset ];
		$new['design'] = $design;
		$new['color']  = $design['accent'];
	}
	if ( siteflixcc_material_change( $o, $new ) ) {
		++$new['revision'];
	}
	return $new;
}
add_action(
	'admin_post_siteflixcc_wizard',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'siteflixcc_wizard' );
		$current = siteflixcc_options();
		$raw     = wp_unslash( $_POST );
		$new     = siteflixcc_wizard_values( $raw, $current );
		if ( is_array( $new ) ) {
			$replace = function () use ( $new ) {
				return $new;
			};
			add_filter( 'pre_update_option_siteflixcc_options', $replace, 99 );
			try {
				if ( false === get_option( 'siteflixcc_options' ) ) {
					add_option( 'siteflixcc_options', $current );
				}
				update_option( 'siteflixcc_options', $new );
			} finally {
				remove_filter( 'pre_update_option_siteflixcc_options', $replace, 99 );
			}
			$result = siteflixcc_options() === $new ? 'saved' : 'invalid';
		} else {
			$result = $new;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=siteflix-cookie-consent&tab=wizard&result=' . $result . '&siteflixcc_view=' . wp_create_nonce( 'siteflixcc_view' ) ) );
		exit;
	}
);

function siteflixcc_wizard( $o, $scan, $t ) {
	$messages = array(
		'saved'    => esc_html( $t( 'Gespeichert. Seiten-Cache leeren und im privaten Fenster testen.', __( 'Saved. Purge page caches and test in a private window.', 'siteflix-cookie-consent' ) ) ),
		'privacy'  => esc_html( $t( 'Nicht gespeichert. Eine veröffentlichte Datenschutzseite zuordnen.', __( 'Not saved. Assign a published privacy page.', 'siteflix-cookie-consent' ) ) ),
		'invalid'  => esc_html( $t( 'Nicht gespeichert. Eingaben prüfen.', __( 'Not saved. Check the form.', 'siteflix-cookie-consent' ) ) ),
		'hosts'    => esc_html( $t( 'Nicht gespeichert. Nur externe Hostnamen mit Kategorie verwenden. Keine URLs oder Duplikate.', __( 'Not saved. Specify external hosts and categories without URLs or duplicates.', 'siteflix-cookie-consent' ) ) ),
		'conflict' => esc_html( $t( 'Nicht gespeichert. Complianz ist aktiv. Siteflix bleibt im Standby.', __( 'Not saved. Complianz is active. Siteflix stays on standby.', 'siteflix-cookie-consent' ) ) ),
	);
	$status   = isset( $_GET['siteflixcc_view'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['siteflixcc_view'] ) ), 'siteflixcc_view' ) ? sanitize_key( wp_unslash( $_GET['result'] ?? '' ) ) : '';
	if ( isset( $messages[ $status ] ) ) {
		echo '<p role="status" class="siteflixcc-status">' . esc_html( $messages[ $status ] ) . '</p>';
	}
	$step   = function ( $n, $name ) {
		if ( $n > 1 ) {
			echo '</fieldset>';
		}
		echo '<fieldset style="border:1px solid #cad9ea;padding:12px 18px;border-radius:12px;margin:18px 0"><legend style="font-weight:600;color:#143c73;font-size:16px;padding:0 8px">' . (int) $n . ' · ' . esc_html( $name ) . '</legend>';
	};
	$select = function ( $name, $options, $value ) {
		echo '<select name="' . esc_attr( $name ) . '">';
		foreach ( $options as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $value, $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	};
	echo '<form id="siteflixcc-start" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="siteflixcc_wizard">';
	wp_nonce_field( 'siteflixcc_wizard' );
	$step( 1, esc_html( $t( 'Bannersprache', __( 'Banner language', 'siteflix-cookie-consent' ) ) ) );
	$select(
		'locale_mode',
		array(
			'auto' => esc_html( $t( 'Sprache der Seite', __( 'Page language', 'siteflix-cookie-consent' ) ) ),
			'de'   => 'Deutsch',
			'en'   => 'English',
		),
		$o['locale_mode']
	);
	$step( 2, esc_html( $t( 'Region und Dauer', __( 'Region and duration', 'siteflix-cookie-consent' ) ) ) );
	$select(
		'region',
		array(
			'global' => esc_html( $t( 'International', __( 'Global', 'siteflix-cookie-consent' ) ) ),
			'ch'     => esc_html( $t( 'Schweiz', __( 'Switzerland', 'siteflix-cookie-consent' ) ) ),
			'eu'     => 'EU / EEA',
			'both'   => 'CH + EU / EEA',
		),
		$o['region']
	);
	echo '<p>' . esc_html( $t( 'Die Region dokumentiert den Einsatzbereich. Überall gilt dieselbe Sperre bis zur Zustimmung. Keine Standortabfrage.', __( 'Region records your scope. The same opt-in applies everywhere. No geolocation.', 'siteflix-cookie-consent' ) ) ) . '</p>';
	echo '<label>' . esc_html( $t( 'Auswahl speichern für 1 bis 365 Tage', __( 'Remember choices for 1 to 365 days', 'siteflix-cookie-consent' ) ) ) . ' <input type="number" required name="days" min="1" max="365" value="' . (int) $o['days'] . '"></label>';
	$step( 3, esc_html( $t( 'Verwendete Dienste', __( 'Services in use', 'siteflix-cookie-consent' ) ) ) );
	echo '<p>' . esc_html( $t( 'Auswahl für die Dokumentation. Erkannte Ressourcen werden unabhängig von den Häkchen geschützt. Änderungen erneuern die Einwilligung.', __( 'Select services for documentation. Recognised resources remain protected regardless of selection. Changes renew consent.', 'siteflix-cookie-consent' ) ) ) . '</p>';
	echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,190px),1fr));gap:4px">';
	foreach ( siteflixcc_catalog() as $name => $entry ) {
		$hit = isset( $scan['services'][ $name ] );
		echo '<label style="margin:4px"><input type="checkbox" name="services[]" value="' . esc_attr( $name ) . '" ' . checked( in_array( $name, $o['selected'], true ), true, false ) . '>' . esc_html( $name ) . ( $hit ? ' · Scan' : '' ) . '</label>';
	}
	echo '</div>';
	$step( 4, esc_html( $t( 'Kategorien und Regeln', __( 'Categories and rules', 'siteflix-cookie-consent' ) ) ) );
	echo '<p>' . esc_html( $t( 'Notwendige Funktionen bleiben aktiv. Abgewählte optionale Kategorien bleiben gesperrt, auch bei Zustimmung zu allen angebotenen Kategorien.', __( 'Necessary functions stay active. Unchecked optional categories remain blocked even after accepting all available categories.', 'siteflix-cookie-consent' ) ) ) . '</p>';
	foreach ( array(
		'analytics' => esc_html( $t( 'Statistik', __( 'Analytics', 'siteflix-cookie-consent' ) ) ),
		'marketing' => 'Marketing',
		'external'  => esc_html( $t( 'Externe Medien', __( 'External media', 'siteflix-cookie-consent' ) ) ),
	) as $k => $label ) {
		echo '<label><input type="checkbox" name="categories[]" value="' . esc_attr( $k ) . '" ' . checked( ! in_array( $k, $o['disabled'], true ), true, false ) . '> ' . esc_html( $label ) . '</label>';
	}
	echo '<label><input type="checkbox" name="google" value="1" ' . checked( $o['google'], 1, false ) . '> Google Consent Mode v2</label>';
	$lines = array();
	foreach ( $o['rules'] as $host => $cat ) {
		$lines[] = $host . ' ' . $cat;
	}
	echo '<details><summary>' . esc_html( $t( 'Eigene externe Skriptregeln', __( 'Custom external script rules', 'siteflix-cookie-consent' ) ) ) . '</summary><label>' . esc_html( $t( 'Maximal 40 Zeilen. Host einschliesslich Subdomains und Kategorie analytics, marketing oder external.', __( 'Up to 40 lines. Host including subdomains, then analytics, marketing or external.', 'siteflix-cookie-consent' ) ) ) . '<textarea class="widefat" rows="5" name="hosts" placeholder="video.example.org external">' . esc_textarea( implode( "\n", $lines ) ) . '</textarea></label></details>';
	$step( 5, esc_html( $t( 'Banner-Design', __( 'Banner design', 'siteflix-cookie-consent' ) ) ) );
	$select(
		'preset',
		array(
			'keep'  => esc_html( $t( 'Aktuelles Design behalten', __( 'Keep current design', 'siteflix-cookie-consent' ) ) ),
			'blue'  => 'Siteflix',
			'dark'  => 'Midnight',
			'green' => 'Alpine',
			'sand'  => 'Editorial',
		),
		'keep'
	);
	echo '<label><input type="checkbox" name="credit" value="1" ' . checked( $o['credit'], 1, false ) . '> ' . esc_html( $t( 'Siteflix als Text im Banner anzeigen', __( 'Show Siteflix text in the banner', 'siteflix-cookie-consent' ) ) ) . '</label>';
	$step( 6, esc_html( $t( 'Datenschutzseite', __( 'Privacy page', 'siteflix-cookie-consent' ) ) ) );
	wp_dropdown_pages(
		array(
			'name'              => 'privacy',
			'show_option_none'  => esc_html( $t( 'Gespeicherte Zuordnung verwenden', __( 'Use saved assignment', 'siteflix-cookie-consent' ) ) ),
			'option_none_value' => '0',
			'post_status'       => 'publish',
		)
	);
	echo '<p>' . esc_html( siteflixcc_legal_url( 'policy', $o ) ) . '</p><p>' . esc_html( $t( 'Bei automatischer Sprache ist diese Seite der Ersatz für fehlende Sprachzuordnungen. Sprachseiten unter Einrichtung bearbeiten.', __( 'In automatic mode this page is the fallback for missing translations. Edit language mappings in Setup.', 'siteflix-cookie-consent' ) ) ) . '</p>';
	$step( 7, esc_html( $t( 'Konfiguration prüfen', __( 'Review settings', 'siteflix-cookie-consent' ) ) ) );
	echo '<p id="siteflixcc-review" aria-live="polite"></p><p>' . esc_html( $t( 'Unbekannte Hosts im letzten Scan', __( 'Unknown hosts in the last scan', 'siteflix-cookie-consent' ) ) ) . ' · ' . count( $scan['unknown'] ?? array() ) . '</p>';
	siteflixcc_live_status( $o, $scan, $t );
	$step( 8, esc_html( $t( 'Aktivierung', __( 'Activation', 'siteflix-cookie-consent' ) ) ) );
	echo '<label><input type="checkbox" name="enabled" value="1" ' . checked( $o['enabled'], 1, false ) . '> ' . esc_html( $t( 'Banner und Ressourcenfilter aktivieren', __( 'Enable banner and resource filter', 'siteflix-cookie-consent' ) ) ) . '</label></fieldset>';
	submit_button( esc_html( $t( 'Konfiguration speichern', __( 'Save configuration', 'siteflix-cookie-consent' ) ) ) );
	echo '</form>';
	wp_enqueue_script( 'siteflixcc-setup', plugins_url( 'setup.js', __FILE__ ), array(), '1.0.15', true );
}

function siteflixcc_live_status( $o, $scan, $t ) {
	$first   = $scan['evidence'][ home_url( '/' ) ] ?? array();
	$signals = $first['signals'] ?? array();
	$pending = esc_html( $t( 'Im Browser prüfen', __( 'Check in browser', 'siteflix-cookie-consent' ) ) );
	$found   = esc_html( $t( 'Im HTML erkannt', __( 'Found in HTML', 'siteflix-cookie-consent' ) ) );
	$rows    = array(
		esc_html( $t( 'Gespeicherter Bannerstatus', __( 'Saved banner status', 'siteflix-cookie-consent' ) ) ) => siteflixcc_conflict() ? 'Standby' : ( $o['enabled'] ? esc_html( $t( 'Eingeschaltet', __( 'Enabled', 'siteflix-cookie-consent' ) ) ) : esc_html( $t( 'Aus', __( 'Off', 'siteflix-cookie-consent' ) ) ) ),
		esc_html( $t( 'Datenschutzlink', __( 'Privacy link', 'siteflix-cookie-consent' ) ) ) => siteflixcc_legal_url( 'policy', $o ) ? siteflixcc_legal_url( 'policy', $o ) : esc_html( $t( 'Fehlt', __( 'Missing', 'siteflix-cookie-consent' ) ) ),
		esc_html( $t( 'Erkannte Dienste', __( 'Detected services', 'siteflix-cookie-consent' ) ) ) => count( $scan['services'] ?? array() ),
		esc_html( $t( 'Eigene Hostregeln', __( 'Custom host rules', 'siteflix-cookie-consent' ) ) ) => count( $o['rules'] ),
		esc_html( $t( 'Banner-Skript', __( 'Banner script', 'siteflix-cookie-consent' ) ) ) => ! empty( $signals['banner'] ) ? $found : $pending,
		esc_html( $t( 'Früher Ressourcenfilter', __( 'Early resource filter', 'siteflix-cookie-consent' ) ) ) => ! empty( $signals['guard'] ) ? $found : $pending,
		'Google Consent Mode v2' => ! $o['google'] ? esc_html( $t( 'Aus', __( 'Off', 'siteflix-cookie-consent' ) ) ) : ( ! empty( $signals['default'] ) ? $found : $pending ),
		esc_html( $t( 'Zurückgehaltene Elemente auf der Startseite', __( 'Held elements on homepage', 'siteflix-cookie-consent' ) ) ) => $signals['held'] ?? '—',
	);
	echo '<table class="widefat striped"><tbody>';
	foreach ( $rows as $label => $value ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
	}
	echo '<p>' . esc_html( $t( 'Die gespeicherten Werte und der letzte Startseitenabruf können veraltet sein. Nach Änderungen Cache leeren, neu scannen und den Netzwerkverkehr im Browser prüfen.', __( 'Saved values and the last homepage scan may be stale. After changes purge caches, rescan and inspect browser traffic.', 'siteflix-cookie-consent' ) ) ) . '</p>';
}
