<?php
$_SERVER['HTTP_HOST'] = 'localhost:8088'; $_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
global $wpdb;
foreach ( array( 'clients', 'videos', 'feedback', 'uploads', 'events', 'scripts', 'script_feedback' ) as $t ) { $wpdb->query( 'DELETE FROM ' . ampcp_table( $t ) ); }
$wpdb->query( "DELETE FROM sqlite_sequence WHERE name LIKE '%ampcp%'" );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%transient%ampcp%'" );
echo "reset\n";
