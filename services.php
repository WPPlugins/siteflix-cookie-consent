<?php
defined( 'ABSPATH' ) || exit();
add_action(
	'admin_bar_menu',
	function ( $bar ) {
		if ( is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'siteflixcc-audit',
				'title' => strpos( get_user_locale(), 'de' ) === 0 ? 'Cookie-Test' : 'Cookie test',
				'href'  => '#siteflixcc-audit',
			)
		);
	},
	100
);
add_action(
	'wp_enqueue_scripts',
	function () {
		if ( is_admin_bar_showing() && current_user_can( 'manage_options' ) ) {
			wp_enqueue_script( 'siteflixcc-audit', plugins_url( 'audit.js', __FILE__ ), array(), '1.0.15', true );
			wp_script_add_data( 'siteflixcc-audit', 'strategy', 'defer' );
		}
	}
);

function siteflixcc_profile_defaults( $name, $category ) {
	$templates = array(
		'marketing' => array( '%s kann zur Messung von Werbekampagnen eingesetzt werden.', '%s can be used to measure advertising campaigns.' ),
		'analytics' => array( '%s kann zur Analyse der Websitenutzung eingesetzt werden.', '%s can be used to analyse website usage.' ),
		'external'  => array( '%s kann externe Inhalte auf dieser Website bereitstellen.', '%s can supply external content on this website.' ),
	);
	$provider = preg_replace( '/ (Pixel|Embed|Player|Insight|Advertising|Tag)$/', '', $name );
	if ( 0 === strpos( $name, 'Google ' ) || 'YouTube' === $name ) {
		$provider = 'Google';
	} elseif ( 'Microsoft Clarity' === $name ) {
		$provider = 'Microsoft';
	}
	$profile = array(
		'provider' => $provider,
		'de'       => sprintf( $templates[ $category ][0], $name ),
		'en'       => sprintf( $templates[ $category ][1], $name ),
		'days_de'  => 'Die Speicherdauer hängt von der Einbindung und den Aufbewahrungseinstellungen für ' . $name . ' ab.',
		'days_en'  => 'Retention depends on the integration and retention settings for ' . $name . '.',
	);
	if ( 'Google Analytics' === $name ) {
		$profile['days_de'] = 'Das GA4-Cookie _ga läuft standardmässig nach zwei Jahren ab. Die Laufzeit kann abweichen und sich bei erneuten Besuchen verlängern. Für Analysedaten gelten separate Aufbewahrungseinstellungen.';
		$profile['days_en'] = 'The GA4 _ga cookie expires after two years by default. Its lifetime may vary and may be renewed on return visits. Analytics data has separate retention settings.';
	} elseif ( 'Google Fonts' === $name ) {
		$profile['de'] = 'Der Browser lädt Schriftarten von Google, um die Texte dieser Website darzustellen. Dabei wird die IP-Adresse an Google übermittelt.';
		$profile['en'] = 'The browser requests fonts from Google to display text on this website. This sends the IP address to Google.';
		$profile['days_de'] = 'Der Browser speichert Schriftdateien gemäss den Cache-Vorgaben und Browsereinstellungen. Daraus lässt sich keine Speicherfrist für Serverprotokolle ableiten.';
		$profile['days_en'] = 'The browser caches font files according to cache headers and browser settings. This does not determine how long server logs are kept.';
	} elseif ( 'Google Tag Manager' === $name ) {
		$profile['de'] = 'Verwaltet und lädt die auf dieser Website konfigurierten Tags.';
		$profile['en'] = 'Manages and loads the tags configured on this website.';
		$profile['days_de'] = 'Die Speicherdauer der über Tags erhobenen Daten richtet sich nach dem jeweiligen Dienst.';
		$profile['days_en'] = 'Retention of data collected through tags depends on each individual service.';
	}
	return $profile;
}

function siteflixcc_profile_prefill( $name, $category, $row ) {
	$data = siteflixcc_profile_defaults( $name, $category );
	foreach ( $data as $key => $value ) {
		foreach ( array( 'draft', 'public' ) as $source ) {
			$text = $row[ $source ][ $key ] ?? '';
			if ( is_string( $text ) && '' !== trim( $text ) ) {
				$data[ $key ] = $text;
				break;
			}
		}
	}
	return $data;
}

