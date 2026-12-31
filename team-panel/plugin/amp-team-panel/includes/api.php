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

/**
 * 0.4 – adresy dla automatów (ten sam nagłówek `X-AMPTP-Secret`). {klient} to numer klienta z panelu,
 * telefon, e-mail albo „Imię Nazwisko” (zakodowane w adresie).
 *   GET  /clients                    – wszyscy klienci z etapem, sygnałem i celami
 *   POST /clients                    – utworzenie albo aktualizacja klienta
 *   GET  /clients/{klient}           – wszystko o kliencie (karta, historia, cele, wyniki dzienne)
 *   POST /clients/{klient}/stage     – etap
 *   POST /clients/{klient}/status    – sygnał: red / orange / green + powód + od kiedy; „auto” kasuje
 *   GET|POST /clients/{klient}/goals   – cele minimalne
 *   GET|POST /clients/{klient}/metrics – wyniki dzienne na kanał
 */
function amptp_register_routes_v4() {
	$ref = '(?P<ref>[^/]+)';
	$r   = function ( $path, $methods, $callback ) {
		register_rest_route( 'amptp/v1', $path, array( 'methods' => $methods, 'callback' => $callback, 'permission_callback' => 'amptp_rest_auth' ) );
	};
	$r( '/clients', 'GET', 'amptp_rest_clients' );
	$r( '/clients', 'POST', 'amptp_rest_client_save' );
	$r( "/clients/$ref", 'GET', 'amptp_rest_client' );
	$r( "/clients/$ref/stage", 'POST', 'amptp_rest_client_stage' );
	$r( "/clients/$ref/status", 'POST', 'amptp_rest_client_status' );
	$r( "/clients/$ref/goals", 'GET', 'amptp_rest_client_goals' );
	$r( "/clients/$ref/goals", 'POST', 'amptp_rest_client_goals_save' );
	$r( "/clients/$ref/metrics", 'GET', 'amptp_rest_client_metrics' );
	$r( "/clients/$ref/metrics", 'POST', 'amptp_rest_client_metrics_save' );
}
add_action( 'rest_api_init', 'amptp_register_routes_v4' );

/** Klient z adresu albo błąd 404. */
function amptp_rest_ref( WP_REST_Request $request ) {
	$client = amptp_find_client( rawurldecode( (string) $request['ref'] ) );
	return $client ? $client : new WP_Error( 'amptp_no_client', 'Nie ma takiego klienta.', array( 'status' => 404 ) );
}

/** Treść żądania jako tablica (JSON albo pola formularza). */
function amptp_rest_body( WP_REST_Request $request ) {
	$json = json_decode( $request->get_body(), true );
	return is_array( $json ) ? $json : (array) $request->get_body_params();
}

function amptp_export_client( $client, array $films, $now, $full ) {
	$row            = array( 'id' => (int) $client->id, 'name' => $client->name, 'client' => $client, 'heygen' => amptp_client_cell( $client, 'kontoheygen' ), 'eval' => amptp_client_eval( $client, $now ) );
	$row['service'] = amptp_client_service( $client, $films, $now );
	$e              = $row['eval'];
	$sig            = amptp_row_signal( $row );
	$group          = amptp_stage_group( $e['stage_no'] );
	$today          = amptp_today( $now, amptp_tz() );
	$goals          = amptp_get_goals( $client->id );
	foreach ( $goals as $i => $g ) {
		$goals[ $i ] = array_merge( $g, amptp_goal_progress( $g, $today ) );
	}
	$out = array(
		'id'             => (int) $client->id,
		'name'           => $client->name,
		'industry'       => amptp_client_cell( $client, 'branza' ),
		'active'         => (bool) $client->active,
		'source'         => $client->source,
		'stage_no'       => $e['stage_no'],
		'stage'          => $e['stage_name'],
		'step_no'        => $group[0],
		'step'           => $group[1],
		'stage_since'    => $e['since'],
		'days_in_stage'  => $e['days'],
		'stage_limit'    => $e['limit'],
		'waiting'        => $client->waiting,
		'who'            => $e['who'],
		'doer'           => amptp_doer_label( $e['who'] ),
		'next_step'      => $e['next_step'],
		'due'            => $e['due_ymd'] . ( '' !== $e['due_time'] ? ' ' . $e['due_time'] : '' ),
		'status'         => $sig['color'],
		'status_reason'  => $sig['reason'],
		'status_since'   => $sig['since'],
		'status_source'  => $sig['source'],
		'status_set'     => array( 'status' => $client->m_status, 'reason' => $client->m_reason, 'since' => $client->m_since ),
		'phase'          => $row['service']['phase'],
		'goals'          => $goals,
		'url'            => amptp_panel_url( array( 'tab' => 'client', 'id' => (int) $client->id ) ),
	);
	if ( $full ) {
		$cells = json_decode( $client->data, true );
		$card  = array();
		foreach ( is_array( $cells ) ? $cells : array() as $cell ) {
			$card[ $cell[0] ] = $cell[1];
		}
		$out['card']    = $card;
		$out['history'] = array_map(
			function ( $h ) {
				return array( 'stage_no' => (int) $h->stage_no, 'stage' => $h->stage_label, 'entered_on' => $h->entered_on, 'source' => $h->source );
			},
			amptp_get_history( $client->id )
		);
		$metrics        = amptp_get_metrics( $client->id, amptp_add_days( $today, -59 ) );
		$out['metrics'] = array( 'summary' => amptp_metrics_summary( $metrics, $today ), 'days' => $metrics );
		$out['service'] = array( 'bought' => $row['service']['bought'], 'billing_month' => $row['service']['billing_month'], 'totals' => $row['service']['totals'], 'weekly' => $row['service']['weekly'] );
		$out['films']   = count( $films );
	}
	return $out;
}

