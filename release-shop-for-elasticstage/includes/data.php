<?php
/** Datenmodell: Post-Type, Einstellungen, Validierung. */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'esshop_register_types' );

function esshop_register_types() {
	register_post_type(
		ESSHOP_CPT,
		array(
			'labels'       => array(
				'name'               => 'Releases',
				'singular_name'      => 'Release',
				'menu_name'          => 'elasticStage Shop',
				'all_items'          => 'Alle Releases',
				'add_new'            => 'Neues Release',
				'add_new_item'       => 'Neues Release anlegen',
				'edit_item'          => 'Release bearbeiten',
				'view_item'          => 'Release ansehen',
				'search_items'       => 'Releases suchen',
				'not_found'          => 'Noch keine Releases angelegt.',
				'featured_image'     => 'Cover',
				'set_featured_image' => 'Cover festlegen',
			),
			'public'       => true,
			'show_in_rest' => true,
			'menu_icon'    => 'dashicons-album',
			'supports'     => array( 'title', 'editor', 'thumbnail', 'excerpt' ),
			'rewrite'      => array( 'slug' => 'release' ),
		)
	);
}

function esshop_formats() {
	return array(
		'vinyl' => 'Vinyl',
		'cd'    => 'CD',
	);
}

function esshop_settings() {
	return wp_parse_args(
		get_option( 'esshop_settings', array() ),
		array(
			'profile'  => '',
			'currency' => 'EUR',
			'accent'   => '#111111',
			'button'   => '{format} kaufen',
			'note'     => 'Verkauf, Herstellung und Versand erfolgen über elasticStage.',
		)
	);
}

function esshop_currencies() {
	return array(
		'EUR' => '€',
		'GBP' => '£',
		'USD' => '$',
		'CHF' => 'CHF',
	);
}

/** Nur https-Links zu elasticstage.com (und Subdomains) sind erlaubt. */
function esshop_clean_url( $url ) {
	$url  = esc_url_raw( trim( (string) $url ), array( 'https' ) );
	$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	return preg_match( '/(^|\.)elasticstage\.com$/', $host ) ? $url : '';
}

/** "24,99" / "24.99" -> "24.99"; leer bei Unsinn. */
function esshop_clean_price( $price ) {
	$price = str_replace( ',', '.', trim( (string) $price ) );
	return preg_match( '/^\d{1,5}(\.\d{1,2})?$/', $price ) ? number_format( (float) $price, 2, '.', '' ) : '';
}

/** "3:45" -> 225; 0 bei ungültiger Eingabe. */
function esshop_seconds( $time ) {
	return preg_match( '/^(\d{1,3}):([0-5]\d)$/', trim( (string) $time ), $m ) ? 60 * (int) $m[1] + (int) $m[2] : 0;
}

function esshop_time( $seconds ) {
	return sprintf( '%d:%02d', intdiv( $seconds, 60 ), $seconds % 60 );
}

function esshop_clean_data( $in ) {
	$out = array(
		'artist'  => sanitize_text_field( $in['artist'] ?? '' ),
		'date'    => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $in['date'] ?? '' ) ? $in['date'] : '',
		'audio'   => esc_url_raw( $in['audio'] ?? '', array( 'http', 'https' ) ),
		'formats' => array(),
		'tracks'  => array(),
	);
	foreach ( esshop_formats() as $key => $label ) {
		$f                      = (array) ( $in['formats'][ $key ] ?? array() );
		$out['formats'][ $key ] = array(
			'on'    => ! empty( $f['on'] ),
			'price' => esshop_clean_price( $f['price'] ?? '' ),
			'url'   => esshop_clean_url( $f['url'] ?? '' ),
		);
	}
	foreach ( (array) ( $in['tracks'] ?? array() ) as $t ) {
		$title = sanitize_text_field( $t['title'] ?? '' );
		if ( '' !== $title ) {
			$sec             = esshop_seconds( $t['time'] ?? '' );
			$out['tracks'][] = array(
				'side'  => 'B' === ( $t['side'] ?? '' ) ? 'B' : 'A',
				'title' => $title,
				'time'  => $sec ? esshop_time( $sec ) : '',
			);
		}
	}
	return $out;
}

function esshop_data( $id ) {
	$data = get_post_meta( $id, '_esshop', true );
	return is_array( $data ) ? $data : esshop_clean_data( array() );
}

/** Veröffentlichtes, nicht passwortgeschütztes Release oder null. */
function esshop_public_release( $id ) {
	$post = $id ? get_post( $id ) : null;
	return $post && ESSHOP_CPT === $post->post_type && 'publish' === $post->post_status && '' === $post->post_password ? $post : null;
}
