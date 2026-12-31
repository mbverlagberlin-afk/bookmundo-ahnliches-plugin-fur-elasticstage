<?php
/** Backend: Release-Formular, Einstellungen, Statistik-Spalten. */

defined( 'ABSPATH' ) || exit;

add_action(
	'add_meta_boxes_' . ESSHOP_CPT,
	function () {
		add_meta_box( 'esshop-data', 'elasticStage-Release', 'esshop_box_data', ESSHOP_CPT, 'normal', 'high' );
		add_meta_box( 'esshop-embed', 'Einbinden', 'esshop_box_embed', ESSHOP_CPT, 'normal' );
	}
);

function esshop_track_row( $i, $t ) {
	?>
	<tr>
		<td><select name="esshop[tracks][<?php echo esc_attr( $i ); ?>][side]" aria-label="Seite"><option<?php selected( $t['side'], 'A' ); ?>>A</option><option<?php selected( $t['side'], 'B' ); ?>>B</option></select></td>
		<td><input type="text" class="widefat" name="esshop[tracks][<?php echo esc_attr( $i ); ?>][title]" value="<?php echo esc_attr( $t['title'] ); ?>" aria-label="Titel"></td>
		<td><input type="text" size="6" name="esshop[tracks][<?php echo esc_attr( $i ); ?>][time]" value="<?php echo esc_attr( $t['time'] ); ?>" placeholder="3:45" pattern="\d{1,3}:[0-5]\d" aria-label="Länge"></td>
		<td><button type="button" class="button-link-delete esshop-del">Entfernen</button></td>
	</tr>
	<?php
}

function esshop_box_data( $post ) {
	$d = esshop_data( $post->ID );
	wp_nonce_field( 'esshop_save', 'esshop_nonce' );
	?>
	<p><label><strong>Künstler / Band</strong><br><input type="text" class="widefat" name="esshop[artist]" value="<?php echo esc_attr( $d['artist'] ); ?>"></label></p>
	<p><label><strong>Veröffentlichungsdatum</strong><br><input type="date" name="esshop[date]" value="<?php echo esc_attr( $d['date'] ); ?>"></label></p>
	<table class="widefat striped">
		<thead><tr><th>Format</th><th>Preis (<?php echo esc_html( esshop_settings()['currency'] ); ?>)</th><th>Link zur Produktseite auf elasticStage</th></tr></thead>
		<tbody>
		<?php foreach ( esshop_formats() as $key => $label ) : ?>
			<?php $f = $d['formats'][ $key ]; ?>
			<tr>
				<td><label><input type="checkbox" name="esshop[formats][<?php echo esc_attr( $key ); ?>][on]" value="1" <?php checked( $f['on'] ); ?>> <?php echo esc_html( $label ); ?></label></td>
				<td><input type="text" size="8" inputmode="decimal" name="esshop[formats][<?php echo esc_attr( $key ); ?>][price]" value="<?php echo esc_attr( str_replace( '.', ',', $f['price'] ) ); ?>" aria-label="Preis <?php echo esc_attr( $label ); ?>"></td>
				<td><input type="url" class="widefat" name="esshop[formats][<?php echo esc_attr( $key ); ?>][url]" value="<?php echo esc_attr( $f['url'] ); ?>" placeholder="https://elasticstage.com/deine-seite/releases/album" aria-label="Link <?php echo esc_attr( $label ); ?>"></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<p class="description">Es werden nur https-Links zu elasticstage.com gespeichert. Vinyl und CD dürfen denselben Link haben. Ohne Link erscheint „bald erhältlich“.</p>
	<p><label for="esshop-audio"><strong>Hörprobe</strong></label><br>
		<input type="url" id="esshop-audio" name="esshop[audio]" value="<?php echo esc_attr( $d['audio'] ); ?>" style="width:70%">
		<button type="button" class="button" id="esshop-audio-pick">Aus Mediathek wählen</button></p>
	<h4>Trackliste</h4>
	<table class="widefat" id="esshop-tracks">
		<thead><tr><th>Seite</th><th>Titel</th><th>Länge</th><th></th></tr></thead>
		<tbody>
		<?php
		$empty = array( 'side' => 'A', 'title' => '', 'time' => '' );
		foreach ( $d['tracks'] ? $d['tracks'] : array( $empty ) as $i => $t ) {
			esshop_track_row( $i, $t );
		}
		?>
		</tbody>
	</table>
	<template id="esshop-track-tpl"><?php esshop_track_row( '__i__', $empty ); ?></template>
	<p><button type="button" class="button" id="esshop-add">Track hinzufügen</button> <span id="esshop-sum" aria-live="polite"></span></p>
	<?php
}

function esshop_iframe( $what, $title, $height ) {
	return sprintf( '<iframe src="%s" title="%s" width="100%%" height="%d" style="border:0" loading="lazy"></iframe>', esc_url( esshop_widget_url( $what ) ), esc_attr( $title ), $height );
}

function esshop_code( $label, $code ) {
	echo '<p><label><strong>' . esc_html( $label ) . '</strong><br><textarea class="widefat code" rows="2" readonly onclick="this.select()">' . esc_textarea( $code ) . '</textarea></label></p>';
}