function amptp_rest_clients( WP_REST_Request $request ) {
	$now   = amptp_now();
	$films = amptp_films_by_client();
	$out   = array();
	$count = array( 'red' => 0, 'orange' => 0, 'green' => 0 );
	foreach ( amptp_get_clients( ! $request->get_param( 'all' ) ) as $c ) {
		$item = amptp_export_client( $c, isset( $films[ (int) $c->id ] ) ? $films[ (int) $c->id ] : array(), $now, false );
		if ( $c->active ) {
			$count[ $item['status'] ]++;
		}
		$status = (string) $request->get_param( 'status' );
		if ( '' === $status || $status === $item['status'] ) {
			$out[] = $item;
		}
	}
	return rest_ensure_response( array( 'ok' => true, 'counts' => $count, 'clients' => $out ) );
}

function amptp_rest_client( WP_REST_Request $request ) {
	$client = amptp_rest_ref( $request );
	if ( is_wp_error( $client ) ) {
		return $client;
	}
	$films = amptp_films_by_client();
	return rest_ensure_response( array( 'ok' => true, 'client' => amptp_export_client( $client, isset( $films[ (int) $client->id ] ) ? $films[ (int) $client->id ] : array(), amptp_now(), true ) ) );
}

/** Pola karty, które API zapisuje pod nagłówkami arkusza. */
function amptp_api_card_fields() {
	return array(
		'first_name'      => 'Imię',
		'last_name'       => 'Nazwisko',
		'phone'           => 'Telefon',
		'email'           => 'Email',
		'industry'        => 'Branża',
		'purchase_date'   => 'Data zakupu',
		'films_per_month' => 'Filmy / mies.',
		'heygen_account'  => 'Konto HeyGen',
		'folder'          => 'Folder klienta',
		'brief'           => 'Brief',
		'client_page'     => 'Strona klienta',
	);
}

