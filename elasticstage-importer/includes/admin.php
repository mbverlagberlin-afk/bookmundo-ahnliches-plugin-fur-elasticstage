<?php
/** Backend-Seite: eigener Menüpunkt „elasticStage“. */

defined( 'ABSPATH' ) || exit;

function esi_admin_url() {
	return admin_url( 'admin.php?page=esi' );
}

add_action(
	'admin_menu',
	function () {
		add_menu_page( 'elasticStage Importer', 'elasticStage', 'manage_woocommerce', 'esi', 'esi_page', 'dashicons-album', '55.7' );
	}
);

// Link „Öffnen“ in der Plugin-Liste.
add_filter(
	'plugin_action_links_' . plugin_basename( dirname( __DIR__ ) . '/elasticstage-importer.php' ),
	function ( $links ) {
		return array_merge( array( '<a href="' . esc_url( esi_admin_url() ) . '">Öffnen</a>' ), $links );
	}
);

function esi_price_fields() {
	return array(
		'cd_album'     => 'CD-Album',
		'cd_single'    => 'CD-Single/EP',
		'vinyl_album'  => 'Vinyl-Album',
		'vinyl_single' => 'Vinyl-Single/EP',
	);
}

/** Gemeinsame Prüfung aller Formulare. */
function esi_check( $action ) {
	if ( ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'publish_products' ) ) {
		wp_die( 'Keine Berechtigung.', '', array( 'response' => 403 ) );
	}
	check_admin_referer( $action );
}

function esi_done( $lines ) {
	set_transient( 'esi_msg_' . get_current_user_id(), $lines, 300 );
	wp_safe_redirect( esi_admin_url() );
	exit;
}

add_action(
	'admin_post_esi_settings',
	function () {
		esi_check( 'esi_settings' );
		$bad   = array();
		$pages = array();
		foreach ( preg_split( '~\s+~', sanitize_textarea_field( wp_unslash( $_POST['pages'] ?? '' ) ), -1, PREG_SPLIT_NO_EMPTY ) as $line ) {
			$url = esi_url( preg_match( '~^https?://~i', $line ) ? $line : 'https://' . $line );
			if ( $url ) {
				$pages[] = $url;
			} else {
				$bad[] = 'Kein gültiger elasticStage-Link: ' . $line;
				esi_log( array( 'Kein gültiger Link: ' . $line ) );
			}
		}
		$prices = array();
		foreach ( array_keys( esi_price_fields() ) as $k ) {
			$price = str_replace( ',', '.', sanitize_text_field( wp_unslash( $_POST['prices'][ $k ] ?? '' ) ) );
			if ( preg_match( '~^\d{1,5}(\.\d{1,2})?$~', $price ) ) {
				$prices[ $k ] = $price;
			}
		}
		update_option(
			'esi_settings',
			array(
				'prices' => $prices,
				'pages'  => implode( "\n", array_unique( $pages ) ),
				'auto'   => ! empty( $_POST['auto'] ),
				'status' => 'draft' === ( $_POST['status'] ?? '' ) ? 'draft' : 'publish',
				'label'  => sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) ),
			)
		);
		esi_done( array_merge( array( 'Einstellungen gespeichert.' ), isset( $_POST['pull'] ) ? esi_pull() : array(), $bad ) );
	}
);

add_action(
	'admin_post_esi_import',
	function () {
		esi_check( 'esi_import' );
		$log  = array();
		$urls = array();
		foreach ( (array) wp_unslash( $_POST['r'] ?? array() ) as $in ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- einzeln unten.
			$url = esi_url( $in['url'] ?? '' );
			if ( ! esi_is_release( $url ) || '' === trim( $in['title'] ?? '' ) ) {
				continue;
			}
			$urls[]  = $url;
			$formats = array();
			foreach ( esi_formats() as $key => $label ) {
				if ( ! empty( $in['on'][ $key ] ) ) {
					$price           = str_replace( ',', '.', trim( $in['price'][ $key ] ?? '' ) );
					$formats[ $key ] = array( 'raw' => '', 'price' => preg_match( '~^\d{1,5}(\.\d{1,2})?$~', $price ) ? $price : '', 'currency' => get_woocommerce_currency(), 'kind' => 'single' === ( $in['kind'] ?? '' ) ? 'single' : 'album' );
				}
			}
			$log = array_merge(
				$log,
				esi_save(
					array(
						'url'     => $url,
						'title'   => sanitize_text_field( $in['title'] ),
						'artist'  => sanitize_text_field( $in['artist'] ?? '' ),
						'image'   => esc_url_raw( $in['image'] ?? '', array( 'https' ) ),
						'desc'    => sanitize_textarea_field( $in['desc'] ?? '' ),
						'year'    => sanitize_text_field( $in['year'] ?? '' ),
						'length'  => sanitize_text_field( $in['length'] ?? '' ),
						'tracks'  => array_values( array_filter( array_map( 'trim', explode( "\n", sanitize_textarea_field( $in['tracks'] ?? '' ) ) ), 'strlen' ) ),
						'formats' => $formats,
					)
				)
			);
		}
		// Gefundene Releases merken, damit der tägliche Abgleich sie kennt.
		$s          = esi_settings();
		$s['pages'] = implode( "\n", array_unique( array_filter( array_merge( explode( "\n", $s['pages'] ), $urls ) ) ) );
		update_option( 'esi_settings', $s );
		esi_done( $log ? $log : array( 'Nichts ausgewählt.' ) );
	}
);