function siteflixcc_profile_clean( $input ) {
	$out = array();
	foreach ( array( 'provider', 'de', 'en', 'days_de', 'days_en' ) as $key ) {
		$raw         = $input[ $key ] ?? '';
		$out[ $key ] = is_string( $raw ) ? sanitize_text_field( $raw ) : '';
		if ( strlen( $out[ $key ] ) > 2000 ) {
			return false;
		}
	}
	return $out;
}
function siteflixcc_profile_change( $row, $action, $input ) {
	if ( 'withdraw' === $action ) {
		unset( $row['public'] );
		return $row;
	}
	if ( ! in_array( $action, array( 'draft', 'publish' ), true ) ) {
		return false;
	}
	$data = siteflixcc_profile_clean( $input );
	if ( false === $data ) {
		return false;
	}
	$row['draft'] = $data;
	if ( 'publish' === $action ) {
		if ( in_array( '', $data, true ) ) {
			return false;
		}
		$row['public'] = $data;
	}
	return $row;
}
add_action(
	'admin_post_siteflixcc_profile',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden', '', array( 'response' => 403 ) );
		}
		$name = sanitize_text_field( wp_unslash( $_POST['service'] ?? '' ) );
		if ( ! isset( siteflixcc_catalog()[ $name ] ) ) {
			wp_die( 'Unknown service' );
		}
		check_admin_referer( 'siteflixcc_profile_' . $name );
		$action = sanitize_key( wp_unslash( $_POST['mode'] ?? '' ) );
		$all    = (array) get_option( 'siteflixcc_profiles', array() );
		$row    = siteflixcc_profile_change( $all[ $name ] ?? array(), $action, map_deep( wp_unslash( (array) ( $_POST['profile'] ?? array() ) ), 'sanitize_text_field' ) );
		$status = 'invalid';
		if ( false !== $row ) {
			$all[ $name ] = $row;
			update_option( 'siteflixcc_profiles', $all, false );
			$status = get_option( 'siteflixcc_profiles', array() ) === $all ? $action : 'error';
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'     => 'siteflix-cookie-consent',
					'tab'      => 'services',
					'result'   => $status,
					'entry'    => sanitize_title( $name ),
					'siteflixcc_view' => wp_create_nonce( 'siteflixcc_view' ),
				),
				admin_url( 'admin.php' )
			) . '#siteflixcc-' . sanitize_title( $name )
		);
		exit;
	}
);

