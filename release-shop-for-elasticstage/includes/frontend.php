<?php
/** Shortcodes, Block, Einzelseite, Widget-Einbettung, Klickzähler. */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	function () {
		wp_register_style( 'esshop', ESSHOP_URL . 'assets/shop.css', array(), ESSHOP_VERSION );
		wp_register_script( 'esshop', ESSHOP_URL . 'assets/shop.js', array(), ESSHOP_VERSION, true );
		wp_add_inline_script( 'esshop', 'window.esshopClick=' . wp_json_encode( rest_url( 'esshop/v1/click' ) ) . ';', 'before' );
		wp_register_script( 'esshop-block', ESSHOP_URL . 'assets/block.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-data', 'wp-core-data', 'wp-server-side-render' ), ESSHOP_VERSION, true );

		register_block_type(
			'esshop/shop',
			array(
				'api_version'     => 3,
				'title'           => 'elasticStage Shop',
				'category'        => 'widgets',
				'icon'            => 'album',
				'editor_script'   => 'esshop-block',
				'style'           => 'esshop',
				'attributes'      => array(
					'view'    => array( 'type' => 'string', 'default' => 'shop' ),
					'release' => array( 'type' => 'integer', 'default' => 0 ),
					'format'  => array( 'type' => 'string', 'default' => '' ),
					'limit'   => array( 'type' => 'integer', 'default' => 0 ),
				),
				'supports'        => array( 'align' => array( 'wide', 'full' ), 'html' => false ),
				'render_callback' => function ( $a ) {
					$html = esshop_view( $a['view'], $a['release'], $a['format'], $a['limit'] );
					return $html ? '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>' : '';
				},
			)
		);
	}
);

add_shortcode(
	'elasticstage_shop',
	function ( $a ) {
		$a = shortcode_atts( array( 'anzahl' => 0 ), $a );
		return esshop_view( 'shop', 0, '', (int) $a['anzahl'] );
	}
);
add_shortcode(
	'elasticstage_release',
	function ( $a ) {
		$a = shortcode_atts( array( 'id' => 0 ), $a );
		return esshop_view( 'release', (int) $a['id'] );
	}
);
add_shortcode(
	'elasticstage_button',
	function ( $a ) {
		$a = shortcode_atts( array( 'id' => 0, 'format' => '' ), $a );
		return esshop_view( 'button', (int) $a['id'], $a['format'] );
	}
);

// Einzelseite: Release-Details vor den Beschreibungstext setzen.
add_filter(
	'the_content',
	function ( $content ) {
		if ( is_singular( ESSHOP_CPT ) && in_the_loop() && is_main_query() && get_the_ID() === get_queried_object_id() && ! post_password_required() ) {
			return esshop_wrap( esshop_release( get_the_ID(), 'page' ) ) . $content;
		}
		return $content;
	},
	20
);

// Strukturierte Daten für Suchmaschinen.
add_action(
	'wp_head',
	function () {
		$post = is_singular( ESSHOP_CPT ) ? esshop_public_release( get_queried_object_id() ) : null;
		if ( ! $post ) {
			return;
		}
		$data   = esshop_data( $post->ID );
		$schema = array_filter(
			array(
				'@context'      => 'https://schema.org',
				'@type'         => 'MusicAlbum',
				'name'          => wp_strip_all_tags( get_the_title( $post ) ),
				'url'           => get_permalink( $post ),
				'image'         => get_the_post_thumbnail_url( $post, 'full' ),
				'datePublished' => $data['date'],
				'byArtist'      => $data['artist'] ? array( '@type' => 'MusicGroup', 'name' => $data['artist'] ) : null,
			)
		);
		foreach ( $data['tracks'] as $t ) {
			$schema['track'][] = array( '@type' => 'MusicRecording', 'name' => $t['title'] );
		}
		foreach ( $data['formats'] as $key => $f ) {
			if ( $f['on'] && $f['url'] && $f['price'] ) {
				$schema['albumRelease'][] = array(
					'@type'              => 'MusicRelease',
					'name'               => $schema['name'],
					'musicReleaseFormat' => 'https://schema.org/' . ( 'cd' === $key ? 'CDFormat' : 'VinylFormat' ),
					'offers'             => array(
						'@type'         => 'Offer',
						'price'         => $f['price'],
						'priceCurrency' => esshop_settings()['currency'],
						'url'           => $f['url'],
					),
				);
			}
		}
		echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . "</script>\n";
	}
);

// Verkaufs-Widget für fremde Websites: /?esshop_widget=shop oder /?esshop_widget=<ID>
function esshop_widget_url( $what ) {
	return add_query_arg( 'esshop_widget', $what, home_url( '/' ) );
}

add_action(
	'template_redirect',
	function () {
		if ( ! isset( $_GET['esshop_widget'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$what = sanitize_key( wp_unslash( $_GET['esshop_widget'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'shop' !== $what && ! esshop_public_release( absint( $what ) ) ) {
			wp_die( 'Release nicht gefunden.', '', array( 'response' => 404 ) );
		}
		$html = 'shop' === $what ? esshop_view( 'shop' ) : esshop_view( 'release', absint( $what ) );
		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<base target="_blank">
<title><?php bloginfo( 'name' ); ?></title>
		<?php wp_print_styles( array( 'esshop' ) ); ?>
</head>
<body class="esshop-widget">
		<?php
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- in render.php escaped.
		wp_print_scripts( array( 'esshop' ) );
		?>
</body>
</html>
		<?php
		exit;
	},
	1
);

// Klickzähler: zählt nur Summen, speichert keine personenbezogenen Daten.
add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'esshop/v1',
			'/click',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'args'                => array(
					'id'     => array( 'type' => 'integer', 'required' => true ),
					'format' => array( 'type' => 'string', 'required' => true, 'enum' => array_keys( esshop_formats() ) ),
				),
				'callback'            => function ( $req ) {
					$id     = $req['id'];
					$format = $req['format'];
					if ( ! esshop_public_release( $id ) || ! esshop_data( $id )['formats'][ $format ]['url'] ) {
						return new WP_Error( 'esshop_not_found', 'Release nicht gefunden.', array( 'status' => 404 ) );
					}
					$key = '_esshop_clicks_' . $format;
					update_post_meta( $id, $key, 1 + (int) get_post_meta( $id, $key, true ) );
					return new WP_REST_Response( null, 204 );
				},
			)
		);
	}
);