function esshop_box_embed( $post ) {
	if ( 'publish' !== $post->post_status ) {
		echo '<p>Nach dem Veröffentlichen (und Neuladen dieser Seite) findest du hier Shortcodes und den Widget-Code.</p>';
		return;
	}
	esshop_code( 'Release-Karte auf dieser Website', '[elasticstage_release id="' . $post->ID . '"]' );
	esshop_code( 'Nur Kaufbutton (format: vinyl oder cd; weglassen für beide)', '[elasticstage_button id="' . $post->ID . '" format="vinyl"]' );
	esshop_code( 'Verkaufs-Widget für andere Websites', esshop_iframe( $post->ID, wp_strip_all_tags( get_the_title( $post ) ), 640 ) );
}

add_action(
	'save_post_' . ESSHOP_CPT,
	function ( $id ) {
		if ( ! isset( $_POST['esshop_nonce'], $_POST['esshop'] ) || ! is_array( $_POST['esshop'] )
			|| ! wp_verify_nonce( sanitize_key( $_POST['esshop_nonce'] ), 'esshop_save' )
			|| ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		$in = wp_unslash( $_POST['esshop'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- esshop_clean_data().
		update_post_meta( $id, '_esshop', wp_slash( esshop_clean_data( $in ) ) );
	}
);

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && ESSHOP_CPT === get_current_screen()->post_type ) {
			wp_enqueue_media();
			wp_enqueue_script( 'esshop-admin', ESSHOP_URL . 'assets/admin.js', array(), ESSHOP_VERSION, true );
		}
	}
);

// Listenansicht mit Klickzahlen.
add_filter(
	'manage_' . ESSHOP_CPT . '_posts_columns',
	function ( $cols ) {
		foreach ( esshop_formats() as $key => $label ) {
			$cols[ 'esshop_' . $key ] = 'Klicks ' . $label;
		}
		return $cols;
	}
);
add_action(
	'manage_' . ESSHOP_CPT . '_posts_custom_column',
	function ( $col, $id ) {
		$key = str_replace( 'esshop_', '', $col );
		if ( array_key_exists( $key, esshop_formats() ) ) {
			echo (int) get_post_meta( $id, '_esshop_clicks_' . $key, true );
		}
	},
	10,
	2
);

// Einstellungen.
add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'edit.php?post_type=' . ESSHOP_CPT, 'elasticStage Shop – Einstellungen', 'Einstellungen', 'manage_options', 'esshop', 'esshop_settings_page' );
	}
);
add_action(
	'admin_init',
	function () {
		register_setting(
			'esshop',
			'esshop_settings',
			array(
				'sanitize_callback' => function ( $in ) {
					$in      = (array) $in;
					$profile = esshop_clean_url( $in['profile'] ?? '' );
					if ( ! empty( $in['profile'] ) && ! $profile ) {
						add_settings_error( 'esshop_settings', 'profile', 'Der Profil-Link muss mit https:// beginnen und zu elasticstage.com führen.' );
					}
					$accent = sanitize_hex_color( $in['accent'] ?? '' );
					$button = sanitize_text_field( $in['button'] ?? '' );
					return array(
						'profile'  => $profile,
						'currency' => array_key_exists( $in['currency'] ?? '', esshop_currencies() ) ? $in['currency'] : 'EUR',
						'accent'   => $accent ? $accent : '#111111',
						'button'   => $button ? $button : '{format} kaufen',
						'note'     => sanitize_text_field( $in['note'] ?? '' ),
					);
				},
			)
		);
	}
);

function esshop_settings_page() {
	$s = esshop_settings();
	?>
	<div class="wrap">
		<h1>elasticStage Shop – Einstellungen</h1>
		<?php settings_errors(); ?>
		<form method="post" action="options.php">
			<?php settings_fields( 'esshop' ); ?>
			<table class="form-table">
				<tr><th><label for="es-p">Dein elasticStage-Profil</label></th><td><input id="es-p" type="url" class="regular-text" name="esshop_settings[profile]" value="<?php echo esc_attr( $s['profile'] ); ?>" placeholder="https://elasticstage.com/deine-seite"></td></tr>
				<tr><th><label for="es-c">Währung</label></th><td><select id="es-c" name="esshop_settings[currency]">
				<?php foreach ( array_keys( esshop_currencies() ) as $c ) : ?>
					<option<?php selected( $s['currency'], $c ); ?>><?php echo esc_html( $c ); ?></option>
				<?php endforeach; ?>
				</select></td></tr>
				<tr><th><label for="es-a">Akzentfarbe</label></th><td><input id="es-a" type="color" name="esshop_settings[accent]" value="<?php echo esc_attr( $s['accent'] ); ?>"></td></tr>
				<tr><th><label for="es-b">Button-Text</label></th><td><input id="es-b" type="text" class="regular-text" name="esshop_settings[button]" value="<?php echo esc_attr( $s['button'] ); ?>"><p class="description">{format} wird durch „Vinyl“ oder „CD“ ersetzt.</p></td></tr>
				<tr><th><label for="es-n">Hinweis unter dem Shop</label></th><td><input id="es-n" type="text" class="large-text" name="esshop_settings[note]" value="<?php echo esc_attr( $s['note'] ); ?>"></td></tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<h2>Shop einbinden</h2>
		<p>Im Block-Editor den Block „elasticStage Shop“ einfügen, oder:</p>
		<?php
		esshop_code( 'Kompletter Shop auf dieser Website', '[elasticstage_shop]' );
		esshop_code( 'Shop-Widget für andere Websites', esshop_iframe( 'shop', get_bloginfo( 'name' ), 800 ) );
		?>
	</div>
	<?php
}
