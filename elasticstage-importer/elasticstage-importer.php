<?php
/**
 * Plugin Name: elasticStage Importer für WooCommerce
 * Description: Liest Vinyl und CDs aus deinen elasticStage-Seiten aus und legt sie als WooCommerce-Produkte mit Kauflink an bzw. aktualisiert sie (täglich automatisch oder per Klick im Browser). Inoffizielles Plugin.
 * Version: 1.5.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Author: OneBerlinMedia
 * License: GPL-2.0-or-later
 *
 * @package ESImporter
 */

defined( 'ABSPATH' ) || exit;

define( 'ESI_VERSION', '1.5.0' );

require __DIR__ . '/includes/reader.php';
require __DIR__ . '/includes/products.php';
require __DIR__ . '/includes/admin.php';
require __DIR__ . '/includes/musik.php';
require __DIR__ . '/includes/buecher.php';
require __DIR__ . '/includes/drehbuch.php';

register_activation_hook(
	__FILE__,
	function () {
		if ( ! wp_next_scheduled( 'esi_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'esi_daily' );
		}
	}
);
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'esi_daily' );
	}
);

add_action(
	'esi_daily',
	function () {
		if ( esi_settings()['auto'] && class_exists( 'WooCommerce' ) ) {
			esi_pull();
		}
	}
);

// Nach einem Update einmal gleich im Hintergrund abrufen, nicht erst am nächsten Tag.
add_action(
	'init',
	function () {
		if ( get_option( 'esi_version' ) !== ESI_VERSION ) {
			update_option( 'esi_version', ESI_VERSION );
			$old = get_option( 'esi_log' );
			if ( $old ) {
				esi_log( array_merge( array( 'Letzter Abruf vor dem Update:' ), $old['lines'] ) );
			}
			wp_schedule_single_event( time(), 'esi_daily' );
		}
	}
);

/** Ergebnis zusätzlich ins PHP-Protokoll schreiben, damit sich Fehler nachvollziehen lassen. */
function esi_log( $lines ) {
	error_log( 'elasticStage Importer: ' . implode( ' | ', $lines ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
}

function esi_settings() {
	return wp_parse_args(
		get_option( 'esi_settings', array() ),
		array(
			'pages'  => '',
			'auto'   => true,
			'status' => 'publish',
			'label'  => '',
			'prices' => array(), // Europreise, z. B. 'cd_album' => '15.90'.
		)
	);
}
