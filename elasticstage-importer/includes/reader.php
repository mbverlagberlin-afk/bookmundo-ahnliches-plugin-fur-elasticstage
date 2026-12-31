<?php
/** Liest elasticStage-Seiten und erkennt Titel, Formate, Preise und Tracks. */

defined( 'ABSPATH' ) || exit;

/**
 * Normalisiert einen elasticStage-Link. Rückgabe: '' oder https://elasticstage.com/<seite>[/releases/<release>].
 */
function esi_url( $url ) {
	$p = wp_parse_url( trim( (string) $url ) );
	if ( empty( $p['host'] ) || ! in_array( $p['scheme'] ?? '', array( 'http', 'https' ), true )
		|| ! in_array( strtolower( $p['host'] ), array( 'elasticstage.com', 'www.elasticstage.com' ), true ) ) {
		return '';
	}
	// Sprachkürzel wie /de/ gehört nicht zur Künstlerseite.
	$path = preg_replace( '~^/[a-z]{2}(?:-[a-z]{2})?(?=/(?!releases/)[^/])~i', '', $p['path'] ?? '' );
	return preg_match( '~^/([\w.%-]+)(/releases/[\w.%-]+)?/?$~', $path, $m )
		? 'https://elasticstage.com/' . $m[1] . ( $m[2] ?? '' )
		: '';
}

function esi_is_release( $url ) {
	return false !== strpos( $url, '/releases/' );
}

/** Ruft eine Seite ab. Gibt HTML oder WP_Error zurück; Zugriffssperren werden respektiert. */
function esi_fetch( $url ) {
	$res = wp_safe_remote_get( $url, array( 'timeout' => 20, 'redirection' => 3 ) );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$code = wp_remote_retrieve_response_code( $res );
	if ( in_array( $code, array( 401, 403, 429, 503 ), true ) ) {
		return new WP_Error( 'esi_blocked', 'elasticStage lässt den automatischen Abruf nicht zu (HTTP ' . $code . '). Bitte den Browser-Import benutzen.' );
	}
	return 200 === $code ? wp_remote_retrieve_body( $res ) : new WP_Error( 'esi_http', 'Seite nicht lesbar (HTTP ' . $code . '): ' . $url );
}

