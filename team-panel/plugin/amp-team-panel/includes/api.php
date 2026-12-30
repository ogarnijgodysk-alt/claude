<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adresy dla Make (wszystkie wymagają nagłówka `X-AMPTP-Secret` z ustawień wtyczki):
 *   POST /wp-json/amptp/v1/sync    – stan zakładek „Klienci” i „Filmy”
 *   GET  /wp-json/amptp/v1/outbox  – wiadomości na Telegram do wysłania
 *   POST /wp-json/amptp/v1/outbox/ack – potwierdzenie wysłania wiadomości (pole `id`)
 *   GET  /wp-json/amptp/v1/ping    – sprawdzenie połączenia i sekretu
 */
function amptp_register_routes() {
	register_rest_route(
		'amptp/v1',
		'/sync',
		array(
			'methods'             => 'POST',
			'callback'            => 'amptp_rest_sync',
			'permission_callback' => 'amptp_rest_auth',
		)
	);
	register_rest_route(
		'amptp/v1',
		'/outbox',
		array(
			'methods'             => 'GET',
			'callback'            => 'amptp_rest_outbox',
			'permission_callback' => 'amptp_rest_auth',
		)
	);
	register_rest_route(
		'amptp/v1',
		'/outbox/ack',
		array(
			'methods'             => 'POST',
			'callback'            => 'amptp_rest_outbox_ack',
			'permission_callback' => 'amptp_rest_auth',
		)
	);
	register_rest_route(
		'amptp/v1',
		'/ping',
		array(
			'methods'             => 'GET',
			'callback'            => 'amptp_rest_ping',
			'permission_callback' => 'amptp_rest_auth',
		)
	);
}
add_action( 'rest_api_init', 'amptp_register_routes' );

function amptp_rest_auth( WP_REST_Request $request ) {
	$secret = (string) get_option( 'amptp_secret', '' );
	$given  = (string) $request->get_header( 'x_amptp_secret' );
	if ( '' === $secret || '' === $given || ! hash_equals( $secret, $given ) ) {
		return new WP_Error( 'amptp_forbidden', 'Zły albo brakujący sekret.', array( 'status' => 401 ) );
	}
	return true;
}

function amptp_rest_sync( WP_REST_Request $request ) {
	$payload = json_decode( $request->get_body(), true );
	if ( ! is_array( $payload ) ) {
		return new WP_Error( 'amptp_bad_json', 'Treść żądania nie jest poprawnym JSON-em.', array( 'status' => 400 ) );
	}
	$result = amptp_sync( $payload );
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	return rest_ensure_response( array_merge( array( 'ok' => true ), $result ) );
}

function amptp_rest_outbox() {
	$messages = amptp_take_messages( amptp_now() );
	return rest_ensure_response(
		array(
			'ok'       => true,
			'chat_set' => '' !== amptp_chat_id(),
			'count'    => count( $messages ),
			'messages' => $messages,
		)
	);
}

function amptp_rest_outbox_ack( WP_REST_Request $request ) {
	$id = (int) $request->get_param( 'id' );
	if ( $id < 1 ) {
		return new WP_Error( 'amptp_bad_id', 'Brak pola id.', array( 'status' => 400 ) );
	}
	return rest_ensure_response( array( 'ok' => true, 'acked' => amptp_ack_message( $id, amptp_now() ) ) );
}

function amptp_rest_ping() {
	$last = get_option( 'amptp_last_sync', array() );
	return rest_ensure_response(
		array(
			'ok'        => true,
			'version'   => AMPTP_VERSION,
			'last_sync' => ! empty( $last['ts'] ) ? gmdate( 'c', (int) $last['ts'] ) : null,
			'chat_set'  => '' !== amptp_chat_id(),
			'outbox'    => amptp_outbox_problems(),
		)
	);
}
