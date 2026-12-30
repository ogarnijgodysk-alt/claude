<?php
// Router dla wbudowanego serwera PHP: pliki statyczne wprost, reszta przez WordPressa.
$root = rtrim( $_SERVER['DOCUMENT_ROOT'], '/' );
$path = urldecode( parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) );
$file = $root . $path;
if ( '/' !== $path && is_file( $file ) && ! preg_match( '/\.php$/', $path ) ) {
	return false;
}
if ( is_file( $file ) && preg_match( '/\.php$/', $path ) ) {
	chdir( dirname( $file ) );
	$_SERVER['SCRIPT_FILENAME'] = $file;
	$_SERVER['SCRIPT_NAME']     = $path;
	$_SERVER['PHP_SELF']        = $path;
	require $file;
	return;
}
if ( is_dir( $file ) && file_exists( rtrim( $file, '/' ) . '/index.php' ) ) {
	chdir( rtrim( $file, '/' ) );
	$_SERVER['SCRIPT_FILENAME'] = rtrim( $file, '/' ) . '/index.php';
	$_SERVER['SCRIPT_NAME']     = rtrim( $path, '/' ) . '/index.php';
	$_SERVER['PHP_SELF']        = $_SERVER['SCRIPT_NAME'];
	require rtrim( $file, '/' ) . '/index.php';
	return;
}
$_SERVER['SCRIPT_FILENAME'] = $root . '/index.php';
$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['PHP_SELF']        = '/index.php';
chdir( $root );
require $root . '/index.php';
