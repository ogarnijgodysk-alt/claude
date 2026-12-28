<?php
$path = urldecode( parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) );
$file = __DIR__ . '/site' . $path;
// Wbudowany serwer PHP nie obsługuje Range; prawdziwe serwery (Apache, nginx, LiteSpeed) tak. Dodajemy to dla wideo.
if ( preg_match( '#^/wp-content/uploads/.+\.mp4$#', $path ) && is_file( $file ) ) {
	$size = filesize( $file ); $start = 0; $end = $size - 1;
	header( 'Content-Type: video/mp4' ); header( 'Accept-Ranges: bytes' );
	if ( isset( $_SERVER['HTTP_RANGE'] ) && preg_match( '/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $m ) ) {
		if ( '' !== $m[1] ) { $start = (int) $m[1]; if ( '' !== $m[2] ) { $end = min( $end, (int) $m[2] ); } } else { $start = $size - (int) $m[2]; }
		http_response_code( 206 ); header( "Content-Range: bytes $start-$end/$size" );
	}
	header( 'Content-Length: ' . ( $end - $start + 1 ) );
	$fh = fopen( $file, 'rb' ); fseek( $fh, $start ); echo fread( $fh, $end - $start + 1 ); return true;
}
if ( $path !== '/' && is_file( $file ) ) { return false; }
if ( is_dir( $file ) && file_exists( rtrim( $file, '/' ) . '/index.php' ) ) { chdir( rtrim( $file, '/' ) ); require rtrim( $file, '/' ) . '/index.php'; return; }
require __DIR__ . '/site/index.php';
