<?php
/** HTML-Ausgabe von Shop, Release-Karte und Kaufbuttons. */

defined( 'ABSPATH' ) || exit;

function esshop_price_html( $price ) {
	if ( '' === $price ) {
		return '';
	}
	$cur = esshop_settings()['currency'];
	return number_format_i18n( (float) $price, 2 ) . ' ' . ( esshop_currencies()[ $cur ] ?? $cur );
}

/** Inline-Variablen für Akzentfarbe samt lesbarer Schriftfarbe. */
function esshop_style_attr() {
	$hex = sanitize_hex_color( esshop_settings()['accent'] );
	$hex = $hex ? ltrim( $hex, '#' ) : '111111';
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	list( $r, $g, $b ) = array_map( 'hexdec', str_split( $hex, 2 ) );
	$text              = ( $r * 299 + $g * 587 + $b * 114 ) / 1000 > 140 ? '#000' : '#fff';
	return ' style="--esshop-accent:#' . $hex . ';--esshop-on-accent:' . $text . '"';
}

function esshop_buttons( $id, $only = '' ) {
	$data = esshop_data( $id );
	$html = '';
	foreach ( esshop_formats() as $key => $label ) {
		$f = $data['formats'][ $key ];
		if ( ! $f['on'] || ( $only && $only !== $key ) ) {
			continue;
		}
		$price = esshop_price_html( $f['price'] );
		$price = $price ? ' <span class="esshop-price">' . esc_html( $price ) . '</span>' : '';
		if ( $f['url'] ) {
			$text  = str_replace( '{format}', $label, esshop_settings()['button'] );
			$html .= sprintf(
				'<a class="esshop-btn" href="%s" target="_blank" rel="noopener" data-esshop="%d" data-format="%s" aria-label="%s"><span>%s</span>%s</a>',
				esc_url( $f['url'] ),
				$id,
				esc_attr( $key ),
				esc_attr( $text . ': ' . get_the_title( $id ) . ' ' . wp_strip_all_tags( $price ) . ' (öffnet elasticStage in neuem Tab)' ),
				esc_html( $text ),
				$price
			);
		} else {
			$html .= '<span class="esshop-btn esshop-soon"><span>' . esc_html( $label ) . ': bald erhältlich</span>' . $price . '</span>';
		}
	}
	return $html ? '<div class="esshop-buttons">' . $html . '</div>' : '';
}

function esshop_tracklist( $tracks ) {
	$html = '';
	foreach ( array( 'A', 'B' ) as $side ) {
		$rows = '';
		$sum  = 0;
		foreach ( $tracks as $t ) {
			if ( $t['side'] === $side ) {
				$sum  += esshop_seconds( $t['time'] );
				$rows .= '<li><span>' . esc_html( $t['title'] ) . '</span><time>' . esc_html( $t['time'] ) . '</time></li>';
			}
		}
		if ( $rows ) {
			$html .= '<div><h4>Seite ' . $side . ( $sum ? ' <small>' . esshop_time( $sum ) . '</small>' : '' ) . '</h4><ol>' . $rows . '</ol></div>';
		}
	}
	return $html ? '<div class="esshop-tracks">' . $html . '</div>' : '';
}

/**
 * Release-Karte. $mode: "card" (Raster), "full" (Einzelansicht mit Trackliste), "page" (wie full, ohne Titel).
 */
function esshop_release( $id, $mode = 'full' ) {
	$data  = esshop_data( $id );
	$title = get_the_title( $id );
	$cover = get_the_post_thumbnail( $id, 'large', array( 'alt' => 'Cover: ' . wp_strip_all_tags( $title ) ) );
	$cover = $cover ? $cover : '<span class="esshop-nocover" aria-hidden="true"></span>';
	$html  = '<article class="esshop-release esshop-' . esc_attr( $mode ) . '">';
	$html .= '<div class="esshop-cover">' . $cover . '</div><div class="esshop-info">';
	if ( 'page' !== $mode ) {
		$html .= '<h3><a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( wp_strip_all_tags( $title ) ) . '</a></h3>';
	}
	if ( $data['artist'] ) {
		$html .= '<p class="esshop-artist">' . esc_html( $data['artist'] ) . '</p>';
	}
	if ( $data['date'] ) {
		$future = $data['date'] > current_time( 'Y-m-d' );
		$html  .= '<p class="esshop-date">' . ( $future ? 'Erscheint am ' : 'Erschienen am ' ) . esc_html( mysql2date( get_option( 'date_format' ), $data['date'] ) ) . '</p>';
	}
	if ( $data['audio'] ) {
		$html .= '<audio controls preload="none" src="' . esc_url( $data['audio'] ) . '" aria-label="' . esc_attr( 'Hörprobe: ' . $title ) . '"></audio>';
	}
	$html .= esshop_buttons( $id );
	if ( 'card' !== $mode ) {
		$html .= esshop_tracklist( $data['tracks'] );
	}
	return $html . '</div></article>';
}

function esshop_wrap( $html, $note = true ) {
	wp_enqueue_style( 'esshop' );
	wp_enqueue_script( 'esshop' );
	$text = esshop_settings()['note'];
	if ( $note && $text ) {
		$html .= '<p class="esshop-note">' . esc_html( $text ) . '</p>';
	}
	return '<div class="esshop"' . esshop_style_attr() . '>' . $html . '</div>';
}

function esshop_shop( $limit = 0 ) {
	$ids = get_posts(
		array(
			'post_type'    => ESSHOP_CPT,
			'post_status'  => 'publish',
			'has_password' => false,
			'numberposts'  => -1,
			'fields'       => 'ids',
		)
	);
	if ( ! $ids ) {
		return esshop_wrap( '<p>Noch keine Releases vorhanden.</p>', false );
	}
	// Neueste Veröffentlichung zuerst; ohne Datum zählt das Beitragsdatum.
	$sort = array();
	foreach ( $ids as $id ) {
		$date        = esshop_data( $id )['date'];
		$sort[ $id ] = $date ? $date : get_the_date( 'Y-m-d', $id );
	}
	arsort( $sort );
	$ids  = array_keys( $sort );
	$ids  = $limit > 0 ? array_slice( $ids, 0, $limit ) : $ids;
	$html = '<div class="esshop-grid">';
	foreach ( $ids as $id ) {
		$html .= esshop_release( $id, 'card' );
	}
	$html   .= '</div>';
	$profile = esshop_settings()['profile'];
	if ( $profile ) {
		$html .= '<p class="esshop-profile"><a href="' . esc_url( $profile ) . '" target="_blank" rel="noopener">Alle Releases auf elasticStage</a></p>';
	}
	return esshop_wrap( $html );
}

/** Gemeinsamer Einstieg für Block und Shortcodes. */
function esshop_view( $view, $id = 0, $format = '', $limit = 0 ) {
	if ( 'shop' === $view ) {
		return esshop_shop( (int) $limit );
	}
	if ( ! esshop_public_release( $id ) ) {
		return current_user_can( 'edit_posts' ) ? '<p><em>elasticStage Shop: Bitte ein veröffentlichtes Release auswählen.</em></p>' : '';
	}
	return 'button' === $view
		? esshop_wrap( esshop_buttons( $id, array_key_exists( $format, esshop_formats() ) ? $format : '' ), false )
		: esshop_wrap( esshop_release( $id ) );
}
