<?php
/**
 * OneBerlinMedien › Bücher: genau die Bücher aus dem Shop.
 * HolDirMedien hängt über den Filter „hdm_weitere_buecher“ Titel an, die nicht im Shop stehen.
 * Hier kommen stattdessen alle veröffentlichten Bücher aus der Shop-Kategorie „Bücher“ dazu; doppelte Titel überspringt HolDirMedien.
 */

defined( 'ABSPATH' ) || exit;

function esi_shop_books() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return array();
	}
	$ids  = get_posts(
		array(
			'post_type'   => 'product',
			'post_status' => 'publish',
			'numberposts' => 500,
			'fields'      => 'ids',
			'tax_query'   => array( array( 'taxonomy' => 'product_cat', 'field' => 'slug', 'terms' => 'buecher', 'include_children' => true ) ),
		)
	);
	$list = array();
	foreach ( array_filter( array_map( 'wc_get_product', $ids ) ) as $p ) {
		if ( ! $p->is_visible() ) {
			continue;
		}
		$genre = '';
		$ebook = false;
		foreach ( (array) get_the_terms( $p->get_id(), 'product_cat' ) as $t ) {
			$ebook = $ebook || preg_match( '~e-?book~i', $t->slug );
			// Genres liegen unter „Gedruckte Bücher“ oder „E-Books“, also zwei Ebenen unter „Bücher“.
			if ( count( get_ancestors( $t->term_id, 'product_cat', 'taxonomy' ) ) >= 2 ) {
				$genre = html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' );
			}
		}
		$binding = (string) $p->get_attribute( 'Einband' );
		$list[]  = array(
			'titel'  => trim( html_entity_decode( wp_strip_all_tags( get_post_field( 'post_title', $p->get_id(), 'raw' ) ), ENT_QUOTES, 'UTF-8' ) ),
			'autor'  => (string) $p->get_attribute( 'Autor' ),
			'art'    => $ebook ? 'E-Book' : ( '' === $binding || 'Softcover' === $binding ? 'Taschenbuch' : $binding ),
			'typ'    => $ebook ? 'ebook' : 'buch',
			'genre'  => $genre,
			'bild'   => (string) wp_get_attachment_image_url( $p->get_image_id(), 'large' ),
			'kaufen' => $p instanceof WC_Product_External ? $p->get_product_url() : $p->get_permalink(),
			'id'     => $p->get_id(),
			'zeit'   => (int) get_post_time( 'U', true, $p->get_id() ),
			'preis'  => (float) $p->get_price(),
			'mehr'   => $p->get_permalink(),
		);
	}
	return $list;
}
add_filter( 'hdm_weitere_buecher', 'esi_shop_books', 20, 0 );

/** Meldungen der App: neue CDs und Vinyl statt der Lieder aus dem Stream. */
add_filter(
	'rest_request_after_callbacks',
	function ( $response, $handler, $request ) {
		if ( '/holdirmedien/v1/neu' !== $request->get_route() || is_wp_error( $response ) ) {
			return $response;
		}
		$products = esi_products( 10 );
		if ( ! $products ) {
			return $response;
		}
		$list = array_filter(
			(array) rest_ensure_response( $response )->get_data(),
			function ( $n ) {
				return ! preg_match( '~^Neue(s Hörbuch| Musik): ~u', $n['titel'] );
			}
		);
		foreach ( $products as $p ) {
			$list[] = array(
				'id'    => $p->get_id(),
				'zeit'  => (int) get_post_time( 'U', true, $p->get_id() ),
				'titel' => 'Neue Musik: ' . html_entity_decode( $p->get_name(), ENT_QUOTES, 'UTF-8' ),
				'text'  => (string) $p->get_attribute( 'Künstler' ),
				'url'   => $p->get_permalink(),
			);
		}
		usort( $list, function ( $a, $b ) { return $b['zeit'] - $a['zeit']; } );
		return rest_ensure_response( array_slice( $list, 0, 10 ) );
	},
	10,
	3
);
