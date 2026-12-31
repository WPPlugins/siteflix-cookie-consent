<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}
// Explicit administrator action; no remote downloads during visitor requests.
function siteflixcc_font_urls( $html ) {
	$urls = array();
	if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
		return $urls;
	}
	$p = new WP_HTML_Tag_Processor( $html );
	while ( $p->next_tag( 'LINK' ) ) {
		$u = $p->get_attribute( 'href' );
		if (
			is_string( $u ) &&
			preg_match( '~^https://fonts\.googleapis\.com/css2?\?~i', $u )
		) {
			$urls[] = $u;
		}
	}
	return array_unique( $urls );
}
function siteflixcc_font_fetch( $url, $host, $limit ) {
	if (
		! is_string( $url ) ||
		strpos( $url, 'https://' . $host . '/' ) !== 0 ||
		wp_parse_url( $url, PHP_URL_SCHEME ) !== 'https' ||
		wp_parse_url( $url, PHP_URL_HOST ) !== $host
	) {
		return false;
	}
	$r = wp_safe_remote_get(
		$url,
		array(
			'timeout'             => 10,
			'redirection'         => 0,
			'limit_response_size' => $limit,
			'user-agent'          => 'Mozilla/5.0 Chrome/120.0.0.0 Safari/537.36',
		)
	);
	return ! is_wp_error( $r ) &&
		wp_remote_retrieve_response_code( $r ) === 200 &&
		strlen( wp_remote_retrieve_body( $r ) ) < $limit
		? wp_remote_retrieve_body( $r )
		: false;
}
// Publish complete files only. Preserve existing content on failed updates.
function siteflixcc_font_store( $path, $bytes ) {
	if ( is_link( $path ) ) {
		return false;
	}
	if ( is_file( $path ) && hash_file( 'sha256', $path ) === hash( 'sha256', $bytes ) ) {
		return true;
	}
	global $wp_filesystem;
	require_once ABSPATH . 'wp-admin/includes/file.php';
	if ( 'direct' !== get_filesystem_method( array(), dirname( $path ) ) || ! WP_Filesystem( false, dirname( $path ) ) ) {
		return false;
	}
	$temp = $path . '.' . wp_generate_uuid4() . '.tmp';
	if ( $wp_filesystem->exists( $temp ) || is_link( $temp ) ) {
		return false;
	}
	if ( $wp_filesystem->put_contents( $temp, $bytes, FS_CHMOD_FILE )
		&& hash_equals( hash( 'sha256', $bytes ), (string) hash_file( 'sha256', $temp ) )
		&& ! is_link( $path ) && $wp_filesystem->move( $temp, $path, true ) ) {
		return true;
	}
	$wp_filesystem->delete( $temp );
	return false;
}
function siteflixcc_font_import() {
	if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
		return false;
	}
	$r = wp_safe_remote_get(
		home_url( '/' ),
		array(
			'timeout'             => 15,
			'redirection'         => 0,
			'limit_response_size' => 2000000,
		)
	);
	if ( is_wp_error( $r ) || wp_remote_retrieve_response_code( $r ) !== 200 ) {
		return false;
	}
	$html = wp_remote_retrieve_body( $r );
	$urls = array_merge(
		siteflixcc_font_urls( $html ),
		get_option( 'siteflixcc_scan_result', array() )['font_urls'] ?? array(),
	);
	$p    = new WP_HTML_Tag_Processor( $html );
	while ( $p->next_tag( 'LINK' ) ) {
		$u =
			$p->get_attribute( 'data-siteflixcc-held-href' ) ? $p->get_attribute( 'data-siteflixcc-held-href' ) :
			$p->get_attribute( 'data-siteflixcc-url' );
		if (
			is_string( $u ) &&
			preg_match( '~^https://fonts\.googleapis\.com/css2?\?~i', $u )
		) {
			$urls[] = $u;
		}
	}
	$up = wp_upload_dir();
	if ( $up['error'] ) {
		return false;
	}
	$dir = $up['basedir'] . '/siteflix-fonts';
	if ( is_link( $dir ) || ! wp_mkdir_p( $dir ) ) {
		return false;
	}
	$map       = (array) get_option( 'siteflixcc_local_fonts', array() );
	$count     = 0;
	$remaining = 16000000;
	$requests  = 32;
	$deadline  = microtime( true ) + 25;
	$cache     = array();
	foreach ( array_slice( array_unique( $urls ), 0, 10 ) as $u ) {
		if ( $requests-- <= 0 || microtime( true ) >= $deadline ) {
			break;
		}
		$css = siteflixcc_font_fetch( $u, 'fonts.googleapis.com', 250000 );
		if ( ! $css || strpos( $css, chr( 92 ) ) !== false || preg_match( '~@import|<|expression\s*\(~i', $css ) ) {
			continue;
		}
		$ok  = true;
		$css = preg_replace_callback(
			'~url\(\s*[\x22\x27]?(https://fonts\.gstatic\.com/[^\s\x22\x27)]+)[\x22\x27]?\s*\)~i',
			function ( $m ) use ( $dir, &$ok, &$remaining, &$requests, &$cache, $deadline ) {
				if ( isset( $cache[ $m[1] ] ) ) {
					return $cache[ $m[1] ];
				}
				if ( ! $ok || $requests-- <= 0 || $remaining < 48 || microtime( true ) >= $deadline ) {
					$ok = false;
					return $m[0];
				}
				$data       = siteflixcc_font_fetch( $m[1], 'fonts.gstatic.com', min( 2000000, $remaining + 1 ) );
				$remaining -= false === $data ? min( 2000000, $remaining ) : strlen( $data );
				if (
					! $data ||
					strlen( $data ) < 48 ||
					strlen( $data ) !== unpack( 'Nlength', substr( $data, 8, 4 ) )['length'] ||
					! in_array( substr( $data, 0, 4 ), array( 'wOF2', 'wOFF' ), true )
				) {
					$ok = false;
					return $m[0];
				}
				$name =
					hash( 'sha256', $data ) .
					( substr( $data, 0, 4 ) === 'wOF2' ? '.woff2' : '.woff' );
				if (
					! siteflixcc_font_store( $dir . '/' . $name, $data )
				) {
					$ok = false;
					return $m[0];
				}
				$cache[ $m[1] ] = 'url(' . $name . ')';
				return $cache[ $m[1] ];
			},
			$css,
		);
		if (
			! $ok || ! is_string( $css ) || ! preg_match( '~url[(][a-f0-9]{64}[.]woff2?[)]~', $css ) ||
			! preg_match( '~@font-face~i', $css ) ||
			preg_match( '~url\((?![a-f0-9]{64}\.woff2?\))~i', $css ) ||
			preg_match( '~url\(\s*[\x22\x27]?(?:https?:|//|data:)~i', $css )
		) {
			continue;
		}
		$name = hash( 'sha256', $css ) . '.css';
		if (
			siteflixcc_font_store( $dir . '/' . $name, $css )
		) {
			$map[ $u ] = $name;
			++$count;
		}
	}
	update_option( 'siteflixcc_local_fonts', $map, false );
	return $count;
}
function siteflixcc_fonts_rewrite( $html ) {
	$map = (array) get_option( 'siteflixcc_local_fonts', array() );
	if ( ! $map || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
		return $html;
	}
	$up = wp_upload_dir();
	$p  = new WP_HTML_Tag_Processor( $html );
	while ( $p->next_tag( 'LINK' ) ) {
		$u = $p->get_attribute( 'href' );
		if (
			is_string( $u ) &&
			isset( $map[ $u ] ) &&
			is_string( $map[ $u ] ) &&
			preg_match( '/^[a-f0-9]{64}[.]css$/D', $map[ $u ] ) &&
			! $up['error'] &&
			! is_link( $up['basedir'] . '/siteflix-fonts/' . $map[ $u ] ) &&
			is_file( $up['basedir'] . '/siteflix-fonts/' . basename( $map[ $u ] ) )
		) {
			$p->set_attribute(
				'href',
				trailingslashit( $up['baseurl'] ) .
					'siteflix-fonts/' .
					basename( $map[ $u ] ),
			);
		}
	}
	return $p->get_updated_html();
}