function amptp_rest_client_save( WP_REST_Request $request ) {
	global $wpdb;
	$b   = amptp_rest_body( $request );
	$now = amptp_now();
	$t   = amptp_table( 'clients' );
	$str = function ( $k ) use ( &$b ) {
		return isset( $b[ $k ] ) && is_scalar( $b[ $k ] ) ? trim( sanitize_text_field( (string) $b[ $k ] ) ) : null;
	};
	if ( null !== $str( 'name' ) && null === $str( 'first_name' ) ) {
		$parts           = preg_split( '/\s+/', $str( 'name' ), 2 );
		$b['first_name'] = $parts[0];
		$b['last_name']  = isset( $parts[1] ) ? $parts[1] : '';
	}
	$client = null;
	foreach ( array( 'client', 'id', 'phone', 'email' ) as $k ) {
		if ( ! $client && null !== $str( $k ) && '' !== $str( $k ) ) {
			$client = amptp_find_client( 'phone' === $k ? '+' . preg_replace( '/\D+/', '', $str( $k ) ) : $str( $k ) );
		}
	}
	$cells = array( 'imie' => (string) $str( 'first_name' ), 'nazwisko' => (string) $str( 'last_name' ), 'telefon' => (string) $str( 'phone' ), 'email' => (string) $str( 'email' ) );
	if ( ! $client && '' !== amptp_client_name( $cells ) ) {
		$client = amptp_find_client( amptp_client_name( $cells ) );
	}
	$created = false;
	if ( ! $client ) {
		$ckey = amptp_client_key( $cells );
		if ( '' === $ckey ) {
			return new WP_Error( 'amptp_no_identity', 'Nowy klient potrzebuje imienia i nazwiska, telefonu albo e-maila.', array( 'status' => 422 ) );
		}
		$name = amptp_client_name( $cells );
		$wpdb->insert(
			$t,
			array(
				'ckey'       => $ckey,
				'name'       => '' !== $name ? $name : '(bez nazwiska)',
				'next_step'  => '',
				'data'       => '[]',
				'active'     => 1,
				'source'     => 'api',
				'who_since'  => amptp_today( $now, amptp_tz() ),
				'first_seen' => amptp_utc( $now ),
				'updated_at' => amptp_utc( $now ),
			)
		);
		$client  = amptp_get_client( (int) $wpdb->insert_id );
		$created = true;
		amptp_set_stage( $client, null !== $str( 'stage' ) ? $str( 'stage' ) : '1', (string) $str( 'stage_since' ), $now );
	} elseif ( null !== $str( 'stage' ) ) {
		amptp_set_stage( $client, $str( 'stage' ), (string) $str( 'stage_since' ), $now );
	}

	// Karta: pola z żądania nadpisują komórki o tym samym nagłówku, reszta zostaje.
	$data = json_decode( $client->data, true );
	$data = is_array( $data ) ? $data : array();
	$set  = array();
	foreach ( amptp_api_card_fields() as $k => $label ) {
		if ( null !== $str( $k ) ) {
			$set[ $label ] = $str( $k );
		}
	}
	if ( isset( $b['card'] ) && is_array( $b['card'] ) ) {
		foreach ( $b['card'] as $label => $value ) {
			if ( is_scalar( $value ) ) {
				$set[ sanitize_text_field( (string) $label ) ] = sanitize_textarea_field( (string) $value );
			}
		}
	}
	foreach ( $set as $label => $value ) {
		$found = false;
		foreach ( $data as $i => $cell ) {
			if ( amptp_header_key( $cell[0] ) === amptp_header_key( $label ) ) {
				$data[ $i ][1] = $value;
				$found         = true;
			}
		}
		if ( ! $found ) {
			$data[] = array( $label, $value );
		}
	}
	$upd = array( 'data' => wp_json_encode( $data ), 'active' => 1, 'updated_at' => amptp_utc( $now ) );
	$now_cells = array();
	foreach ( $data as $cell ) {
		$now_cells[ amptp_header_key( $cell[0] ) ] = $cell[1];
	}
	if ( '' !== amptp_client_name( $now_cells ) ) {
		$upd['name'] = amptp_client_name( $now_cells );
	}
	if ( null !== $str( 'waiting' ) ) {
		$upd['waiting'] = $str( 'waiting' );
		$upd['who']     = amptp_who( $str( 'waiting' ) );
		if ( $upd['who'] !== $client->who ) {
			$upd['who_since'] = amptp_today( $now, amptp_tz() );
		}
	}
	if ( null !== $str( 'next_step' ) ) {
		$upd['next_step'] = $str( 'next_step' );
	}
	if ( null !== $str( 'due' ) ) {
		$upd['due'] = $str( 'due' );
	}
	$wpdb->update( $t, $upd, array( 'id' => (int) $client->id ) );
	$client = amptp_get_client( (int) $client->id );
	$films  = amptp_films_by_client();
	$resp   = array( 'ok' => true, 'created' => $created, 'client' => amptp_export_client( $client, isset( $films[ (int) $client->id ] ) ? $films[ (int) $client->id ] : array(), $now, false ) );
	if ( 'arkusz' === $client->source ) {
		$resp['note'] = 'Ten klient pochodzi z arkusza: etap, „na kogo czeka”, następny krok, termin i dane karty nadpisze najbliższa synchronizacja. Trwałe zmiany rób w arkuszu.';
	}
	return rest_ensure_response( $resp );
}

function amptp_rest_client_stage( WP_REST_Request $request ) {
	$client = amptp_rest_ref( $request );
	if ( is_wp_error( $client ) ) {
		return $client;
	}
	$b = amptp_rest_body( $request );
	if ( empty( $b['stage'] ) || ! is_scalar( $b['stage'] ) ) {
		return new WP_Error( 'amptp_no_stage', 'Brak pola stage (numer 1–21 albo „13. Scenariusze”).', array( 'status' => 422 ) );
	}
	list( $no ) = amptp_parse_stage( (string) $b['stage'] );
	if ( $no < 1 || $no > 21 ) {
		return new WP_Error( 'amptp_bad_stage', 'Etap musi mieć numer od 1 do 21.', array( 'status' => 422 ) );
	}
	$changed = amptp_set_stage( $client, (string) $b['stage'], isset( $b['since'] ) && is_scalar( $b['since'] ) ? (string) $b['since'] : '', amptp_now() );
	$resp    = array( 'ok' => true, 'changed' => $changed, 'stage_no' => $no );
	if ( 'arkusz' === $client->source ) {
		$resp['note'] = 'Klient z arkusza: najbliższa synchronizacja przywróci etap z arkusza. Zmień etap także w arkuszu.';
	}
	return rest_ensure_response( $resp );
}

