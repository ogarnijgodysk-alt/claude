<?php
define( 'WP_INSTALLING', true );
$_SERVER['HTTP_HOST'] = 'localhost:8088'; $_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
require ABSPATH . 'wp-admin/includes/upgrade.php';
$r = wp_install( 'AIMP local', 'admin', 'admin@example.com', false, '', 'adminpass123' );
require_once ABSPATH . 'wp-admin/includes/plugin.php';
global $wp_rewrite; $wp_rewrite->set_permalink_structure( '/%postname%/' );
$e = activate_plugin( 'amp-client-portal/amp-client-portal.php' );
var_dump( is_wp_error( $e ) ? $e->get_error_message() : 'activated' );
flush_rewrite_rules();
global $wpdb; print_r( $wpdb->get_col( "SELECT name FROM sqlite_master WHERE type='table' AND name LIKE '%ampcp%'" ) );
