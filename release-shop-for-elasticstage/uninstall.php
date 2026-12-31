<?php
// Releases bleiben erhalten; nur die Einstellungen werden entfernt.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
delete_option( 'esshop_settings' );
