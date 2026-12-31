<?php
/** Legt WooCommerce-Produkte (Typ „extern“) an und aktualisiert sie. */

defined( 'ABSPATH' ) || exit;

function esi_formats() {
	return array(
		'vinyl' => 'Vinyl',
		'cd'    => 'CD',
	);
}

function esi_category( $name, $parent = 0 ) {
	$term = term_exists( $name, 'product_cat', $parent );
	$term = $term ? $term : wp_insert_term( $name, 'product_cat', array( 'parent' => $parent ) );
	return is_wp_error( $term ) ? 0 : (int) $term['term_id'];
}

/** Cover in die Mediathek laden; dasselbe Bild wird für Vinyl und CD nur einmal gespeichert. */
function esi_cover( $url, $title ) {
	if ( ! $url ) {
		return 0;
	}
	$known = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_esi_src', 'meta_value' => $url ) );
	if ( $known ) {
		return $known[0];
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$tmp = download_url( $url, 30 );
	if ( is_wp_error( $tmp ) ) {
		return 0;
	}
	$ext = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp' )[ wp_get_image_mime( $tmp ) ] ?? '';
	$id  = $ext ? media_handle_sideload( array( 'name' => sanitize_title( $title ) . '-cover.' . $ext, 'tmp_name' => $tmp ), 0, $title ) : 0;
	if ( ! $id || is_wp_error( $id ) ) {
		wp_delete_file( $tmp );
		return 0;
	}
	update_post_meta( $id, '_esi_src', $url );
	update_post_meta( $id, '_wp_attachment_image_alt', 'Cover: ' . $title );
	return $id;
}

function esi_description( $r ) {
	$html = $r['desc'] ? wpautop( esc_html( $r['desc'] ) ) : '';
	$open = false;
	foreach ( $r['tracks'] as $t ) {
		if ( preg_match( '~^Seite [AB]:$~', $t ) ) {
			$html .= ( $open ? '</ol>' : '' ) . '<h3>' . esc_html( rtrim( $t, ':' ) ) . '</h3><ol>';
			$open  = true;
		} else {
			$html .= ( $open ? '' : '<h3>Trackliste</h3><ol>' ) . '<li>' . esc_html( $t ) . '</li>';
			$open  = true;
		}
	}
	return $html . ( $open ? '</ol>' : '' );
}

/**
 * Release speichern: ein Produkt je Format.
 * Bestehende Produkte bekommen nur neuen Preis, Link und ein fehlendes Cover; deine Texte bleiben erhalten.
 */
function esi_save( $r ) {
	$log = array();
	foreach ( esi_formats() as $key => $label ) {
		if ( ! isset( $r['formats'][ $key ] ) ) {
			continue;
		}
		$f     = $r['formats'][ $key ];
		$name  = $r['title'] . ' (' . $label . ')';
		$price = '' !== $f['price'] && get_woocommerce_currency() === $f['currency'] ? $f['price'] : '';
		$own   = esi_settings()['prices'][ $key . '_' . ( $f['kind'] ?? 'album' ) ] ?? '';
		$ids   = get_posts( array( 'post_type' => 'product', 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ), 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_esi_key', 'meta_value' => $r['url'] . '|' . $key ) );
		if ( $ids && 'trash' === get_post_status( $ids[0] ) ) {
			$log[] = $name . ': übersprungen (liegt im Papierkorb)';
			continue;
		}
		$product = $ids ? wc_get_product( $ids[0] ) : new WC_Product_External();
		if ( ! $product instanceof WC_Product_External ) {
			$log[] = $name . ': übersprungen (Produkttyp wurde geändert)';
			continue;
		}
		$product->set_product_url( $r['url'] );
		if ( '' !== $price ) {
			$product->set_regular_price( $price );
		} elseif ( '' !== $own && in_array( (string) $product->get_regular_price(), array( '', (string) $product->get_meta( '_esi_own' ) ), true ) ) {
			$product->update_meta_data( '_esi_own', $own );
			$product->set_regular_price( $own ); // Eigener Europreis, solange elasticStage nur Fremdwährung liefert.
		}
		if ( ! $product->get_image_id() ) {
			$product->set_image_id( esi_cover( $r['image'], $r['title'] ) );
		}
		if ( ! $ids ) {
			$product->set_name( $name );
			$product->set_button_text( 'Bei elasticStage kaufen' );
			$product->set_description( esi_description( $r ) );
			$product->set_short_description( esc_html( implode( ' · ', array_filter( array( $r['artist'], $label, $r['year'] ) ) ) ) );
			$product->set_category_ids( array_filter( array( esi_category( $label, esi_category( 'Musik' ) ) ) ) );
			$attributes = array();
			$titles     = count( preg_grep( '~^Seite [AB]:$~', $r['tracks'], PREG_GREP_INVERT ) );
			foreach ( array( 'Künstler' => $r['artist'], 'Label' => esi_settings()['label'], 'Format' => $label, 'Titel' => $titles ? (string) $titles : '', 'Spielzeit' => $r['length'], 'Jahr' => $r['year'] ) as $n => $v ) {
				if ( '' !== $v ) {
					$a = new WC_Product_Attribute();
					$a->set_name( $n );
					$a->set_options( array( $v ) );
					$a->set_visible( true );
					$attributes[] = $a;
				}
			}
			$product->set_attributes( $attributes );
			$product->update_meta_data( '_esi_key', $r['url'] . '|' . $key );
			$product->set_status( esi_settings()['status'] );
		}
		$id = $product->save();
		if ( ! $ids ) {
			wp_set_object_terms( $id, $label, 'product_tag' );
		}
		$line = $name . ': ' . ( $ids ? 'aktualisiert' : ( 'publish' === $product->get_status() ? 'neu angelegt' : 'als Entwurf angelegt' ) );
		if ( '' === (string) $product->get_regular_price() ) {
			$line .= ' – ohne Preis' . ( $f['raw'] ? ', elasticStage meldet ' . $f['raw'] : '' ) . '. Europreis unten eintragen.';
		}
		$log[] = $line;
	}
	return $log;
}

// Importierte Produkte ohne Europreis: Hinweis statt leerer Stelle.
add_filter(
	'woocommerce_empty_price_html',
	function ( $html, $product ) {
		return $product->get_meta( '_esi_key' ) ? '<span class="esi-price">Preis bei elasticStage</span>' : $html;
	},
	10,
	2
);

/** [elasticstage_releases]: alle importierten CDs und Vinyls, neueste zuerst. */
add_shortcode(
	'elasticstage_releases',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return '';
		}
		$ids = get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'numberposts' => 200, 'fields' => 'ids', 'meta_key' => '_esi_key' ) );
		return $ids
			? do_shortcode( '[products ids="' . implode( ',', $ids ) . '" limit="24" columns="4" orderby="date" order="DESC" paginate="true"]' )
			: '<p>Hier erscheinen in Kürze unsere CDs und Schallplatten.</p>';
	}
);