function siteflixcc_profiles_panel( $scan, $t ) {
	wp_enqueue_script( 'siteflixcc-profile-fields', plugins_url( 'profile-fields.js', __FILE__ ), array(), '1.0.15', true );
	$all      = get_option( 'siteflixcc_profiles', array() );
	$found    = $scan['services'] ?? array();
	$catalog  = siteflixcc_catalog();
	$messages = array(
		'draft'    => esc_html( $t( 'Entwurf gespeichert.', __( 'Draft saved.', 'siteflix-cookie-consent' ) ) ),
		'publish'  => esc_html( $t( 'Beschreibung für die Richtlinie freigegeben.', __( 'Description approved for the policy.', 'siteflix-cookie-consent' ) ) ),
		'withdraw' => esc_html( $t( 'Freigabe zurückgenommen.', __( 'Approval withdrawn.', 'siteflix-cookie-consent' ) ) ),
		'invalid'  => esc_html( $t( 'Zum Freigeben alle fünf Felder ausfüllen. Änderungen wurden nicht gespeichert.', __( 'Complete all five fields to approve. Changes were not saved.', 'siteflix-cookie-consent' ) ) ),
		'error'    => esc_html( $t( 'Speichern fehlgeschlagen.', __( 'Save failed.', 'siteflix-cookie-consent' ) ) ),
	);
	$valid    = isset( $_GET['siteflixcc_view'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['siteflixcc_view'] ) ), 'siteflixcc_view' );
	$selected = $valid ? sanitize_key( wp_unslash( $_GET['entry'] ?? '' ) ) : '';
	$status   = $valid ? sanitize_key( wp_unslash( $_GET['result'] ?? '' ) ) : '';
	echo '<p>' . esc_html(
		$t( 'Die Vorschläge sind allgemeine Entwürfe. Anbieter, Zweck und Speicherdauer für beide Sprachen prüfen. Freigegebene Angaben erscheinen über den Shortcode, solange der Dienst im Schnellstart oder im letzten gespeicherten Scan enthalten ist. Die Blockierung bleibt unverändert.', __( 'Suggestions are generic drafts. Check the provider, purpose and retention in both languages. Approved details appear via the shortcode while selected in quick setup or listed in the last saved scan. Blocking remains unchanged.', 'siteflix-cookie-consent' ) )
	) . '</p>';
	foreach ( array_intersect_key( $catalog, $found ) + $catalog as $name => $rule ) {
		$row   = $all[ $name ] ?? array();
		$data  = siteflixcc_profile_prefill( $name, $rule[0], $row );
		$id    = sanitize_title( $name );
		$open  = $id === $selected;
		$label = empty( $row['public'] ) ? esc_html( $t( 'Nicht freigegeben', __( 'Unapproved', 'siteflix-cookie-consent' ) ) ) :
			( $row['public'] === $data ? esc_html( $t( 'Freigegeben', __( 'Approved', 'siteflix-cookie-consent' ) ) ) : esc_html( $t( 'Freigegeben mit neuerem Entwurf', __( 'Approved with newer draft', 'siteflix-cookie-consent' ) ) ) );
		echo '<details style="border:1px solid #dbe3ee;border-radius:10px;padding:14px;margin:8px 0;scroll-margin-top:55px" id="siteflixcc-' .
			esc_attr( $id ) . '"' . ( $open ? ' open' : '' ) . '><summary style="cursor:pointer"><strong>' . esc_html( $name ) .
			'</strong> · ' . ( isset( $found[ $name ] ) ? esc_html( $t( 'Scan-Treffer', __( 'Scan match', 'siteflix-cookie-consent' ) ) ) : esc_html( $t( 'Katalog', __( 'Catalog', 'siteflix-cookie-consent' ) ) ) ) . ' · ' . esc_html( $label ) . '</summary>';
		if ( $open && isset( $messages[ $status ] ) ) {
			echo '<p role="status">' . esc_html( $messages[ $status ] ) . '</p>';
		}
		if ( ! empty( $row['public'] ) && $data !== $row['public'] ) {
			echo '<p>' . esc_html( $t( 'Bisher freigegeben', __( 'Currently approved', 'siteflix-cookie-consent' ) ) ) . ' · ' . esc_html( implode( ' · ', $row['public'] ) ) . '</p>';
		}
		echo '<p>' . esc_html( $t( 'Leere Felder werden mit Vorschlägen ergänzt. Der Scan misst keine Speicherfristen. Prüfe Anbieter und tatsächliche Fristen vor der Freigabe.', __( 'Empty fields are filled with suggestions. The scan does not measure retention. Verify the provider and actual retention periods before approval.', 'siteflix-cookie-consent' ) ) ) . '</p>';
		echo '<form class="siteflixcc-profile" method="post"  action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'siteflixcc_profile_' . $name );
		echo '<input type="hidden" name="action" value="siteflixcc_profile"><input type="hidden" name="service" value="' . esc_attr( $name ) . '">';
		foreach ( array(
			'provider' => esc_html( $t( 'Anbieter', __( 'Provider', 'siteflix-cookie-consent' ) ) ),
			'de'       => 'Zweck · DE',
			'days_de'  => 'Speicherdauer · DE',
			'en'       => 'Purpose · EN',
			'days_en'  => 'Retention · EN',
		) as $k => $title ) {
			echo '<label>' . esc_html( $title ) . '<textarea required data-field="' . esc_attr( $title ) . '" class="widefat"  maxlength="450" rows="2" name="profile[' . esc_attr( $k ) . ']">' .
				esc_textarea( $data[ $k ] ) . '</textarea></label>';
		}
		echo '<p role="status" class="siteflixcc-profile-status" data-missing="' . esc_attr( $t( 'Für die Freigabe fehlt noch', __( 'Still required for approval', 'siteflix-cookie-consent' ) ) ) . '" data-ready="' . esc_attr( $t( 'Alle fünf Felder ausgefüllt. Bitte Angaben prüfen und freigeben.', __( 'All five fields completed. Please review and approve.', 'siteflix-cookie-consent' ) ) ) . '"></p>';
		echo '<button name="mode" value="draft"  formnovalidate class="button">' . esc_html( $t( 'Entwurf speichern', __( 'Save draft', 'siteflix-cookie-consent' ) ) ) . '</button> ' .
			'<button name="mode" value="publish" class="button button-primary">' . esc_html( $t( 'Speichern und freigeben', __( 'Save and approve', 'siteflix-cookie-consent' ) ) ) . '</button> ';
		if ( ! empty( $row['public'] ) ) {
			echo '<button name="mode" value="withdraw" formnovalidate class="button">' . esc_html( $t( 'Freigabe zurücknehmen', __( 'Withdraw approval', 'siteflix-cookie-consent' ) ) ) . '</button>';
		}
		echo '</form></details>';
	}
}