/** HTML -> Rohdaten; dieselbe Form liefert das Lesezeichen (assets/bookmarklet.js). */
function esi_raw( $url, $html ) {
	$meta = function ( $name ) use ( $html ) {
		foreach ( preg_match_all( '~<meta\b[^>]*>~i', $html, $m ) ? $m[0] : array() as $tag ) {
			if ( preg_match( '~(?:property|name)=["\']' . preg_quote( $name, '~' ) . '["\']~i', $tag ) && preg_match( '~content=(["\'])(.*?)\1~is', $tag, $c ) ) {
				return html_entity_decode( $c[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
		}
		return '';
	};
	$title = $meta( 'og:title' );
	if ( ! $title && preg_match( '~<title[^>]*>(.*?)</title>~is', $html, $m ) ) {
		$title = html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}
	preg_match_all( '~<script[^>]*application/ld\+json[^>]*>(.*?)</script>~is', $html, $ld );
	$text = preg_replace( '~<(script|style|noscript|template|head)\b.*?</\1>~is', ' ', $html );
	$text = html_entity_decode( preg_replace( '~<[^>]+>~', "\n", (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return array(
		'url'    => $url,
		'title'  => $title,
		'artist' => '',
		'image'  => $meta( 'og:image' ),
		'desc'   => $meta( 'og:description' ),
		'text'   => $text,
		'ld'     => $ld[1],
		'page'   => preg_match( '~:page-name="\'([^"]*)\'"~', $html, $m ) ? html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '',
	);
}

/** Release-Links einer Künstlerseite (nur die eigenen, keine Empfehlungen). */
function esi_links( $page, $html ) {
	$slug = preg_quote( basename( $page ), '~' );
	preg_match_all( '~/' . $slug . '/releases/[\w.%-]+~i', str_replace( '\\/', '/', $html ), $m );
	return array_values(
		array_unique(
			array_map(
				function ( $path ) {
					return 'https://elasticstage.com' . $path;
				},
				$m[0]
			)
		)
	);
}

function esi_clean_title( $title ) {
	return trim( preg_replace( '~\s*[-–|]\s*elasticStage\s*$~i', '', sanitize_text_field( $title ) ) );
}

/** Preis samt Währung aus einem Textstück: "US$38.90", "€39,90", "39,90 €". */
function esi_prices( $text ) {
	$cur = array( 'US$' => 'USD', '$' => 'USD', 'CA$' => 'CAD', 'A$' => 'AUD', 'AU$' => 'AUD', '£' => 'GBP', '€' => 'EUR', 'EUR' => 'EUR', 'CHF' => 'CHF' );
	$out = array();
	preg_match_all( '~(?:(US\$|CA\$|AU?\$|\$|£|€|EUR|CHF)\s*(\d{1,4}[.,]\d{2})|(?<![\d.,])(\d{1,4}[.,]\d{2})\s*(€|£|EUR|CHF))(?!\d)~u', $text, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
	foreach ( $m as $x ) {
		$front = '' !== $x[1][0];
		$out[] = array(
			'pos'      => $x[0][1],
			'raw'      => $x[0][0],
			'price'    => str_replace( ',', '.', $front ? $x[2][0] : $x[3][0] ),
			'currency' => $cur[ $front ? $x[1][0] : $x[4][0] ],
		);
	}
	return $out;
}

/**
 * Maschinenlesbare Produktdaten (schema.org) der Release-Seite: je Format ein Product,
 * Beschreibung "<Titel> CD | Album", Preis und Währung im Offer.
 */
function esi_ld_products( $blocks ) {
	$out = array();
	foreach ( (array) $blocks as $json ) {
		$data = json_decode( preg_replace( '~[\x00-\x1F]+~', ' ', (string) $json ), true );
		if ( ! is_array( $data ) ) {
			continue;
		}
		$data = $data['@graph'] ?? ( isset( $data['@type'] ) ? array( $data ) : $data );
		foreach ( $data as $item ) {
			if ( ! is_array( $item ) || 'Product' !== ( $item['@type'] ?? '' ) || ! is_string( $item['description'] ?? null )
				|| ! preg_match( '~\b(vinyl|cd)\s*(?:\|\s*(.+))?$~i', trim( $item['description'] ), $m ) ) {
				continue;
			}
			$offer = $item['offers'] ?? array();
			$offer = isset( $offer[0] ) ? $offer[0] : $offer;
			$price = (string) ( $offer['price'] ?? '' );
			$cur   = (string) ( $offer['priceCurrency'] ?? '' );
			$ok    = preg_match( '~^\d{1,5}(\.\d{1,2})?$~', $price ) && preg_match( '~^[A-Z]{3}$~', $cur );
			$out[ strtolower( $m[1] ) ] = array(
				'raw'      => $ok ? $price . ' ' . $cur : '',
				'price'    => $ok ? $price : '',
				'currency' => $ok ? $cur : '',
				'kind'     => preg_match( '~single|ep\b~i', $m[2] ?? '' ) ? 'single' : 'album',
				'image'    => is_string( $item['image'] ?? null ) ? $item['image'] : '',
				'date'     => is_string( $item['releaseDate'] ?? null ) ? $item['releaseDate'] : '',
			);
		}
	}
	return $out;
}

/** Künstler aus "<Titel> by <Name> is ..." bzw. "von"; sonst der Name der Künstlerseite. */
function esi_artist( $title, $desc, $fallback ) {
	return preg_match( '~^' . preg_quote( $title, '~' ) . '\s+(?:by|von)\s+(.{2,60}?)(?:\s+(?:is|are|ist|sind)\b|[.,:–]|$)~iu', $desc, $m ) ? $m[1] : $fallback;
}

/** Rohdaten -> Release. null, wenn es keine Release-Seite ist oder kein Titel gefunden wurde. */
function esi_parse( $raw ) {
	$url   = esi_url( $raw['url'] ?? '' );
	$title = esi_clean_title( $raw['title'] ?? '' );
	if ( ! esi_is_release( $url ) || '' === $title ) {
		return null;
	}
	$lines = array_values( array_filter( array_map( 'sanitize_text_field', explode( "\n", (string) ( $raw['text'] ?? '' ) ) ), 'strlen' ) );
	$flat  = implode( "\n", $lines );

	// Formate: jeder Preis gehört zur nächstgelegenen Formatbezeichnung davor.
	// Die Bezeichnung muss am Zeilenanfang stehen; "Vinyl & CDs from £10.40" ist Werbung.
	preg_match_all( '~^(?:12\W{0,3}\s*)?(vinyl|cd)\b(?!\s*(?:&|,|/|\+|and\b|und\b))~im', $flat, $labels, PREG_OFFSET_CAPTURE );
	$formats = esi_ld_products( $raw['ld'] ?? array() );
	$ld      = reset( $formats );
	foreach ( $ld ? array() : esi_prices( $flat ) as $p ) {
		$best = '';
		foreach ( $labels[1] as $l ) {
			if ( $l[1] < $p['pos'] && $p['pos'] - $l[1] < 100 ) {
				$best = 'cd' === strtolower( $l[0] ) ? 'cd' : 'vinyl';
			}
		}
		if ( $best && ! isset( $formats[ $best ] ) ) {
			$formats[ $best ] = $p;
		}
	}
	// Ohne Preis zählt nur eine alleinstehende Bezeichnung (nicht Werbetext wie "Vinyl & CDs").
	foreach ( array( 'vinyl' => '~^(12\W{0,3}\s*)?vinyl$~i', 'cd' => '~^cd$~i' ) as $key => $re ) {
		if ( ! $ld && ! isset( $formats[ $key ] ) && preg_grep( $re, $lines ) ) {
			$formats[ $key ] = array( 'raw' => '', 'price' => '', 'currency' => '' );
		}
	}

	$year   = preg_match( '~\b((?:19|20)\d\d)\s*[•·|]\s*\d+\s*tracks?~iu', str_replace( "\n", ' ', $flat ), $m ) ? $m[1] : '';
	if ( $ld && preg_match( '~\b((?:19|20)\d\d)\b~', $ld['date'], $m ) ) {
		$year = $m[1];
	}
	$count  = preg_match( '~\b(\d{1,2})\s*tracks?\b~i', $flat, $m ) ? (int) $m[1] : 0;
	$length = preg_match( '~\b(\d{1,3})\s*min(?:\s*(\d{1,2})\s*sec)?~i', $flat, $m ) ? sprintf( '%d:%02d', $m[1], $m[2] ?? 0 ) : '';

	$tracks = array();
	$found  = 0;
	$start  = array_search( 'side a', array_map( 'strtolower', $lines ), true );
	if ( false !== $start && $count ) {
		foreach ( array_slice( $lines, $start ) as $line ) {
			if ( preg_match( '~^side ([ab])$~i', $line, $m ) ) {
				$tracks[] = 'Seite ' . strtoupper( $m[1] ) . ':';
			} elseif ( $found < $count && ! preg_match( '~^(\d{1,2}[.)]?|\d{1,3}:\d\d|explicit|e|[•·])$~iu', $line ) ) {
				$tracks[] = preg_replace( '~^\d{1,2}[.)]\s+~', '', $line );
				++$found;
			} elseif ( $found >= $count ) {
				break;
			}
		}
	}
	$tracks = $found === $count ? $tracks : array();

	$desc = sanitize_textarea_field( $raw['desc'] ?? '' );
	if ( ! $ld && preg_match( '~elasticstage|on-demand~i', $desc ) ) {
		$desc = ''; // Werbetext der Plattform, keine Beschreibung.
	}
	return array(
		'url'     => $url,
		'title'   => $title,
		'artist'  => sanitize_text_field( ( $raw['artist'] ?? '' ) ? $raw['artist'] : esi_artist( $title, $desc, $raw['page'] ?? '' ) ),
		'image'   => esc_url_raw( $ld && $ld['image'] ? $ld['image'] : ( $raw['image'] ?? '' ), array( 'https' ) ),
		'desc'    => $desc,
		'year'    => $year,
		'length'  => $length,
		'tracks'  => $tracks,
		'formats' => $formats,
	);
}

/** Schreibt den Seitenaufbau ins Protokoll, wenn auf einer Seite nichts erkannt wurde (ohne Länderliste und Sitzungsdaten). */
function esi_log_structure( $url, $html ) {
	$data = html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$data = preg_replace( '~"all_countries_list":\{[^}]*\},?~', '', $data );
	$data = preg_replace( '~("?(?:csrf|_token|token|nonce)[\w-]*"?\s*(?:[:=]|content=)\s*)"[^"]*"~i', '$1"***"', $data );
	$data = preg_replace( '~<meta[^>]*csrf[^>]*>|<style\b.*?</style>|<svg\b.*?</svg>|<link\b[^>]*>~is', '', $data );
	$data = trim( preg_replace( '~\s+~u', ' ', str_replace( '\\/', '/', $data ) ) );
	$all  = mb_str_split( mb_substr( $data, 0, 24000 ), 3000 );
	foreach ( $all as $i => $part ) {
		esi_log( array( sprintf( 'Aufbau %s Teil %d/%d (%d Bytes)', $url, $i + 1, count( $all ), strlen( $html ) ), $part ) );
	}
}

/**
 * Alle CD-/Vinyl-Releases einer Verkaufsseite: Adresse => Künstler.
 * Die Seite lädt ihre Liste über dieselbe öffentliche Abfrage nach; sie steht nicht im HTML.
 */
function esi_releases( $page, $html ) {
	$name = esi_clean_title( esi_raw( $page, $html )['title'] );
	$out  = array_fill_keys( esi_links( $page, $html ), $name );
	if ( ! preg_match( '~:page="\s*\{\s*"uuid"\s*:\s*"([0-9a-f-]{36})"~i', html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $m ) ) {
		return $out;
	}
	$next = 'https://elasticstage.com/api/release_groups?media=Vinyl,CD&page=' . $m[1];
	for ( $i = 0; $next && $i < 20; $i++ ) {
		$json = esi_fetch( $next );
		if ( is_wp_error( $json ) ) {
			return $out ? $out : $json;
		}
		$data = json_decode( $json, true );
		foreach ( (array) ( $data['data'] ?? array() ) as $item ) {
			$url = esi_url( is_string( $item['url'] ?? null ) ? $item['url'] : '' );
			if ( $url && esi_is_release( $url ) ) {
				$out[ $url ] = is_string( $item['primary_artist'] ?? null ) && '' !== $item['primary_artist'] ? $item['primary_artist'] : $name;
			}
		}
		// Falls die Liste einmal in Teilen kommt.
		$more = $data['links']['next'] ?? '';
		$next = is_string( $more ) && 0 === strpos( $more, 'https://elasticstage.com/api/release_groups?' ) && $more !== $next ? $more : '';
	}
	return $out;
}

/** Alle eingetragenen Seiten abrufen und importieren. Ergebnis landet auch im Protokoll. */
function esi_pull() {
	$log   = array();
	$queue = array();
	if ( function_exists( 'set_time_limit' ) ) {
		set_time_limit( 300 );
	}
	foreach ( array_filter( explode( "\n", esi_settings()['pages'] ) ) as $page ) {
		if ( esi_is_release( $page ) ) {
			$queue[ $page ] = '';
			continue;
		}
		$html = esi_fetch( $page );
		if ( is_wp_error( $html ) ) {
			$log[] = $html->get_error_message();
			continue;
		}
		$found = esi_releases( $page, $html );
		if ( is_wp_error( $found ) ) {
			$log[] = $found->get_error_message();
			continue;
		}
		if ( ! $found ) {
			$log[] = 'Auf dieser Seite sind noch keine CDs oder Vinyls zu sehen: ' . $page;
			esi_log_structure( $page, $html );
		}
		$queue = array_merge( $queue, $found );
	}
	foreach ( $queue as $url => $artist ) {
		$html = esi_fetch( $url );
		if ( is_wp_error( $html ) ) {
			$log[] = $html->get_error_message();
			if ( 'esi_blocked' === $html->get_error_code() ) {
				break;
			}
			continue;
		}
		$raw     = array( 'artist' => $artist ) + esi_raw( $url, $html );
		$release = esi_parse( $raw );
		if ( ! $release || ! $release['formats'] ) {
			esi_log_structure( $url, $html );
		}
		$log     = array_merge( $log, $release && $release['formats'] ? esi_save( $release ) : array( 'Kein Vinyl/CD erkannt: ' . $url ) );
		sleep( 1 ); // Rücksichtsvoll abrufen.
	}
	$log = array_values( array_unique( $log ? $log : array( 'Keine elasticStage-Seite eingetragen.' ) ) );
	esi_log( array_merge( array( 'Seiten: ' . str_replace( "\n", ', ', esi_settings()['pages'] ) ), $log ) );
	update_option( 'esi_log', array( 'time' => time(), 'lines' => $log ), false );
	return $log;
}
