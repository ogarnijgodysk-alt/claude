<?php
$_SERVER['HTTP_HOST'] = 'localhost:8088'; $_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/file.php'; require_once ABSPATH . 'wp-admin/includes/media.php'; require_once ABSPATH . 'wp-admin/includes/image.php';
wp_set_current_user( 1 );
foreach ( array_slice( $argv, 2 ) as $f ) {
	$tmp = wp_tempnam( $f ); copy( $f, $tmp );
	$id = media_handle_sideload( array( 'name' => basename( $f ), 'tmp_name' => $tmp ), 0 );
	echo is_wp_error( $id ) ? $id->get_error_message() : $id . ' ' . wp_get_attachment_url( $id ), "\n";
}
