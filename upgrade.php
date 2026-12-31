<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}
function siteflixcc_catalog() {
	return array(
		'Plausible'             => array( 'analytics', '~(?:^|[/.\s"\x27(=])plausible\.io\.?(?::[0-9]{1,5})?/(?:js/|api/event)~i' ),
		'Fathom'                => array( 'analytics', '~(?:^|[/.\s"\x27(=])cdn\.usefathom\.com\.?(?::[0-9]{1,5})?/script\.js~i' ),
		'Mixpanel'              => array( 'analytics', '~(?:^|[/.\s"\x27(=])api\.mixpanel\.com\.?(?=[:/?#\s"\x27]|$)~i' ),
		'Amplitude'             => array( 'analytics', '~(?:^|[/.\s"\x27(=])api2\.amplitude\.com\.?(?=[:/?#\s"\x27]|$)~i' ),
		'Reddit Pixel'          => array( 'marketing', '~(?:^|[/.\s"\x27(=])www\.redditstatic\.com\.?(?::[0-9]{1,5})?/ads/~i' ),
		'Snap Pixel'            => array( 'marketing', '~(?:^|[/.\s"\x27(=])sc-static\.net\.?(?::[0-9]{1,5})?/scevent\.min\.js~i' ),
		'Quora Pixel'           => array( 'marketing', '~(?:^|[/.\s"\x27(=])a\.quora\.com\.?(?::[0-9]{1,5})?/qevents\.js~i' ),
		'Taboola'               => array( 'marketing', '~(?:^|[/.\s"\x27(=])cdn\.taboola\.com\.?(?=[:/?#\s"\x27]|$)~i' ),
		'Wistia'                => array( 'external', '~(?:^|[/.\s"\x27(=])fast\.wistia\.net\.?(?=[:/?#\s"\x27]|$)~i' ),
		'Dailymotion'           => array( 'external', '~(?:^|[/.\s"\x27(=])www\.dailymotion\.com\.?(?::[0-9]{1,5})?/embed/~i' ),
		'Twitch Player'         => array( 'external', '~(?:^|[/.\s"\x27(=])player\.twitch\.tv\.?(?=[:/?#\s"\x27]|$)~i' ),
		'Loom Embed'            => array( 'external', '~(?:^|[/.\s"\x27(=])www\.loom\.com\.?(?::[0-9]{1,5})?/embed/~i' ),

		'LinkedIn Insight'      => array( 'marketing', '~snap\.licdn\.com|px\.ads\.linkedin\.com~i' ),
		'Pinterest Tag'         => array( 'marketing', '~s\.pinimg\.com\.?(?::[0-9]{1,5})?/ct|ct\.pinterest\.com~i' ),
		'Microsoft Advertising' => array( 'marketing', '~bat\.bing\.com~i' ),
		'X Pixel'               => array( 'marketing', '~static\.ads-twitter\.com|analytics\.twitter\.com~i' ),
		'Spotify Embed'         => array( 'external', '~open\.spotify\.com\.?(?::[0-9]{1,5})?/embed~i' ),
		'SoundCloud Player'     => array( 'external', '~w\.soundcloud\.com\.?(?::[0-9]{1,5})?/player~i' ),

		'Microsoft Clarity'     => array( 'analytics', '~clarity\.ms~i' ),
		'Hotjar'                => array( 'analytics', '~hotjar\.com~i' ),
		'Matomo'                => array( 'analytics', '~matomo\.js~i' ),
		'TikTok Pixel'          => array( 'marketing', '~analytics\.tiktok\.com~i' ),
		'Google Analytics'      => array(
			'analytics',
			'~analytics\.google\.com|google-analytics\.com|googletagmanager\.com\.?(?::[0-9]{1,5})?/gtag|gtag\s*\(~i',
		),
		'Google Tag Manager'    => array( 'marketing', '~googletagmanager\.com\.?(?::[0-9]{1,5})?/(?:gtm|ns\.html)~i' ),
		'Google Fonts'          => array( 'external', '~fonts\.(googleapis|gstatic)\.com~i' ),
		'YouTube'               => array( 'external', '~youtube(?:-nocookie)?\.com|youtu\.be~i' ),
		'Vimeo'                 => array( 'external', '~vimeo\.com~i' ),
		'Meta Pixel'            => array(
			'marketing',
			'~connect\.facebook\.net|facebook\.com\.?(?::[0-9]{1,5})?/tr|fbq\s*\(~i',
		),
		'Google Ads'            => array(
			'marketing',
			'~doubleclick\.net|googleadservices\.com|AW-\d+~i',
		),
		'Google Maps'           => array( 'external', '~maps\.google|google\.com\.?(?::[0-9]{1,5})?/maps~i' ),
	);
}
function siteflixcc_scan_saved() {
	return siteflixcc_inventory_scan();
}
add_action( 'siteflixcc_daily_scan', 'siteflixcc_scan_saved' );
function siteflixcc_ensure_daily_scan() {
	if ( ! wp_next_scheduled( 'siteflixcc_daily_scan' ) ) {
		wp_schedule_event( time() + 3600, 'daily', 'siteflixcc_daily_scan' );
	}
}
register_activation_hook( __DIR__ . '/siteflix-cookie-consent.php', 'siteflixcc_ensure_daily_scan' );
add_action( 'admin_init', 'siteflixcc_ensure_daily_scan' );
register_deactivation_hook(
	__DIR__ . '/siteflix-cookie-consent.php',
	function () {
		wp_clear_scheduled_hook( 'siteflixcc_daily_scan' );
	},
);