function esi_bookmarklet() {
	$js = file_get_contents( dirname( __DIR__ ) . '/assets/bookmarklet.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	return 'javascript:' . rawurlencode( str_replace( '__ADMIN__', esi_admin_url(), $js ) );
}

/** Vorschau der im Browser gelesenen Releases. */
function esi_preview( $raws ) {
	$releases = array_filter( array_map( 'esi_parse', array_filter( array_slice( $raws, 0, 200 ), 'is_array' ) ) );
	if ( ! $releases ) {
		echo '<div class="notice notice-error"><p>Auf der Seite wurden keine Releases erkannt. Öffne eine einzelne Release-Seite und klicke das Lesezeichen dort.</p></div>';
		return;
	}
	$cur = get_woocommerce_currency();
	echo '<h2>' . count( $releases ) . ' Release(s) gefunden</h2><p>Kurz prüfen, dann übernehmen.</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="esi_import">';
	wp_nonce_field( 'esi_import' );
	foreach ( array_values( $releases ) as $i => $r ) {
		$n = 'r[' . $i . ']';
		echo '<div class="card" style="max-width:900px;display:flex;gap:20px">';
		echo $r['image'] ? '<img src="' . esc_url( $r['image'] ) . '" alt="" style="width:160px;height:160px;object-fit:cover">' : '<p>Kein Cover gefunden</p>';
		echo '<div style="flex:1">';
		foreach ( array( 'url', 'image', 'desc', 'year', 'length' ) as $k ) {
			echo '<input type="hidden" name="' . esc_attr( $n . '[' . $k . ']' ) . '" value="' . esc_attr( $r[ $k ] ) . '">';
		}
		echo '<input type="hidden" name="' . esc_attr( $n . '[kind]' ) . '" value="' . esc_attr( current( $r['formats'] )['kind'] ?? 'album' ) . '">';
		foreach ( array( 'title' => 'Titel', 'artist' => 'Künstler' ) as $k => $l ) {
			echo '<p><label>' . esc_html( $l ) . '<br><input type="text" class="regular-text" name="' . esc_attr( $n . '[' . $k . ']' ) . '" value="' . esc_attr( $r[ $k ] ) . '"></label></p>';
		}
		foreach ( esi_formats() as $key => $label ) {
			$f     = $r['formats'][ $key ] ?? null;
			$match = $f && $f['currency'] === $cur;
			echo '<p><label><input type="checkbox" name="' . esc_attr( $n . '[on][' . $key . ']' ) . '" value="1"' . checked( (bool) $f, true, false ) . '> ' . esc_html( $label ) . '</label> <input type="text" size="8" inputmode="decimal" aria-label="' . esc_attr( 'Preis ' . $label ) . '" name="' . esc_attr( $n . '[price][' . $key . ']' ) . '" value="' . esc_attr( $match ? str_replace( '.', ',', $f['price'] ) : '' ) . '"> ' . esc_html( $cur );
			echo $f && $f['raw'] && ! $match ? ' <strong>elasticStage zeigt ' . esc_html( $f['raw'] ) . ' – bitte Preis in ' . esc_html( $cur ) . ' eintragen</strong>' : '';
			echo '</p>';
		}
		echo '<details><summary>Trackliste</summary><textarea class="widefat" rows="8" name="' . esc_attr( $n . '[tracks]' ) . '">' . esc_textarea( implode( "\n", $r['tracks'] ) ) . '</textarea></details></div></div>';
	}
	submit_button( 'In den Shop übernehmen' );
	echo '</form><hr>';
}

function esi_page() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		echo '<div class="wrap"><p>Bitte zuerst WooCommerce aktivieren.</p></div>';
		return;
	}
	$s   = esi_settings();
	$log = get_option( 'esi_log' );
	$key = 'esi_msg_' . get_current_user_id();
	$msg = get_transient( $key );
	echo '<div class="wrap"><h1>elasticStage Importer</h1>';
	if ( $msg ) {
		delete_transient( $key );
		echo '<div class="notice notice-info"><p>' . implode( '<br>', array_map( 'esc_html', $msg ) ) . '</p></div>';
	}
	if ( isset( $_POST['payload'] ) ) {
		esi_check( 'esi_preview' );
		$raws = json_decode( wp_unslash( $_POST['payload'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- esi_parse() bereinigt.
		esi_preview( is_array( $raws ) ? $raws : array() );
	}
	?>
	<form method="post" action="<?php echo esc_url( esi_admin_url() ); ?>" id="esi-preview" hidden>
		<?php wp_nonce_field( 'esi_preview' ); ?>
		<textarea name="payload"></textarea>
	</form>
	<script>
	( function () {
		// Das Lesezeichen übergibt die Daten im #-Teil der Adresse; hier entsteht nur eine Vorschau.
		if ( location.hash.indexOf( '#esi=' ) === 0 ) {
			var f = document.getElementById( 'esi-preview' );
			f.elements.payload.value = decodeURIComponent( location.hash.slice( 5 ) );
			history.replaceState( null, '', location.href.split( '#' )[ 0 ] );
			f.submit();
		}
	} )();
	</script>
	<h2>1. Automatisch, jeden Tag</h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="esi_settings">
		<?php wp_nonce_field( 'esi_settings' ); ?>
		<table class="form-table">
			<tr><th><label for="esi-pages">Deine elasticStage-Seiten</label></th><td><textarea id="esi-pages" name="pages" rows="4" class="large-text code" placeholder="https://elasticstage.com/deine-seite"><?php echo esc_textarea( $s['pages'] ); ?></textarea><p class="description">Nur die Adresse deiner Verkaufsseite, z. B. https://elasticstage.com/oneberlinrecords. Alle CDs und Vinyls darauf werden gefunden, neue kommen täglich von selbst dazu.</p></td></tr>
			<tr><th>Deine Preise in <?php echo esc_html( get_woocommerce_currency() ); ?></th><td>
				<?php foreach ( esi_price_fields() as $k => $l ) : ?>
					<label style="display:inline-block;margin:0 16px 8px 0"><?php echo esc_html( $l ); ?><br><input type="text" size="8" inputmode="decimal" name="prices[<?php echo esc_attr( $k ); ?>]" value="<?php echo esc_attr( str_replace( '.', ',', $s['prices'][ $k ] ?? '' ) ); ?>"></label>
				<?php endforeach; ?>
				<p class="description">Einmal eintragen, was Käufer bei elasticStage zahlen. Wird benutzt, wenn elasticStage nur Dollar meldet. Leer = im Shop steht „Preis bei elasticStage“.</p></td></tr>
			<tr><th>Täglicher Abruf</th><td><label><input type="checkbox" name="auto" value="1" <?php checked( $s['auto'] ); ?>> eingeschaltet</label></td></tr>
			<tr><th><label for="esi-status">Neue Produkte</label></th><td><select id="esi-status" name="status"><option value="publish">sofort veröffentlichen</option><option value="draft" <?php selected( $s['status'], 'draft' ); ?>>als Entwurf anlegen</option></select></td></tr>
			<tr><th><label for="esi-label">Musiklabel</label></th><td><input id="esi-label" type="text" class="regular-text" name="label" value="<?php echo esc_attr( $s['label'] ); ?>"></td></tr>
		</table>
		<p><button class="button button-primary" name="pull" value="1">Speichern und jetzt importieren</button> <button class="button">Nur speichern</button></p>
	</form>
	<?php if ( $log ) : ?>
		<p><strong>Letzter Abruf (<?php echo esc_html( wp_date( 'd.m.Y H:i', $log['time'] ) ); ?>):</strong><br><?php echo implode( '<br>', array_map( 'esc_html', $log['lines'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
	<?php endif; ?>
	<h2>2. Per Klick aus deinem Browser</h2>
	<p>Für den Fall, dass elasticStage den automatischen Abruf sperrt:</p>
	<ol>
		<li>Diesen Knopf in die Lesezeichenleiste ziehen: <a class="button" href="<?php echo esc_attr( esi_bookmarklet() ); ?>" onclick="return false">→ In meinen Shop</a></li>
		<li>Deine Künstlerseite auf elasticstage.com öffnen und das Lesezeichen anklicken.</li>
		<li>Hier die Vorschau prüfen und „In den Shop übernehmen“ klicken.</li>
	</ol>
	</div>
	<?php
}
