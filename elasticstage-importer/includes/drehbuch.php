<?php
/**
 * Drehbücher (Artikelnummer beginnt mit „DB-“) im Shop: Ohne Anmeldung kein Preis und kein Kauf.
 * Besucher landen auf der Drehbuch-Seite, wo sie sich registrieren können. Angemeldete sehen alles wie bisher.
 */

defined( 'ABSPATH' ) || exit;

function esi_script_locked( $product ) {
	return $product instanceof WC_Product && 0 === strpos( (string) $product->get_sku( 'edit' ), 'DB-' ) && ! is_user_logged_in();
}

add_action(
	'template_redirect',
	function () {
		if ( function_exists( 'is_product' ) && is_product() && esi_script_locked( wc_get_product( get_queried_object_id() ) ) ) {
			nocache_headers();
			wp_safe_redirect( home_url( '/film/drehbuecher/' ) );
			exit;
		}
	},
	1
);

add_filter( 'woocommerce_is_purchasable', function ( $ok, $p ) { return $ok && ! esi_script_locked( $p ); }, 99, 2 );
add_filter( 'woocommerce_get_price_html', function ( $html, $p ) { return esi_script_locked( $p ) ? '' : $html; }, 99, 2 );

// Öffentliche Produktliste des Shops (wc/store).
add_filter(
	'rest_request_after_callbacks',
	function ( $response, $handler, $request ) {
		if ( is_user_logged_in() || is_wp_error( $response ) || ! preg_match( '~^/wc/store(/v1)?/products(/|$)~', $request->get_route() ) ) {
			return $response;
		}
		$response = rest_ensure_response( $response );
		$data     = $response->get_data();
		$script   = function ( $x ) {
			return is_array( $x ) && isset( $x['sku'] ) && 0 === strpos( (string) $x['sku'], 'DB-' );
		};
		if ( $script( $data ) ) {
			return new WP_Error( 'woocommerce_rest_product_invalid_id', 'Ungültige Produkt-ID.', array( 'status' => 404 ) );
		}
		if ( is_array( $data ) && array_filter( $data, $script ) ) {
			$response->set_data( array_values( array_filter( $data, function ( $x ) use ( $script ) { return ! $script( $x ); } ) ) );
		}
		return $response;
	},
	10,
	3
);
