<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}
function siteflixcc_language() {
	$mode = siteflixcc_options()['locale_mode'];
	if ( in_array( $mode, array( 'de', 'en' ), true ) ) {
		return $mode;
	}
	$lang = function_exists( 'pll_current_language' )
		? pll_current_language( 'locale' )
		: '';
	if ( ! $lang ) {
		$lang = apply_filters( 'wpml_current_language', null );
	}
	if ( ! $lang ) {
		$lang = determine_locale();
	}
	return sanitize_key( strtolower( str_replace( '_', '-', $lang ) ) );
}
function siteflixcc_legal_url( $kind, $o ) {
	$lang = ( $o['locale_mode'] ?? 'auto' ) === 'auto' ? siteflixcc_language() : $o['locale_mode'];
	$base = explode( '-', $lang )[0];
	$map  = $o['legal_pages'] ?? array();
	$id   = (int) ( $map[ $lang ][ $kind ] ?? ( $map[ $base ][ $kind ] ?? 0 ) );
	if ( $id && get_post_status( $id ) === 'publish' && ! get_post_field( 'post_password', $id ) ) {
		return get_permalink( $id );
	}
	$url = $o[ $kind ] ?? '';
	if ( ! $url && 'policy' === $kind ) {
		$url = get_privacy_policy_url();
	}
	return $url;
}
function siteflixcc_legal_fields( $o, $t ) {
	$langs = array(
		'de' => 'Deutsch',
		'en' => 'English',
	);
	if ( function_exists( 'pll_languages_list' ) ) {
		foreach ( pll_languages_list( array( 'fields' => 'slug' ) ) as $l ) {
			$langs[ sanitize_key( $l ) ] = $l;
		}
	}
	foreach (
		(array) apply_filters(
			'wpml_active_languages',
			null,
			array(
				'skip_missing' => 0,
			)
		)
		as $l
	) {
		if ( ! empty( $l['language_code'] ) ) {
			$langs[ sanitize_key( $l['language_code'] ) ] =
				$l['native_name'] ?? $l['language_code'];
		}
	}
	$pages = get_posts(
		array(
			'post_type'        => 'page',
			'post_status'      => array( 'publish', 'draft', 'private', 'pending' ),
			'numberposts'      => -1,
			'orderby'          => 'title',
			'order'            => 'ASC',
			'suppress_filters' => false,
			'lang'             => '',
		)
	);
	echo '<h2>' .
		esc_html( $t( 'Rechtstexte nach Sprache', __( 'Legal pages by language', 'siteflix-cookie-consent' ) ) ) .
		'</h2><p>' .
		esc_html(
			$t( 'Nur veröffentlichte Seiten werden im Banner verlinkt.', __( 'Only published pages are linked in the banner.', 'siteflix-cookie-consent' ) )
		) .
		'</p>';
	foreach ( $langs as $lang => $name ) {
		echo '<fieldset style="border:1px solid #dbe3ee;padding:12px;margin:12px 0"><legend>' .
			esc_html( $name ) .
			'</legend>';
		foreach (
			array(
				'policy'        => esc_html( $t( 'Datenschutzerklärung', __( 'Privacy policy', 'siteflix-cookie-consent' ) ) ),
				'cookie_policy' => esc_html( $t( 'Cookie-Richtlinie', __( 'Cookie policy', 'siteflix-cookie-consent' ) ) ),
			)
			as $kind => $label
		) {
			echo '<label>' .
				esc_html( $label ) .
				' <select name="siteflixcc_options[legal_pages][' .
				esc_attr( $lang ) .
				'][' .
				esc_attr( $kind ) .
				']"><option value="0">' .
				esc_html( $t( 'Standard-URL verwenden', __( 'Use fallback URL', 'siteflix-cookie-consent' ) ) ) .
				'</option>';
			foreach ( $pages as $p ) {
				echo '<option value="' .
					(int) $p->ID .
					'" ' .
					selected(
						$o['legal_pages'][ $lang ][ $kind ] ?? 0,
						$p->ID,
						false,
					) .
					'>' .
					esc_html(
						$p->post_title .
							' (#' .
							$p->ID .
							' / ' .
							$p->post_status .
							')',
					) .
					'</option>';
			}
			echo '</select></label>';
		}
		echo '</fieldset>';
	}
}
function siteflixcc_sanitize_legal( $map ) {
	$out = array();
	foreach ( (array) $map as $lang => $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		foreach ( array( 'policy', 'cookie_policy' ) as $kind ) {
			$id                                    = absint( $row[ $kind ] ?? 0 );
			$out[ sanitize_key( $lang ) ][ $kind ] =
				get_post_type( $id ) === 'page' ? $id : 0;
		}
	}
	return $out;
}
