<?php
defined( 'ABSPATH' ) || exit();

function siteflixcc_check_package( $root, $main ) {
	$path = $root . '/integrity.json';
	if ( is_link( $path ) || ! is_readable( $path ) || filesize( $path ) > 65536 ) {
		return array( 'integrity.json' );
	}
	$manifest = json_decode( (string) file_get_contents( $path ), true );
	$files    = $manifest['files'] ?? null;
	if ( ! is_array( $files ) || ! isset( $files[ $main ] ) || count( $files ) > 150 ) {
		return array( 'integrity.json' );
	}
	$issues = array();
	foreach ( $files as $name => $expected ) {
		if ( ! is_string( $name ) || ! preg_match( '~^(?:sdk/)?[a-zA-Z0-9_-]+\.(?:php|js|css|svg|txt)$~D', $name ) ||
			! is_string( $expected ) || ! preg_match( '/^[a-f0-9]{64}$/D', $expected ) ) {
			return array( 'integrity.json' );
		}
		$file = $root . '/' . $name;
		if ( is_link( dirname( $file ) ) || is_link( $file ) || ! is_file( $file ) || ! is_readable( $file ) ||
			filesize( $file ) > 2097152 || hash_file( 'sha256', $file ) !== $expected ) {
			$issues[] = $name;
		}
	}
	return $issues;
}

function siteflixcc_integrity_run() {
	$free   = siteflixcc_check_package( __DIR__, 'siteflix-cookie-consent.php' );
	$errors = array();
	foreach ( $free as $file ) {
		$errors[] = 'Siteflix / ' . $file;
	}
	if ( function_exists( 'siteflixcc_pro_integrity' ) ) {
		foreach ( siteflixcc_pro_integrity() as $file ) {
			$errors[] = 'Pro / ' . $file;
		}
	} elseif ( defined( 'SITEFLIXCC_PRO_BUILD' ) ) {
		$errors[] = 'Pro / integrity.json';
	}
	$state = array(
		'build'  => '1.0.15|' . ( defined( 'SITEFLIXCC_PRO_BUILD' ) ? SITEFLIXCC_PRO_BUILD : 'free' ),
		'time'   => time(),
		'errors' => $errors,
	);
	update_option( 'siteflixcc_integrity', $state, false );
	return $state;
}
add_action( 'siteflixcc_daily_scan', 'siteflixcc_integrity_run', 0, 0 );
add_action(
	'admin_init',
	function () {
		if ( ! current_user_can( 'manage_options' ) || wp_doing_ajax() ) {
			return;
		}
		$last  = get_option( 'siteflixcc_integrity', array() );
		$build = '1.0.15|' . ( defined( 'SITEFLIXCC_PRO_BUILD' ) ? SITEFLIXCC_PRO_BUILD : 'free' );
		if ( ( $last['build'] ?? '' ) !== $build || time() - ( $last['time'] ?? 0 ) > DAY_IN_SECONDS ) {
			siteflixcc_integrity_run();
		}
	}
);
add_action(
	'admin_notices',
	function () {
		if ( ! current_user_can( 'manage_options' ) || empty( get_option( 'siteflixcc_integrity', array() )['errors'] ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>Siteflix Cookie Consent · <a href="' .
		esc_url( admin_url( 'admin.php?page=siteflix-cookie-consent&tab=migration' ) ) . '">' .
		esc_html( strpos( get_user_locale(), 'de' ) === 0 ? 'Plugin-Dateien prüfen' : 'Review plugin files' ) . '</a></p></div>';
	}
);
function siteflixcc_integrity_panel( $t ) {
	$result = siteflixcc_integrity_run();
	echo '<h2>' . esc_html( $t( 'Dateiprüfung', __( 'File integrity', 'siteflix-cookie-consent' ) ) ) . '</h2><p>' .
		esc_html( wp_date( 'Y-m-d H:i:s', $result['time'] ) ) . ' · SHA-256 · ' .
		( empty( $result['errors'] ) ? esc_html( $t( 'Alle gelisteten Dateien stimmen überein.', __( 'All listed files match.', 'siteflix-cookie-consent' ) ) ) :
		esc_html( $t( 'Dateien fehlen oder weichen ab. Paket und Version prüfen.', __( 'Missing or changed files. Check the package and version.', 'siteflix-cookie-consent' ) ) ) ) . '</p>';
	foreach ( $result['errors'] as $name ) {
		echo '<p><code>' . esc_html( $name ) . '</code></p>';
	}
	echo '<p>' . esc_html(
		$t( 'Geprüft werden die gelisteten Programmdateien der aktiven Pakete. Sprachdateien und zusätzliche Dateien bleiben unberücksichtigt.', __( 'Checks listed program files of active packages. Language files and extra files are excluded.', 'siteflix-cookie-consent' ) )
	) . '</p>';
}
add_filter(
	'site_status_tests',
	function ( $tests ) {
		$tests['direct']['siteflixcc_integrity'] = array(
			'label' => 'Siteflix Cookie Consent',
			'test'  => function () {
				$issues = siteflixcc_integrity_run()['errors'];
				$de     = strpos( get_user_locale(), 'de' ) === 0;
				return array(
					'label'       => 'Siteflix Cookie Consent · ' . ( $issues ?
						( $de ? 'Dateien prüfen' : 'Review files' ) : ( $de ? 'Dateiprüfung bestanden' : 'File check passed' ) ),
					'status'      => $issues ? 'recommended' : 'good',
					'badge'       => array(
						'label' => 'Siteflix',
						'color' => 'blue',
					),
					'description' => '<p>' . esc_html(
						$issues ? implode( ', ', $issues ) :
						( $de ? 'Gelistete Programmdateien stimmen überein.' : 'Listed program files match.' )
					) . '</p>',
					'actions'     => '',
					'test'        => 'siteflixcc_integrity',
				);
			},
		);
		return $tests;
	}
);
