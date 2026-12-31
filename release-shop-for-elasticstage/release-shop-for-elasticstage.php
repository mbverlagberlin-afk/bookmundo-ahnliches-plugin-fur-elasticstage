<?php
/**
 * Plugin Name: Release Shop for elasticStage
 * Description: Eigener Künstler-Webshop für deine elasticStage-Releases: Vinyl & CD präsentieren, Kaufbuttons, Hörproben, einbettbare Verkaufs-Widgets und Klick-Statistik. Inoffizielles Plugin.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * Text Domain: release-shop-for-elasticstage
 *
 * @package ESShop
 */

defined( 'ABSPATH' ) || exit;

define( 'ESSHOP_VERSION', '1.0.0' );
define( 'ESSHOP_URL', plugin_dir_url( __FILE__ ) );
define( 'ESSHOP_CPT', 'esshop_release' );

require __DIR__ . '/includes/data.php';
require __DIR__ . '/includes/render.php';
require __DIR__ . '/includes/frontend.php';
require __DIR__ . '/includes/admin.php';

register_activation_hook(
	__FILE__,
	function () {
		esshop_register_types();
		flush_rewrite_rules();
	}
);
register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );
