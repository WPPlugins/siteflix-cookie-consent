<?php
/**
 * Plugin Name: Siteflix Cookie Consent
 * Description: A bilingual consent banner, local service checks and consent controls for known resources.
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Version: 1.0.15
 * Author: Siteflix
 * Author URI: https://www.siteflix.ch/
 * Text Domain: siteflix-cookie-consent
 * Requires at least: 6.9
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}
require_once __DIR__ . '/migration.php';
require_once __DIR__ . '/reports.php';
require_once __DIR__ . '/upgrade.php';
require_once __DIR__ . '/legal.php';
require_once __DIR__ . '/fonts.php';
require_once __DIR__ . '/cookies.php';
require_once __DIR__ . '/inventory.php';
require_once __DIR__ . '/setup.php';
function siteflixcc_modules() {
	if ( ! function_exists( 'siteflixcc_pro_admin' ) ) {
		require_once __DIR__ . '/reports-local.php';
	}
}
if ( did_action( 'plugins_loaded' ) ) {
	siteflixcc_modules();
} else {
	add_action( 'plugins_loaded', 'siteflixcc_modules', 20 );
}
function siteflixcc_options() {
	return wp_parse_args(
		get_option( 'siteflixcc_options', array() ),
		array(
			'enabled'       => 0,
			'google'        => 1,
			'color'         => '#2459d3',
			'policy'        => '',
			'cookie_policy' => '',
			'legal_pages'   => array(),
			'revision'      => 3,
			'days'          => 180,
			'locale_mode'   => 'auto',
			'region'        => 'global',
			'selected'      => array(),
			'disabled'      => array(),
			'rules'         => array(),
			'credit'        => 0,
		)
	);
}
function siteflixcc_conflict() {
	return defined( 'cmplz_version' ) ||
		defined( 'CMPLZ_VERSION' ) ||
		class_exists( 'COMPLIANZ' ) ||
		(bool) preg_grep(
			'~complianz~i',
			array_merge(
				(array) get_option( 'active_plugins' ),
				array_keys(
					(array) get_site_option( 'active_sitewide_plugins', array() ),
				),
			),
		);
}
function siteflixcc_active() {
	return ! is_admin() && ! siteflixcc_conflict() && siteflixcc_options()['enabled'];
}
add_action(
	'admin_menu',
	function () {
		add_menu_page(
			'Siteflix Cookie Consent',
			'Siteflix Cookie Consent',
			'manage_options',
			'siteflix-cookie-consent',
			'siteflixcc_admin',
			'none',
			58,
		);
	}
);
add_action(
	'admin_init',
	function () {
		register_setting(
			'siteflixcc',
			'siteflixcc_options',
			array(
				'sanitize_callback' => function ( $v ) {
					if ( ! is_array( $v ) ) {
						return siteflixcc_options();
					}
					$old = siteflixcc_options();
					if ( isset( $v['revision'] ) && get_option( 'siteflixcc_options' ) ) {
						$adjusted = array_merge(
							$old,
							array(
								'legal_pages' => siteflixcc_sanitize_legal(
									$v['legal_pages'] ?? $old['legal_pages'],
								),
								'policy'      => esc_url_raw( $v['policy'] ?? $old['policy'] ),
							)
						);
						if ( siteflixcc_material_change( $old, $adjusted ) ) {
							$adjusted['revision']++;
						}
						return $adjusted;
					}
					if (
					isset( $v['design'] ) &&
					isset( $v['revision'] ) &&
					! get_option( 'siteflixcc_options' )
					) {
						$old['design'] = siteflixcc_design_clean( (array) $v['design'] );
					}
					if ( ( $v['section'] ?? '' ) === 'banner' ) {
						$next_design = siteflixcc_design_clean( (array) ( $v['design'] ?? array() ) );
						foreach ( $next_design as $key => $value ) {
							if ( preg_match( '/^(de|en)_/', $key ) && ( $old['design'][ $key ] ?? '' ) !== $value ) {
								$old['revision']++;
								break;
							}
						}
						$old['design'] = $next_design;
						$old['color']  = $old['design']['accent'];
						return $old;
					}
					$new = array_merge(
						$old,
						array(
							'enabled'       => empty( $v['enabled'] ) ? 0 : 1,
							'google'        => empty( $v['google'] ) ? 0 : 1,
							'color'         => sanitize_hex_color( $v['color'] ?? '' ) ? sanitize_hex_color( $v['color'] ?? '' ) : '#2459d3',
							'policy'        => esc_url_raw( $v['policy'] ?? '' ),
							'cookie_policy' => esc_url_raw( $v['cookie_policy'] ?? '' ),
							'legal_pages'   => siteflixcc_sanitize_legal(
								$v['legal_pages'] ?? $old['legal_pages'],
							),
							'design'        => $old['design'] ?? array(),
							'revision'      => $old['revision'],
						)
					);
					if ( siteflixcc_material_change( $old, $new ) || ! empty( $v['reset'] ) ) {
						$new['revision']++;
					}
					return $new;
				},
			)
		);
	}
);
require_once __DIR__ . '/designer.php';
require_once __DIR__ . '/assistant.php';
require_once __DIR__ . '/integrity.php';
require_once __DIR__ . '/recovery.php';
require_once __DIR__ . '/services.php';
require_once __DIR__ . '/dashboard.php';
function siteflixcc_patterns() {
	static $patterns = null;
	if ( null !== $patterns ) {
		return $patterns;
	}
	$parts = array(
		'analytics' => array( "_ga\b" ),
		'marketing' => array(),
		'external'  => array(),
	);
	foreach ( siteflixcc_catalog() as $entry ) {
		$parts[ $entry[0] ][] = substr( $entry[1], 1, -2 );
	}
	$patterns = array();
	foreach ( $parts as $category => $rules ) {
		$patterns[ $category ] = '~' . implode( '|', $rules ) . '~i';
	}
	return $patterns;
}
require_once __DIR__ . '/gate.php';
add_action(
	'template_redirect',
	function () {
		if ( siteflixcc_active() && ! is_feed() && ! is_embed() && ! wp_doing_ajax() && ! is_robots() && ! is_trackback() ) {
			add_filter( 'wp_template_enhancement_output_buffer', 'siteflixcc_block', 9999 );
		}
	},
	0
);
add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! siteflixcc_active() ) {
			return;
		}
		wp_enqueue_script( 'siteflixcc-guard', plugins_url( 'guard.js', __FILE__ ), array(), '1.0.15', false );
		$rules = wp_json_encode( (object) siteflixcc_options()['rules'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		$code = 'window.siteflixccRules=' . $rules . ';';
		if ( siteflixcc_options()['google'] ) {
			$code .= "window.dataLayer=window.dataLayer||[];window.gtag=window.gtag||function(){dataLayer.push(arguments)};gtag('consent','default',{analytics_storage:'denied',ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied'});";
		}
		wp_add_inline_script( 'siteflixcc-guard', $code, 'before' );
	},
	-9999
);
add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! siteflixcc_active() ) {
			return;
		}
		$o = siteflixcc_options();
		wp_enqueue_style(
			'siteflixcc',
			plugins_url( 'banner.css', __FILE__ ),
			array(),
			'1.0.15',
		);
		wp_enqueue_script(
			'siteflixcc',
			plugins_url( 'banner.js', __FILE__ ),
			array(),
			'1.0.15',
			true,
		);
		wp_script_add_data( 'siteflixcc', 'strategy', 'defer' );
		$de      = strpos( siteflixcc_language(), 'de' ) === 0;
		$strings = $de
		? array(
			'title'     => 'Deine Privatsphäre',
			'body'      =>
				'Optionale Dienste werden erst nach deiner Auswahl geladen.',
			'accept'    => 'Alle akzeptieren',
			'reject'    => 'Nur notwendige',
			'save'      => 'Auswahl speichern',
			'necessary' => 'Notwendig · immer aktiv',
			'analytics' => 'Statistik',
			'marketing' => 'Marketing',
			'external'  => 'Externe Medien',
			'settings'  => 'Cookie-Einstellungen',
			'policy'    => 'Datenschutz',
		)
		: array(
			'title'     => 'Your privacy',
			'body'      => 'Optional services are loaded after your selection.',
			'accept'    => 'Accept all',
			'reject'    => 'Necessary only',
			'save'      => 'Save selection',
			'necessary' => 'Necessary · always active',
			'analytics' => 'Analytics',
			'marketing' => 'Marketing',
			'external'  => 'External media',
			'settings'  => 'Cookie settings',
			'policy'    => 'Privacy policy',
		);
		$design  = siteflixcc_design( $o );
		foreach ( array( 'title', 'body', 'accept', 'reject', 'save', 'settings' ) as $k ) {
			$custom = $design[ ( $de ? 'de_' : 'en_' ) . $k ] ?? '';
			if ( '' !== $custom ) {
				$strings[ $k ] = $custom;
			}
		}
		$approved = array();
		foreach ( (array) get_option( 'siteflixcc_profiles', array() ) as $service => $row ) {
			if ( ! empty( $row['public'] ) ) {
				$approved[ $service ] = $row['public'];
			}
		}
		ksort( $approved );
		$scope = hash( 'sha256', wp_json_encode( array( 'siteflix-1', $approved, $o['rules'], $o['selected'], $o['disabled'] ) ) );
		wp_localize_script(
			'siteflixcc',
			'SITEFLIXCC',
			array(
				'text'         => apply_filters( 'siteflixcc_banner_strings', $strings ),
				'language'     => siteflixcc_language(),
				'design'       => $design,
				'color'        => $o['color'],
				'policy'       => apply_filters(
					'siteflixcc_privacy_url',
					siteflixcc_legal_url( 'policy', $o ),
				),
				'cookiePolicy' => apply_filters(
					'siteflixcc_cookie_policy_url',
					siteflixcc_legal_url( 'cookie_policy', $o ),
				),
				'revision'     => $o['revision'],
				'scope'        => $scope,
				'google'       => $o['google'],
				'days'         => (int) $o['days'],
				'disabled'     => $o['disabled'],
				'credit'       => (int) $o['credit'],
			)
		);
	}
);

add_shortcode(
	'siteflix_cookie_policy',
	function () {
		$de       = strpos( siteflixcc_language(), 'de' ) === 0;
		$scan     = get_option( 'siteflixcc_scan_result', array() );
		$profiles = get_option( 'siteflixcc_profiles', array() );
		$rows     = array();
		$listed   = $scan['services'] ?? array();
		foreach ( siteflixcc_options()['selected'] as $service ) {
			if ( isset( siteflixcc_catalog()[ $service ] ) ) {
				$listed[ $service ] = siteflixcc_catalog()[ $service ][0];
			}
		}
		foreach (
		$listed
		as $name => $category
		) {
			$public = $profiles[ $name ]['public'] ?? null;
			$detail = $public ? implode(
				' · ',
				array(
					$public['provider'],
					$public[ $de ? 'de' : 'en' ],
					( $de ? 'Speicherdauer ' : 'Retention ' ) . $public[ $de ? 'days_de' : 'days_en' ],
				)
			) : '';
			$rows[] = array(
				$name,
				$de
				? array(
					'analytics' => 'Statistik',
					'external'  => 'Externe Medien',
					'marketing' => 'Marketing',
				)[ $category ] ?? $category
				: $category,
				'' !== $detail ? $detail : ( ! isset( $scan['services'][ $name ] ) ? ( $de ? 'Manuell zugeordnet' : 'Manually assigned' ) : ( ( ! empty( $scan['retained'] ) || get_option( 'siteflixcc_scan_failure' ) )
					? ( $de ? 'Scan unvollständig' : 'Incomplete scan' )
					: ( $de ? 'Hinweis aus dem Quelltext' : 'Source code indicator' ) ) ),
			);
		}
		$out =
		'<p>' .
		esc_html(
			$de
				? 'Die Übersicht beruht auf der Konfiguration und dem letzten gespeicherten HTML-Scan. Ein Eintrag belegt keinen tatsächlichen Browserzugriff.'
				: 'This overview uses configured services and the last saved HTML scan. An entry does not establish that a browser accessed the service.',
		) .
		'</p><table><thead><tr><th>Service</th><th>' .
		esc_html( $de ? 'Kategorie' : 'Category' ) .
		'</th><th>' .
		esc_html( $de ? 'Angaben zum Dienst' : 'Service details' ) .
		'</th></tr></thead><tbody>';
		if ( get_option( 'siteflixcc_scan_failure' ) || in_array( 'failed', $scan['pages'] ?? array(), true ) ) {
			$out = '<p>' . esc_html( $de ? 'Die Prüfung war unvollständig. Frühere Hinweise können enthalten sein.' : 'The scan was incomplete. Earlier findings may be included.' ) . '</p>' . $out;
		}
		foreach ( $rows as $r ) {
			$out .= '<tr>';
			foreach ( $r as $v ) {
				$out .= '<td>' . esc_html( $v ) . '</td>';
			}
			$out .= '</tr>';
		}
		$out .= '</tbody></table>';
		if ( siteflixcc_options()['enabled'] && ! siteflixcc_conflict() ) {
			$out .= '<h3>' . esc_html( $de ? 'Ihre Auswahl' : 'Your choice' ) . '</h3><p>' .
			esc_html(
				$de ? 'Siteflix speichert Auswahl, Konfigurationskennung und Speicherzeitpunkt im lokalen Browserspeicher unter siteflixcc_consent. Das Banner berücksichtigt die Auswahl bis zu ' . (int) siteflixcc_options()['days'] . ' Tage. Sie können sie in den Cookie-Einstellungen ändern. Bei gesperrtem Speicher kann die Abfrage erneut erscheinen.'
				: 'Siteflix stores your choice, a configuration identifier and a timestamp in browser local storage under siteflixcc_consent. The banner honours the choice for up to ' . (int) siteflixcc_options()['days'] . ' days. You can change it in cookie settings. If storage is blocked, the prompt may reappear.'
			) . '</p>';
		}
		return $out;
	}
);
