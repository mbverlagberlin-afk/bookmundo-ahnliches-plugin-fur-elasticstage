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
	$text = preg_replace( '~<(script|style|noscript|template|head)\b.*?</\1>~is', ' ', $html );
	$text = html_entity_decode( preg_replace( '~<[^>]+>~', "\n", (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return array(
		'url'    => $url,
		'title'  => $title,
		'artist' => '',
		'image'  => $meta( 'og:image' ),
		'desc'   => $meta( 'og:description' ),
		'text'   => $text,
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
	$formats = array();
	foreach ( esi_prices( $flat ) as $p ) {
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
		if ( ! isset( $formats[ $key ] ) && preg_grep( $re, $lines ) ) {
			$formats[ $key ] = array( 'raw' => '', 'price' => '', 'currency' => '' );
		}
	}

	$year   = preg_match( '~\b((?:19|20)\d\d)\s*[•·|]\s*\d+\s*tracks?~iu', str_replace( "\n", ' ', $flat ), $m ) ? $m[1] : '';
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
	if ( preg_match( '~elasticstage|on-demand~i', $desc ) ) {
		$desc = ''; // Werbetext der Plattform, keine Beschreibung.
	}
	return array(
		'url'     => $url,
		'title'   => $title,
		'artist'  => sanitize_text_field( $raw['artist'] ?? '' ),
		'image'   => esc_url_raw( $raw['image'] ?? '', array( 'https' ) ),
		'desc'    => $desc,
		'year'    => $year,
		'length'  => $length,
		'tracks'  => $tracks,
		'formats' => $formats,
	);
}

/** Kurzbeschreibung des Seitenaufbaus fürs Protokoll, wenn keine Releases erkannt wurden. */
function esi_structure( $html ) {
	$html = str_replace( '\\/', '/', $html );
	preg_match_all( '~href=["\']([^"\']{1,150})~i', $html, $links );
	preg_match_all( '~.{0,80}release.{0,120}~i', $html, $near );
	$text = preg_replace( '~\s+~u', ' ', esi_raw( '', $html )['text'] );
	return sprintf(
		'Aufbau: %d Bytes; Titel "%s"; Links: %s; Umfeld "release": %s; Text: %s',
		strlen( $html ),
		esi_raw( '', $html )['title'],
		implode( ' ', array_slice( array_unique( preg_grep( '~\.(css|js|png|svg|ico|woff2?)~', $links[1], PREG_GREP_INVERT ) ), 0, 40 ) ),
		implode( ' ## ', array_slice( array_unique( $near[0] ), 0, 12 ) ),
		mb_substr( $text, 0, 800 )
	);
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
		$links  = esi_links( $page, $html );
		$artist = esi_clean_title( esi_raw( $page, $html )['title'] );
		if ( ! $links ) {
			$log[] = 'Keine Releases gefunden: ' . $page;
			esi_log( array( esi_structure( $html ) ) );
		}
		foreach ( $links as $link ) {
			$queue[ $link ] = $artist;
		}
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
		$log     = array_merge( $log, $release && $release['formats'] ? esi_save( $release ) : array( 'Kein Vinyl/CD erkannt: ' . $url ) );
		sleep( 1 ); // Rücksichtsvoll abrufen.
	}
	$log = array_values( array_unique( $log ? $log : array( 'Keine elasticStage-Seite eingetragen.' ) ) );
	esi_log( array_merge( array( 'Seiten: ' . str_replace( "\n", ', ', esi_settings()['pages'] ) ), $log ) );
	update_option( 'esi_log', array( 'time' => time(), 'lines' => $log ), false );
	return $log;
}