function amptp_rest_client_status( WP_REST_Request $request ) {
	global $wpdb;
	$client = amptp_rest_ref( $request );
	if ( is_wp_error( $client ) ) {
		return $client;
	}
	$b      = amptp_rest_body( $request );
	$status = isset( $b['status'] ) && is_scalar( $b['status'] ) ? strtolower( trim( (string) $b['status'] ) ) : '';
	$map    = array( 'czerwony' => 'red', 'pomaranczowy' => 'orange', 'zielony' => 'green', 'auto' => '', 'none' => '' );
	$status = isset( $map[ amptp_fold( $status ) ] ) ? $map[ amptp_fold( $status ) ] : $status;
	if ( '' !== $status && ! isset( amptp_signal_colors()[ $status ] ) ) {
		return new WP_Error( 'amptp_bad_status', 'Pole status: red, orange, green albo auto.', array( 'status' => 422 ) );
	}
	$now   = amptp_now();
	$since = amptp_parse_date( isset( $b['since'] ) && is_scalar( $b['since'] ) ? (string) $b['since'] : '', amptp_tz() );
	$wpdb->update(
		amptp_table( 'clients' ),
		array(
			'm_status' => $status,
			'm_reason' => '' === $status ? '' : substr( sanitize_text_field( isset( $b['reason'] ) && is_scalar( $b['reason'] ) ? (string) $b['reason'] : '' ), 0, 255 ),
			'm_since'  => '' === $status ? '' : ( $since ? $since['ymd'] : amptp_today( $now, amptp_tz() ) ),
		),
		array( 'id' => (int) $client->id )
	);
	$client = amptp_get_client( (int) $client->id );
	$films  = amptp_films_by_client();
	$item   = amptp_export_client( $client, isset( $films[ (int) $client->id ] ) ? $films[ (int) $client->id ] : array(), $now, false );
	return rest_ensure_response( array( 'ok' => true, 'status' => $item['status'], 'status_reason' => $item['status_reason'], 'status_since' => $item['status_since'], 'status_source' => $item['status_source'] ) );
}

function amptp_rest_client_goals( WP_REST_Request $request ) {
	$client = amptp_rest_ref( $request );
	if ( is_wp_error( $client ) ) {
		return $client;
	}
	return rest_ensure_response( array( 'ok' => true, 'goals' => amptp_get_goals( $client->id ) ) );
}

function amptp_rest_client_goals_save( WP_REST_Request $request ) {
	$client = amptp_rest_ref( $request );
	if ( is_wp_error( $client ) ) {
		return $client;
	}
	$b     = amptp_rest_body( $request );
	$goals = isset( $b['goals'] ) && is_array( $b['goals'] ) ? $b['goals'] : ( isset( $b['name'] ) ? array( $b ) : null );
	if ( null === $goals ) {
		return new WP_Error( 'amptp_no_goals', 'Brak listy goals (każdy cel: name, target, done, due).', array( 'status' => 422 ) );
	}
	$saved = amptp_save_goals( (int) $client->id, $goals, ! empty( $b['replace'] ), amptp_now() );
	return rest_ensure_response( array( 'ok' => true, 'saved' => $saved, 'goals' => amptp_get_goals( $client->id ) ) );
}

function amptp_rest_client_metrics( WP_REST_Request $request ) {
	$client = amptp_rest_ref( $request );
	if ( is_wp_error( $client ) ) {
		return $client;
	}
	$today = amptp_today( amptp_now(), amptp_tz() );
	$from  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $request->get_param( 'from' ) ) ? (string) $request->get_param( 'from' ) : amptp_add_days( $today, -59 );
	$rows  = amptp_get_metrics( $client->id, $from );
	return rest_ensure_response( array( 'ok' => true, 'summary' => amptp_metrics_summary( $rows, $today ), 'days' => $rows ) );
}

function amptp_rest_client_metrics_save( WP_REST_Request $request ) {
	$client = amptp_rest_ref( $request );
	if ( is_wp_error( $client ) ) {
		return $client;
	}
	$b    = amptp_rest_body( $request );
	$rows = isset( $b['days'] ) && is_array( $b['days'] ) ? $b['days'] : ( isset( $b['day'] ) ? array( $b ) : null );
	if ( null === $rows ) {
		return new WP_Error( 'amptp_no_days', 'Brak listy days (każdy wiersz: day RRRR-MM-DD, channel, views, likes, comments, shares, saves, posts).', array( 'status' => 422 ) );
	}
	if ( count( $rows ) > 2000 ) {
		return new WP_Error( 'amptp_too_many', 'Najwyżej 2000 wierszy w jednym żądaniu.', array( 'status' => 413 ) );
	}
	$saved = amptp_save_metrics( (int) $client->id, $rows, amptp_now() );
	return rest_ensure_response( array( 'ok' => true, 'saved' => $saved, 'skipped' => count( $rows ) - $saved ) );
}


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
