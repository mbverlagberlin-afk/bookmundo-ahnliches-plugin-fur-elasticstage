<?php
// Importierte Produkte bleiben erhalten.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
delete_option( 'esi_settings' );
delete_option( 'esi_log' );
delete_option( 'esi_version' );
delete_option( 'esi_diag' );
