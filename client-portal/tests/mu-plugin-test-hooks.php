<?php
// Tylko do testów lokalnych: przechwytuje wyjścia HTTP wtyczki (webhook, skrypt Google) i kieruje je do lokalnych atrap.
add_filter( 'pre_http_request', function ( $pre, $args, $url ) {
	$map = array( 'https://hook.test/' => 'http://127.0.0.1:8099/hook/', 'https://script.google.com/macros/s/TEST/exec' => 'http://127.0.0.1:8099/script' );
	foreach ( $map as $from => $to ) {
		if ( 0 === strpos( $url, $from ) ) {
			$ch = curl_init( $to . substr( $url, strlen( $from ) ) );
			$h  = array();
			foreach ( (array) $args['headers'] as $k => $v ) { $h[] = "$k: $v"; }
			curl_setopt_array( $ch, array( CURLOPT_POST => true, CURLOPT_POSTFIELDS => $args['body'], CURLOPT_HTTPHEADER => $h, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_PROXY => '' ) );
			$body = curl_exec( $ch );
			$code = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
			if ( false === $body ) { return new WP_Error( 'http', curl_error( $ch ) ); }
			return array( 'headers' => array(), 'body' => $body, 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => null );
		}
	}
	return $pre;
}, 10, 3 );
