<?php
// Instaluje lokalnego WordPressa (SQLite), aktywuje wtyczkę i zakłada konto bez uprawnień do panelu.
define( 'WP_INSTALLING', true );
$_SERVER['HTTP_HOST']   = 'localhost:8089';
$_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
require ABSPATH . 'wp-admin/includes/upgrade.php';
wp_install( 'AMP Team Panel – test', 'admin', 'admin@example.com', false, '', 'adminpass123' );
update_option( 'siteurl', 'http://localhost:8089' );
update_option( 'home', 'http://localhost:8089' );
require_once ABSPATH . 'wp-admin/includes/plugin.php';
global $wp_rewrite;
$wp_rewrite->set_permalink_structure( '/%postname%/' );
$e = activate_plugin( 'amp-team-panel/amp-team-panel.php' );
echo is_wp_error( $e ) ? 'BŁĄD: ' . $e->get_error_message() : 'wtyczka aktywna', "\n";
flush_rewrite_rules();
if ( ! username_exists( 'michal' ) ) {
	wp_insert_user( array( 'user_login' => 'michal', 'user_pass' => 'michalpass123', 'user_email' => 'michal@example.com', 'role' => 'subscriber', 'display_name' => 'Michał Testowy' ) );
}
global $wpdb;
echo implode( ', ', $wpdb->get_col( "SELECT name FROM sqlite_master WHERE type='table' AND name LIKE '%amptp%'" ) ), "\n";
echo 'sekret: ', get_option( 'amptp_secret' ) ? 'ustawiony' : 'BRAK', "\n";
