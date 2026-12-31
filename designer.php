<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}
function siteflixcc_design_defaults() {
	return array(
		'accent'      => '#2459d3',
		'background'  => '#ffffff',
		'text'        => '#172033',
		'position'    => 'right',
		'size'        => 16,
		'padding'     => 24,
		'button'      => 8,
		'border'      => 1,
		'font'        => 'system-ui',
		'width'       => 460,
		'radius'      => 16,
		'shadow'      => 1,
		'logo'        => 0,
		'de_title'    => '',
		'de_body'     => '',
		'de_accept'   => '',
		'de_reject'   => '',
		'de_save'     => '',
		'de_settings' => '',
		'en_title'    => '',
		'en_body'     => '',
		'en_accept'   => '',
		'en_reject'   => '',
		'en_save'     => '',
		'en_settings' => '',
	);
}
function siteflixcc_design_clean( $v ) {
	$d = siteflixcc_design_defaults();
	foreach ( array( 'accent', 'background', 'text' ) as $k ) {
		$d[ $k ] = sanitize_hex_color( $v[ $k ] ?? '' ) ? sanitize_hex_color( $v[ $k ] ?? '' ) : $d[ $k ];
	}
	$d['position'] = in_array(
		$v['position'] ?? '',
		array( 'right', 'left', 'bottom', 'top', 'center' ),
		true,
	)
		? $v['position']
		: 'right';
	foreach (
		array(
			'size'    => array( 14, 22 ),
			'padding' => array( 12, 40 ),
			'button'  => array( 0, 30 ),
			'border'  => array( 0, 5 ),
		)
		as $key => $range
	) {
		$d[ $key ] = max( $range[0], min( $range[1], absint( $v[ $key ] ?? $d[ $key ] ) ) );
	}
	$d['font']   = in_array(
		$v['font'] ?? '',
		array( 'system-ui', 'Arial', 'Georgia', 'inherit' ),
		true,
	)
		? $v['font']
		: 'system-ui';
	$d['width']  = max( 320, min( 1000, absint( $v['width'] ?? 460 ) ) );
	$d['radius'] = min( 40, absint( $v['radius'] ?? 16 ) );
	$d['shadow'] = empty( $v['shadow'] ) ? 0 : 1;
	$id          = absint( $v['logo'] ?? 0 );
	$d['logo']   = wp_attachment_is_image( $id ) ? $id : 0;
	foreach ( $d as $k => $val ) {
		if ( preg_match( '/^(de|en)_/', $k ) ) {
			$d[ $k ] = sanitize_text_field( $v[ $k ] ?? '' );
		}
	}
	return $d;
}
function siteflixcc_design( $o ) {
	$d            = wp_parse_args(
		$o['design'] ?? array(),
		array_merge( siteflixcc_design_defaults(), array( 'accent' => $o['color'] ) ),
	);
	$d['logoUrl'] = $d['logo']
		? wp_get_attachment_image_url( $d['logo'], 'medium' )
		: '';
	return $d;
}
add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( current_user_can( 'manage_options' ) ) {
			wp_enqueue_style( 'siteflixcc-menu', plugins_url( 'menu.css', __FILE__ ), array(), '1.0.15' );
		}
		if ( 'toplevel_page_siteflix-cookie-consent' === $hook ) {
			wp_enqueue_style( 'siteflixcc-workspace', plugins_url( 'workspace.css', __FILE__ ), array(), '1.0.15' );
			wp_enqueue_media();
			wp_enqueue_script(
				'siteflixcc-designer',
				plugins_url( 'designer.js', __FILE__ ),
				array(),
				'1.0.15',
				true,
			);
		}
	}
);
function siteflixcc_designer( $o, $t ) {
	$d        = siteflixcc_design( $o );
	$defaults = siteflixcc_design_defaults();
	?><form method="post" action="options.php" id="siteflixcc-design"><?php settings_fields( 'siteflixcc' ); ?><input type="hidden" name="siteflixcc_options[section]" value="banner">
<h2><?php echo esc_html( $t( 'Designvorlagen', __( 'Design presets', 'siteflix-cookie-consent' ) ) ); ?></h2>
<p><?php echo esc_html( $t( 'Vorlagen behalten Texte und Logo. Erst das Speichern ändert das Banner.', __( 'Presets preserve copy and logo. Save to change the banner.', 'siteflix-cookie-consent' ) ) ); ?></p>
<div class="siteflixcc-presets" id="siteflixcc-presets"></div>
<div class="siteflixcc-check" id="siteflixcc-check">
<strong><?php echo esc_html( $t( 'Kontrast zum Hintergrund', __( 'Contrast against background', 'siteflix-cookie-consent' ) ) ); ?></strong>
<p role="status" id="siteflixcc-ratios"></p>
<button class="button" id="siteflixcc-repair" type="button"><?php echo esc_html( $t( 'Kontrast korrigieren', __( 'Fix contrast', 'siteflix-cookie-consent' ) ) ); ?></button>
<button class="button" id="siteflixcc-undo" type="button" disabled><?php echo esc_html( $t( 'Letzte Aktion rückgängig', __( 'Undo last action', 'siteflix-cookie-consent' ) ) ); ?></button>
<a class="button" href="#siteflixcc-stage"><?php echo esc_html( $t( 'Zur Vorschau', __( 'View preview', 'siteflix-cookie-consent' ) ) ); ?></a>
</div>
<div class="design-grid"><fieldset><legend><?php echo esc_html( $t( 'Farben & Layout', __( 'Colours & layout', 'siteflix-cookie-consent' ) ) ); ?></legend>
	<?php
	foreach ( array(
		'accent'     => esc_html( $t( 'Akzentfarbe', __( 'Accent colour', 'siteflix-cookie-consent' ) ) ),
		'background' => esc_html( $t( 'Hintergrund', __( 'Background', 'siteflix-cookie-consent' ) ) ),
		'text'       => esc_html( $t( 'Textfarbe', __( 'Text colour', 'siteflix-cookie-consent' ) ) ),
	) as $k => $label ) {
		?>
										<label><?php echo esc_html( $label ); ?> <input type="color" data-design="<?php echo esc_attr( $k ); ?>" name="siteflixcc_options[design][<?php echo esc_attr( $k ); ?>]" value="<?php echo esc_attr( $d[ $k ] ); ?>"></label><?php } ?><label><?php echo esc_html( $t( 'Position', __( 'Position', 'siteflix-cookie-consent' ) ) ); ?> <select data-design="position" name="siteflixcc_options[design][position]">
	<?php
	foreach (
	array(
		'right'  => esc_html( $t( 'Unten rechts', __( 'Bottom right', 'siteflix-cookie-consent' ) ) ),
		'left'   => esc_html( $t( 'Unten links', __( 'Bottom left', 'siteflix-cookie-consent' ) ) ),
		'bottom' => esc_html( $t( 'Unten mittig', __( 'Bottom centre', 'siteflix-cookie-consent' ) ) ),
		'top'    => esc_html( $t( 'Oben mittig', __( 'Top centre', 'siteflix-cookie-consent' ) ) ),
		'center' => esc_html( $t( 'Dialog mittig', __( 'Centred dialog', 'siteflix-cookie-consent' ) ) ),
	)
	as $k => $label
	) {
										echo '<option value="' .
										esc_attr( $k ) .
										'" ' .
										selected( $d['position'], $k, false ) .
										'>' .
										esc_html( $label ) .
										'</option>';
	}
	?>
</select></label><label><?php echo esc_html( $t( 'Schrift', __( 'Font', 'siteflix-cookie-consent' ) ) ); ?><select name="siteflixcc_options[design][font]" data-design="font">
	<?php
	foreach (
	array( 'system-ui', 'Arial', 'Georgia', 'inherit' )
	as $font
											) {
											echo '<option ' .
												selected( $font, $d['font'], false ) .
												'>' .
												esc_html( $font ) .
												'</option>';
	}
	?>
</select></label>
	<?php
	foreach ( array(
		'size'    => array( 14, 22, esc_html( $t( 'Schriftgrösse', __( 'Font size', 'siteflix-cookie-consent' ) ) ) ),
		'padding' => array( 12, 40, esc_html( $t( 'Innenabstand', __( 'Padding', 'siteflix-cookie-consent' ) ) ) ),
		'button'  => array( 0, 30, esc_html( $t( 'Schaltflächenradius', __( 'Button radius', 'siteflix-cookie-consent' ) ) ) ),
		'border'  => array( 0, 5, esc_html( $t( 'Rahmen', __( 'Border', 'siteflix-cookie-consent' ) ) ) ),
		'width'   => array( 320, 1000, esc_html( $t( 'Breite (px)', __( 'Width (px)', 'siteflix-cookie-consent' ) ) ) ),
		'radius'  => array( 0, 40, esc_html( $t( 'Rundung (px)', __( 'Radius (px)', 'siteflix-cookie-consent' ) ) ) ),
	) as $k => $v ) {
		?>
	<label><?php echo esc_html( $v[2] ); ?> <input type="number" min="<?php echo esc_attr( $v[0] ); ?>" max="<?php echo esc_attr( $v[1] ); ?>" data-design="<?php echo esc_attr( $k ); ?>" name="siteflixcc_options[design][<?php echo esc_attr( $k ); ?>]" value="<?php echo (int) $d[ $k ]; ?>"></label><?php } ?><label><input type="checkbox" data-design="shadow" name="siteflixcc_options[design][shadow]" value="1" <?php checked( $d['shadow'], 1 ); ?>> <?php echo esc_html( $t( 'Schatten', __( 'Shadow', 'siteflix-cookie-consent' ) ) ); ?></label><input type="hidden" data-design="logo" name="siteflixcc_options[design][logo]" value="<?php echo (int) $d['logo']; ?>"><button type="button" class="button" id="siteflixcc-logo-pick"><?php echo esc_html( $t( 'Logo auswählen', __( 'Choose logo', 'siteflix-cookie-consent' ) ) ); ?></button> <button type="button" class="button" id="siteflixcc-logo-clear"><?php echo esc_html( $t( 'Entfernen', __( 'Remove', 'siteflix-cookie-consent' ) ) ); ?></button></fieldset>
	<?php
	foreach (
	array(
		'de' => 'Deutsch',
		'en' => 'English',
	)
	as $lang => $label
											) {
		?>
	<fieldset><legend><?php echo esc_html( $label ); ?></legend>
		<?php
		foreach (
		array(
			'title'    => esc_html( $t( 'Titel', __( 'Title', 'siteflix-cookie-consent' ) ) ),
			'body'     => esc_html( $t( 'Beschreibung', __( 'Description', 'siteflix-cookie-consent' ) ) ),
			'accept'   => esc_html( $t( 'Zustimmen', __( 'Accept', 'siteflix-cookie-consent' ) ) ),
			'reject'   => esc_html( $t( 'Ablehnen', __( 'Reject', 'siteflix-cookie-consent' ) ) ),
			'save'     => esc_html( $t( 'Auswahl speichern', __( 'Save selection', 'siteflix-cookie-consent' ) ) ),
			'settings' => esc_html( $t( 'Widerruf / Einstellungen', __( 'Withdrawal / settings', 'siteflix-cookie-consent' ) ) ),
		)
		as $k => $label
											) {
			$key =
			$lang .
			'_' .
			$k;
			?>
		<label><?php echo esc_html( $label ); ?><input type="text" data-design="<?php echo esc_attr( $key ); ?>" name="siteflixcc_options[design][<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $d[ $key ] ); ?>"></label>
			<?php
		}
		?>
</fieldset><?php } ?></div><h2><?php echo esc_html( $t( 'Live-Vorschau', __( 'Live preview', 'siteflix-cookie-consent' ) ) ); ?></h2><select id="siteflixcc-preview-lang" aria-label="<?php echo esc_html( $t( 'Sprache', __( 'Language', 'siteflix-cookie-consent' ) ) ); ?>"><option value="de">Deutsch</option><option value="en">English</option></select> <select id="siteflixcc-preview-device" aria-label="<?php echo esc_html( $t( 'Gerät', __( 'Device', 'siteflix-cookie-consent' ) ) ); ?>"><option value="desktop">Desktop</option><option value="tablet">Tablet</option><option value="mobile">Mobile</option></select><div id="siteflixcc-stage"><div id="siteflixcc-demo"><img id="siteflixcc-demo-logo" src="<?php echo esc_url( $d['logoUrl'] ); ?>" style="max-width:100px" <?php echo $d['logoUrl'] ? '' : 'hidden'; ?>><h3 data-preview="title"></h3><p data-preview="body"></p><p id="siteflixcc-demo-cats"></p><div style="display:flex;flex-wrap:wrap;gap:8px"><button type="button" data-preview="reject"></button><button type="button" data-preview="save"></button><button type="button" data-preview="accept"></button></div><p data-preview="settings"></p></div></div><button type="button" class="button" id="siteflixcc-design-reset"><?php echo esc_html( $t( 'Design zurücksetzen', __( 'Reset design', 'siteflix-cookie-consent' ) ) ); ?></button><?php submit_button(); ?></form>
	<?php
}
