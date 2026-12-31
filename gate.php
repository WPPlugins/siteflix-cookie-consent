<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}
function siteflixcc_categories( $text ) {
	$out = array();
	foreach ( siteflixcc_patterns() as $key => $pattern ) {
		if ( preg_match( $pattern, $text ) ) {
			$out[] = $key;
		}
	}
	foreach ( siteflixcc_options()['rules'] as $host => $cat ) {
		if ( preg_match( '~//(?:[a-z0-9-]+\.)*' . preg_quote( $host, '~' ) . '\.?(?=[:/?#\s"\x27]|$)~i', $text ) ) {
			$out[] = $cat;
		}
	}
	return array_unique( $out );
}
function siteflixcc_google_connection_hint( $url, $rel ) {
	return in_array( strtolower( trim( (string) $rel ) ), array( 'dns-prefetch', 'preconnect' ), true )
		&& preg_match( '~^(?:https?:)?//(?:www\.)?googletagmanager\.com\.?(:[0-9]{1,5})?/?$~iD', trim( $url ) );
}

function siteflixcc_block( $html ) {
	if (
		! preg_match( '~<html[\s>]~i', $html ) ||
		! class_exists( 'WP_HTML_Tag_Processor' )
	) {
		return $html;
	}
	$html = siteflixcc_fonts_rewrite( $html );
	$p    = new WP_HTML_Tag_Processor( $html );
	while ( $p->next_tag() ) {
		$tag = $p->get_tag();
		// Never accept replay instructions from page content.
		foreach (
			(array) $p->get_attribute_names_with_prefix( 'data-siteflixcc-' )
			as $attr
		) {
			$p->remove_attribute( $attr );
		}
		if (
			! in_array(
				$tag,
				array(
					'SCRIPT',
					'IFRAME',
					'IMG',
					'SOURCE',
					'VIDEO',
					'AUDIO',
					'LINK',
					'STYLE',
				),
				true,
			)
		) {
			continue;
		}
		$type = (string) $p->get_attribute( 'type' );
		if (
			'SCRIPT' === $tag && in_array(
				strtolower( trim( $type ) ),
				array( 'application/json', 'application/ld+json', 'text/plain' ),
				true,
			)
		) {
			continue;
		}
		$attrs = array();
		$cats  = array();
		foreach (
			'LINK' === $tag
				? array( 'href', 'imagesrcset' )
				: array( 'src', 'srcset', 'srcdoc', 'poster' )
			as $key
		) {
			$url = $p->get_attribute( $key );
			if ( ! is_string( $url ) ) {
				continue;
			}
			if ( 'LINK' === $tag && 'href' === $key && siteflixcc_google_connection_hint( $url, $p->get_attribute( 'rel' ) ) ) {
				// Optional connection hints need no replay. Consent still controls the script itself.
				$p->set_attribute( 'data-siteflixcc-google-hint', $url );
				$p->remove_attribute( 'href' );
				continue;
			}
			$attrs[ $key ] = $url;
			$cats          = array_merge( $cats, siteflixcc_categories( $url ) );
		}
		if ( ( 'SCRIPT' === $tag && ! isset( $attrs['src'] ) ) || 'STYLE' === $tag ) {
			if (
				in_array(
					$p->get_attribute( 'id' ),
					array( 'siteflixcc-guard-js-before', 'siteflixcc-js-extra', 'siteflixcc-guard-js' ),
					true,
				)
			) {
				continue;
			}
			$body = method_exists( $p, 'get_modifiable_text' )
				? $p->get_modifiable_text()
				: '';
			$cats = array_merge( $cats, siteflixcc_categories( $body ) );
			if ( 'SCRIPT' === $tag && preg_match( '~fbq\s*\(|doubleclick|AW-\d+~i', $body ) ) {
				$cats[] = 'marketing';
			}
			if ( 'SCRIPT' === $tag && preg_match( '~googlesitekit.*tracking~i', $body ) ) {
				$cats[] = 'analytics';
			}
		}
		if ( ! $cats ) {
			continue;
		}
		$p->set_attribute(
			'data-siteflixcc-category',
			implode( ' ', array_unique( $cats ) ),
		);
		foreach ( $attrs as $key => $url ) {
			$p->set_attribute( 'data-siteflixcc-held-' . $key, $url );
			$p->remove_attribute( $key );
		}
		if ( in_array( $tag, array( 'SCRIPT', 'STYLE' ), true ) ) {
			$p->set_attribute( 'data-siteflixcc-type', $type );
			$p->set_attribute( 'type', 'text/plain' );
			if ( 'SCRIPT' === $tag && ! isset( $attrs['src'] ) ) {
				$p->set_attribute( 'data-siteflixcc-inline', '1' );
			}
		}
	}
	return $p->get_updated_html();
}
