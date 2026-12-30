<?php
// Aktualizacja 0.3.0 -> 0.3.1 na danych z poprzedniego przebiegu: dane, linki i klucz muszą zostać.
$db = new SQLite3( $argv[1] . '/wp-content/database/wp.sqlite' );
$snap = function () use ( $db ) {
	$o = array();
	foreach ( array( 'ampcp_api_key', 'ampcp_secret', 'ampcp_webhook_secret', 'ampcp_version' ) as $k ) { $o[ $k ] = $db->querySingle( "SELECT option_value FROM wp_options WHERE option_name='$k'" ); }
	$o['tokens'] = ''; $r = $db->query( 'SELECT id, token, ref, folder FROM wp_ampcp_clients ORDER BY id' ); while ( $x = $r->fetchArray( SQLITE3_ASSOC ) ) { $o['tokens'] .= implode( '|', $x ) . ';'; }
	foreach ( array( 'clients', 'videos', 'feedback', 'scripts', 'script_feedback', 'uploads', 'events' ) as $t ) { $o[ "n_$t" ] = $db->querySingle( "SELECT COUNT(*) FROM wp_ampcp_$t" ); }
	$o['videos'] = $db->querySingle( "SELECT group_concat(id || ':' || status || ':' || version || ':' || source_url, ';') FROM wp_ampcp_videos" );
	return $o;
};
$before = $snap();
$_SERVER['HTTP_HOST'] = 'localhost:8088'; $_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
do_action( 'init' );
$after = $snap();
$ver_b = $before['ampcp_version']; $ver_a = $after['ampcp_version']; unset( $before['ampcp_version'], $after['ampcp_version'] );
echo "version: $ver_b -> $ver_a\n";
echo ( $before === $after ? 'PASS' : 'FAIL' ) . " upgrade keeps key, secrets, client tokens, rows (" . $before['n_clients'] . " clients, " . $before['n_videos'] . " videos, " . $before['n_scripts'] . " scripts)\n";
$cols = array(); $r = $db->query( 'PRAGMA table_info(wp_ampcp_videos)' ); while ( $x = $r->fetchArray( SQLITE3_ASSOC ) ) { $cols[] = $x['name']; }
echo ( in_array( 'external_id', $cols, true ) ? 'PASS' : 'FAIL' ) . " videos.external_id column added\n";
