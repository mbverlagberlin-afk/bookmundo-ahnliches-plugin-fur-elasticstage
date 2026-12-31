<?php
/**
 * OneBerlinMedien › Musik: CDs und Vinyl statt der Lieder aus dem Stream.
 * Greift nur in die Ausgabe von [holdirmedien] ein; das Plugin HolDirMedien und der Stream bleiben unverändert.
 * Solange noch nichts importiert ist, bleibt die bisherige Anzeige stehen.
 */

defined( 'ABSPATH' ) || exit;

/** Veröffentlichte CDs und Vinyls, neueste zuerst. */
function esi_products( $limit = 200 ) {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return array();
	}
	$ids = get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'numberposts' => $limit, 'fields' => 'ids', 'meta_key' => '_esi_key' ) );
	return array_filter( array_map( 'wc_get_product', $ids ), function ( $p ) {
		return $p instanceof WC_Product_External;
	} );
}

function esi_card( $p ) {
	return '<a href="' . esc_url( $p->get_permalink() ) . '">'
		. $p->get_image( 'medium_large', array( 'alt' => '', 'loading' => 'lazy' ) )
		. '<h3>' . esc_html( $p->get_name() ) . '</h3><p>' . esc_html( $p->get_attribute( 'Künstler' ) ) . '</p></a>';
}

function esi_music_page( $products, $old ) {
	$html = '<style>.esi-gitter{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(210px,100%),1fr));gap:36px 24px;padding:44px 0}'
		. '.esi-gitter article>a:first-child{display:block;text-decoration:none;color:inherit}'
		. '.esi-gitter img{display:block;width:100%;height:auto;aspect-ratio:1;object-fit:cover;border-radius:8px;box-shadow:0 6px 20px rgba(17,78,92,.18)}'
		. '.esi-gitter h3{color:#114e5c;margin:14px 0 4px;font-size:18px;line-height:1.35}.esi-gitter p{margin:0 0 6px}.esi-gitter .bl-btn{display:inline-block;margin-top:8px;text-decoration:none}</style>'
		. '<div class="hdm"><div class="bl ue"><div class="bl-kopf"><div class="hdm-w"><div><h1>Musik</h1><p style="color:#fff;margin:8px 0 0;max-width:none">CDs und Vinyl von OneBerlin Records. Gekauft und bezahlt wird bei elasticStage.</p></div></div></div><div class="hdm-w"><div class="esi-gitter">';
	foreach ( $products as $p ) {
		$html .= '<article>' . esi_card( $p ) . '<p>' . wp_kses_post( $p->get_price_html() ) . '</p>'
			. '<a class="bl-btn" href="' . esc_url( $p->get_product_url() ) . '" target="_blank" rel="noopener" aria-label="' . esc_attr( $p->get_name() . ' bei elasticStage kaufen' ) . '">' . esc_html( $p->get_button_text() ) . '</a></article>';
	}
	// „Demo einreichen“ und die Impressumszeile der bisherigen Seite bleiben stehen.
	$demos = preg_match( '~<div class="bl-autor" id="demos">.*?</div></div>(?=<div class="mu-p"|</div>)~s', $old, $m ) ? $m[0] : '';
	$ende  = preg_match( '~<p class="hdm-w hdm-klein hdm-ende">.*?</p>~s', $old, $m ) ? $m[0] : '';
	return $html . '</div></div>' . $demos . '</div>' . $ende . '</div>';
}

add_filter(
	'do_shortcode_tag',
	function ( $output, $tag, $attr ) {
		if ( 'holdirmedien' !== $tag ) {
			return $output;
		}
		$area = is_array( $attr ) ? (string) ( $attr['bereich'] ?? '' ) : '';
		if ( 'musik' !== $area && '' !== $area ) {
			return $output;
		}
		$products = esi_products( 'musik' === $area ? 200 : 5 );
		if ( ! $products ) {
			return $output;
		}
		if ( 'musik' === $area ) {
			return esi_music_page( $products, $output );
		}
		// Übersicht: nur die Kacheln im Abschnitt Musik austauschen.
		$cards = implode( '', array_map( 'esi_card', $products ) );
		$new   = preg_replace_callback(
			'~(<h2>Musik</h2><a href="[^"]*">)[^<]*(</a></div><div class="ue-musik">).*?(</div></section>)~s',
			function ( $m ) use ( $cards ) {
				return $m[1] . 'Alle CDs und Vinyl' . $m[2] . $cards . $m[3];
			},
			$output,
			1
		);
		return null === $new ? $output : $new;
	},
	20,
	3
);
